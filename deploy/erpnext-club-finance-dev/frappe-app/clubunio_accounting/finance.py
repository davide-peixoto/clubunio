"""Bound financial actions for ClubUnio-originated ERPNext sales and purchase invoices."""

from collections import defaultdict
from datetime import date
from decimal import Decimal, InvalidOperation
import re

import frappe

from clubunio_accounting.sso import AccessDenied, deny, site_context


def cents(value):
    try:
        amount = Decimal(str(value)) * 100
        if not amount.is_finite() or amount != amount.to_integral_value():
            raise ValueError("Invalid precision")
        return int(amount)
    except (InvalidOperation, ValueError):
        frappe.throw(frappe._("The invoice amount could not be verified."), frappe.ValidationError)


def has_settlement(invoice):
    return (
        cents(invoice.outstanding_amount) != cents(invoice.grand_total)
        or frappe.db.exists("Payment Entry Reference", {
            "reference_doctype": invoice.doctype, "reference_name": invoice.name, "docstatus": 1,
        })
        or frappe.db.exists(invoice.doctype, {
            "return_against": invoice.name, "is_return": 1, "docstatus": 1,
        })
    )


@frappe.whitelist(methods=["POST"])
def invoice_action(operation, document, reference, company, total_cents):
    return change_invoice("Sales Invoice", "invoice", operation, document, reference, company, total_cents)


@frappe.whitelist(methods=["POST"])
def expense_action(operation, document, reference, company, total_cents, supplier_reference, expense_account):
    return change_invoice("Purchase Invoice", "expense", operation, document, reference, company, total_cents,
                          supplier_reference, expense_account)


@frappe.whitelist(methods=["POST"])
def credit_note(document, reference, credit_reference, company, total_cents, posting_date):
    """Post the full credit of an unpaid managed CHF invoice and bind retries to it."""
    from erpnext.accounts.doctype.sales_invoice.sales_invoice import make_sales_return
    from frappe.utils import getdate

    try:
        invoice = lock_invoice("Sales Invoice", "invoice", document, reference, company, total_cents)
        prefix = reference.rsplit(":", 2)[0]
        if (
            invoice.docstatus != 1 or not invoice.items
            or any(row.sales_order or row.delivery_note or row.qty <= 0 for row in invoice.items)
            or not isinstance(credit_reference, str)
            or not re.fullmatch(re.escape(prefix) + r":credit-note:[1-9][0-9]*", credit_reference)
            or not isinstance(posting_date, str) or not re.fullmatch(r"[0-9]{4}-[0-9]{2}-[0-9]{2}", posting_date)
        ):
            raise AccessDenied
        try:
            credited_on = date.fromisoformat(posting_date)
        except ValueError:
            raise AccessDenied from None
        if not getdate(invoice.posting_date) <= credited_on <= getdate():
            raise AccessDenied

        existing = frappe.db.get_value("Sales Invoice", {"custom_clubunio_reference": credit_reference}, "name")
        if existing:
            note = frappe.get_doc("Sales Invoice", existing)
        else:
            if has_settlement(invoice) or frappe.db.exists("Sales Invoice", {
                "return_against": invoice.name, "is_return": 1, "docstatus": 0,
            }):
                frappe.throw(frappe._("This invoice cannot be changed in its current accounting state."), frappe.ValidationError)
            note = make_sales_return(invoice.name)
            note.update({
                "company": invoice.company, "posting_date": posting_date, "due_date": posting_date,
                "set_posting_time": 1, "update_stock": 0, "update_outstanding_for_self": 0, "disable_rounded_total": 1,
                "update_billed_amount_in_sales_order": 0, "update_billed_amount_in_delivery_note": 0,
                "custom_clubunio_reference": credit_reference, "custom_clubunio_qrr": None, "esr_reference_code": None,
            })
            note.flags.dont_auto_add_taxes = True
            note.insert(ignore_permissions=True)
            check_full_credit(note, invoice, credit_reference, total_cents, posting_date, 0)
            note.flags.ignore_permissions = True
            note.submit()

        check_full_credit(note, invoice, credit_reference, total_cents, posting_date, 1)
        invoice.reload()
        original_postings = invoice_postings(invoice)
        if (cents(invoice.outstanding_amount) != 0 or not original_postings
                or invoice_postings(note) != {account: -value for account, value in original_postings.items()}):
            raise AccessDenied
        return {
            "document": note.name, "reference": credit_reference, "original_document": invoice.name,
            "docstatus": 1, "total_cents": total_cents, "outstanding_cents": 0,
        }
    except AccessDenied:
        deny()


def check_full_credit(note, invoice, reference, total_cents, posting_date, docstatus):
    if (
        note.docstatus != docstatus or note.custom_clubunio_reference != reference
        or not note.is_return or note.return_against != invoice.name or note.update_outstanding_for_self
        or note.customer != invoice.customer or note.company != invoice.company or note.debit_to != invoice.debit_to
        or note.currency != "CHF" or str(note.posting_date) != posting_date
        or note.update_stock or note.get("is_pos") or note.taxes or note.advances
        or note.get("custom_clubunio_qrr") or note.get("esr_reference_code")
        or cents(note.grand_total) != -total_cents or cents(note.total_taxes_and_charges or 0) != 0
    ):
        raise AccessDenied
    original_rows = {row.name: row for row in invoice.items}
    if len(note.items) != len(original_rows) or {row.sales_invoice_item for row in note.items} != original_rows.keys():
        raise AccessDenied
    for row in note.items:
        original = original_rows[row.sales_invoice_item]
        if (row.item_code != original.item_code or row.income_account != original.income_account
                or row.qty != -original.qty or row.rate != original.rate
                or cents(row.amount) != -cents(original.amount)):
            raise AccessDenied


def invoice_postings(invoice):
    totals = defaultdict(int)
    for row in frappe.get_all("GL Entry", filters={
        "voucher_type": "Sales Invoice", "voucher_no": invoice.name,
        "company": invoice.company, "is_cancelled": 0,
    }, fields=["account", "cost_center", "project", "party", "debit", "credit"]):
        totals[row.account, row.cost_center, row.project, row.party] += cents(row.debit) - cents(row.credit)
    return {account: total for account, total in totals.items() if total}


def lock_invoice(doctype, kind, document, reference, company, total_cents, supplier_reference=None, expense_account=None):
    site, _ = site_context()
    if frappe.session.user != "clubunio-connector@" + site or not frappe.get_request_header("Authorization", "").startswith("token "):
        raise AccessDenied
    if not isinstance(document, str) or not re.fullmatch(r"[A-Za-z0-9_.-]{1,140}", document):
        raise AccessDenied
    if not isinstance(reference, str) or not re.fullmatch(
        rf"clubunio:[A-Za-z0-9-]{{1,32}}:[1-9][0-9]*:{kind}:[1-9][0-9]*", reference
    ):
        raise AccessDenied
    if type(total_cents) is not int or total_cents <= 0:
        raise AccessDenied
    if not frappe.db.get_value(doctype, document, "name", for_update=True):
        raise AccessDenied
    invoice = frappe.get_doc(doctype, document)
    if (
        invoice.company != company or invoice.custom_clubunio_reference != reference
        or invoice.currency != "CHF" or invoice.is_return or invoice.update_stock or not invoice.disable_rounded_total
        or invoice.get("is_pos") or invoice.is_opening == "Yes" or invoice.advances or invoice.taxes
        or cents(invoice.grand_total) != total_cents or cents(invoice.total_taxes_and_charges or 0) != 0
    ):
        raise AccessDenied
    if kind == "expense":
        prefix = reference.rsplit(":", 2)[0]
        if (not isinstance(supplier_reference, str) or not re.fullmatch(
            re.escape(prefix) + r":supplier:[1-9][0-9]*", supplier_reference
        ) or not isinstance(expense_account, str) or not expense_account
            or frappe.db.get_value("Supplier", invoice.supplier, "custom_clubunio_reference") != supplier_reference
            or invoice.bill_no != reference or invoice.is_paid or invoice.get("apply_tds")
            or invoice.get("tax_withholding_category") or not invoice.items
            or any(row.expense_account != expense_account or row.purchase_order or row.purchase_receipt
                   for row in invoice.items)
        ):
            raise AccessDenied
    return invoice


def change_invoice(doctype, kind, operation, document, reference, company, total_cents,
                   supplier_reference=None, expense_account=None):
    try:
        if operation not in ("issue", "cancel"):
            raise AccessDenied
        invoice = lock_invoice(doctype, kind, document, reference, company, total_cents, supplier_reference, expense_account)
        before = int(invoice.docstatus)
        target = 1 if operation == "issue" else 2
        if before == target:
            return {"document": document, "reference": reference, "docstatus": target}
        if operation == "issue" and before == 0:
            invoice.flags.ignore_permissions = True
            invoice.submit()
        elif operation == "cancel" and before == 1 and not has_settlement(invoice):
            invoice.flags.ignore_permissions = True
            invoice.cancel()
        else:
            frappe.throw(frappe._("This invoice cannot be changed in its current accounting state."), frappe.ValidationError)
        if int(invoice.docstatus) != target:
            raise AccessDenied
        return {"document": document, "reference": reference, "docstatus": target}
    except AccessDenied:
        deny()
