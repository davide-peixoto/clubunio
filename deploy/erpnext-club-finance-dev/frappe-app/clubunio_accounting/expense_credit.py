"""Reverse a fully open, tax-free ClubUnio purchase invoice."""

from collections import defaultdict
from datetime import date
import re

import frappe
from frappe.utils import getdate

from clubunio_accounting.finance import cents, has_settlement, lock_invoice
from clubunio_accounting.sso import AccessDenied, deny


def postings(invoice):
    from erpnext.accounts.doctype.accounting_dimension.accounting_dimension import get_accounting_dimensions

    ledger_columns = set(frappe.db.get_table_columns("GL Entry"))
    dimensions = [field for field in get_accounting_dimensions() if field in ledger_columns]
    fields = list(dict.fromkeys(["account", "party_type", "party", "cost_center", "project", *dimensions]))
    totals = defaultdict(int)
    for row in frappe.get_all("GL Entry", filters={
        "voucher_type": invoice.doctype, "voucher_no": invoice.name, "company": invoice.company, "is_cancelled": 0,
    }, fields=[*fields, "debit", "credit"]):
        totals[tuple(row.get(field) or "" for field in fields)] += cents(row.debit) - cents(row.credit)
    return {key: amount for key, amount in totals.items() if amount}


def payable_allocations(invoice):
    return frappe.get_all("Payment Ledger Entry", filters={
        "company": invoice.company, "account": invoice.credit_to, "party_type": "Supplier", "party": invoice.supplier,
        "against_voucher_type": invoice.doctype, "against_voucher_no": invoice.name,
        "delinked": 0, "voucher_no": ["!=", invoice.name],
    }, fields=["voucher_type", "voucher_no", "amount_in_account_currency"])


def check_return(note, invoice, credit_reference, posting_date, total_cents, docstatus):
    if (note.docstatus != docstatus or note.custom_clubunio_reference != credit_reference or note.bill_no != credit_reference
        or not note.is_return or note.return_against != invoice.name or note.update_outstanding_for_self
        or note.supplier != invoice.supplier or note.company != invoice.company or note.credit_to != invoice.credit_to
        or note.currency != "CHF" or str(note.posting_date) != posting_date or not note.disable_rounded_total
        or note.update_stock or note.is_paid or note.taxes or note.taxes_and_charges or note.advances
        or note.get("apply_tds") or note.get("tax_withholding_category") or cents(note.write_off_amount or 0)
        or cents(note.paid_amount or 0) or cents(note.grand_total) != -total_cents
        or cents(note.total_taxes_and_charges or 0) != 0
    ):
        raise AccessDenied
    original = {row.name: row for row in invoice.items}
    if len(note.items) != len(original) or {row.purchase_invoice_item for row in note.items} != original.keys():
        raise AccessDenied
    for row in note.items:
        source = original[row.purchase_invoice_item]
        if (row.item_code != source.item_code or row.expense_account != source.expense_account
            or row.qty != -source.qty or row.rate != source.rate or row.cost_center != source.cost_center
            or row.project != source.project or row.purchase_order or row.purchase_receipt or row.is_fixed_asset
            or cents(row.amount) != -cents(source.amount)
        ):
            raise AccessDenied


@frappe.whitelist(methods=["POST"])
def credit_expense(document, reference, credit_reference, company, total_cents, supplier_reference, expense_account, posting_date):
    from erpnext.accounts.doctype.purchase_invoice.purchase_invoice import make_debit_note

    try:
        invoice = lock_invoice("Purchase Invoice", "expense", document, reference, company, total_cents,
                               supplier_reference, expense_account)
        namespace, expense_id = reference.rsplit(":", 2)[0], reference.rsplit(":", 1)[1]
        if (credit_reference != f"{namespace}:expense-credit:{expense_id}" or invoice.docstatus != 1
            or not isinstance(posting_date, str) or not re.fullmatch(r"[0-9]{4}-[0-9]{2}-[0-9]{2}", posting_date)
            or any(row.qty != 1 or row.is_fixed_asset or cents(row.amount) <= 0 for row in invoice.items)
            or cents(invoice.write_off_amount or 0) or cents(invoice.paid_amount or 0)
            or cents(invoice.discount_amount or 0) or invoice.taxes_and_charges
            or not frappe.db.exists("Account", {"name": invoice.credit_to, "company": company,
                                               "account_type": "Payable", "account_currency": "CHF"})
        ):
            raise AccessDenied
        try:
            credited_on = date.fromisoformat(posting_date)
        except ValueError:
            raise AccessDenied from None
        if not getdate(invoice.posting_date) <= credited_on <= getdate():
            raise AccessDenied
        original_gl = postings(invoice)
        if (sum(original_gl.values()) != 0 or any(key[0] not in (expense_account, invoice.credit_to) for key in original_gl)
            or sum(amount for key, amount in original_gl.items()
                   if key[:3] == (invoice.credit_to, "Supplier", invoice.supplier)) != -total_cents
            or sum(amount for key, amount in original_gl.items() if key[0] == expense_account) != total_cents
        ):
            raise AccessDenied

        existing = frappe.db.get_value(invoice.doctype, {"custom_clubunio_reference": credit_reference}, "name")
        if existing:
            note = frappe.get_doc(invoice.doctype, existing)
        else:
            if has_settlement(invoice) or payable_allocations(invoice) or frappe.db.exists(invoice.doctype, {
                "return_against": invoice.name, "is_return": 1, "docstatus": ["in", [0, 1]],
            }):
                frappe.throw(frappe._("This invoice cannot be changed in its current accounting state."), frappe.ValidationError)
            note = make_debit_note(invoice.name)
            note.update({
                "company": company, "posting_date": posting_date, "bill_date": posting_date, "due_date": posting_date,
                "set_posting_time": 1, "is_paid": 0, "update_stock": 0, "update_outstanding_for_self": 0,
                "disable_rounded_total": 1, "ignore_pricing_rule": 1, "update_billed_amount_in_purchase_order": 0,
                "update_billed_amount_in_purchase_receipt": 0, "bill_no": credit_reference,
                "custom_clubunio_reference": credit_reference,
            })
            note.flags.dont_auto_add_taxes = True
            note.insert(ignore_permissions=True)
            check_return(note, invoice, credit_reference, posting_date, total_cents, 0)
            note.flags.ignore_permissions = True
            note.submit()

        check_return(note, invoice, credit_reference, posting_date, total_cents, 1)
        invoice.reload()
        note.reload()
        allocations = payable_allocations(invoice)
        if (cents(invoice.outstanding_amount) != 0 or cents(note.outstanding_amount) != 0
            or postings(note) != {key: -amount for key, amount in original_gl.items()}
            or not allocations or any(row.voucher_type != note.doctype or row.voucher_no != note.name for row in allocations)
            or sum(cents(row.amount_in_account_currency) for row in allocations) != -total_cents
        ):
            raise AccessDenied
        return {"document": note.name, "reference": credit_reference, "original_document": invoice.name,
                "docstatus": 1, "total_cents": total_cents, "outstanding_cents": 0}
    except AccessDenied:
        deny()
