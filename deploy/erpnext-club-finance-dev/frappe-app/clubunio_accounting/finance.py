"""Bound financial actions for ClubUnio-originated ERPNext sales and purchase invoices."""

from collections import defaultdict
from datetime import date
from decimal import Decimal, InvalidOperation
import hashlib
import json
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
def invoice_action(operation, document, reference, company, total_cents, fiscal=None):
    return change_invoice("Sales Invoice", "invoice", operation, document, reference, company, total_cents, fiscal=fiscal)


@frappe.whitelist(methods=["POST"])
def expense_action(operation, document, reference, company, total_cents, supplier_reference, expense_account):
    return change_invoice("Purchase Invoice", "expense", operation, document, reference, company, total_cents,
                          supplier_reference, expense_account)


@frappe.whitelist(methods=["POST"])
def credit_quote(document, reference, company, total_cents):
    try:
        invoice = lock_invoice("Sales Invoice", "invoice", document, reference, company, total_cents)
        outstanding = cents(invoice.outstanding_amount)
        if invoice.docstatus != 1 or not 0 < outstanding < total_cents or frappe.db.exists("Sales Invoice", {
            "return_against": invoice.name, "is_return": 1, "docstatus": ["in", [0, 1]],
        }):
            frappe.throw(frappe._("This invoice cannot be changed in its current accounting state."), frappe.ValidationError)
        receipt_hash = cash_settlement_fingerprint(invoice, total_cents - outstanding)
        if receipt_hash is None:
            frappe.throw(frappe._("This invoice cannot be changed in its current accounting state."), frappe.ValidationError)
        return {"document": document, "reference": reference, "original_open_cents": outstanding, "receipt_sha256": receipt_hash}
    except AccessDenied:
        deny()


@frappe.whitelist(methods=["POST"])
def credit_note(document, reference, credit_reference, company, total_cents, posting_date,
                credit_cents=None, settlement_mode="invoice", original_open_cents=None, receipt_sha256=None):
    """Post one bounded credit and bind retries to its amount and allocation."""
    from erpnext.accounts.doctype.sales_invoice.sales_invoice import make_sales_return
    from frappe.utils import getdate
    from clubunio_accounting import mixed_credit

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
        legacy = credit_cents is None and settlement_mode == "invoice"
        credit_cents = total_cents if credit_cents is None else credit_cents
        if type(credit_cents) is not int or not 0 < credit_cents <= total_cents or settlement_mode not in ("invoice", "customer", "mixed"):
            raise AccessDenied
        mixed = settlement_mode == "mixed"
        if not mixed and (original_open_cents is not None or receipt_sha256 is not None):
            raise AccessDenied
        if mixed and (type(original_open_cents) is not int or not 0 < original_open_cents < total_cents):
            raise AccessDenied
        customer_credit = settlement_mode in ("customer", "mixed")
        applied = min(original_open_cents, credit_cents) if mixed else 0
        partial = credit_cents != total_cents
        allocation = allocate_credit(invoice, credit_cents, total_cents) if partial else {
            row.name: cents(row.amount) for row in invoice.items
        }

        existing = frappe.db.get_value("Sales Invoice", {"custom_clubunio_reference": credit_reference}, "name")
        if existing:
            note = frappe.get_doc("Sales Invoice", existing)
        else:
            expected_open = original_open_cents if mixed else (0 if customer_credit else total_cents)
            wrong_balance = cents(invoice.outstanding_amount) != expected_open
            if mixed:
                mixed_credit.validate_quote(invoice, total_cents, original_open_cents, receipt_sha256)
            if wrong_balance or (settlement_mode == "customer" and not verified_cash_settlement(invoice, total_cents)) \
                    or (not customer_credit and has_settlement(invoice)) or frappe.db.exists("Sales Invoice", {
                "return_against": invoice.name, "is_return": 1, "docstatus": ["in", [0, 1]],
            }):
                frappe.throw(frappe._("This invoice cannot be changed in its current accounting state."), frappe.ValidationError)
            note = make_sales_return(invoice.name)
            note.update({
                "company": invoice.company, "posting_date": posting_date, "due_date": posting_date,
                "set_posting_time": 1, "update_stock": 0, "update_outstanding_for_self": int(customer_credit),
                "disable_rounded_total": 1, "ignore_pricing_rule": 1,
                "update_billed_amount_in_sales_order": 0, "update_billed_amount_in_delivery_note": 0,
                "custom_clubunio_reference": credit_reference, "custom_clubunio_qrr": None, "esr_reference_code": None,
            })
            if partial:
                for row in list(note.items):
                    line_cents = allocation.get(row.sales_invoice_item)
                    if line_cents is None:
                        note.remove(row)
                        continue
                    row.rate = row.price_list_rate = float(Decimal(line_cents) / 100)
                    row.discount_percentage = row.discount_amount = 0
            note.flags.dont_auto_add_taxes = True
            note.insert(ignore_permissions=True)
            check_credit(note, invoice, credit_reference, credit_cents, posting_date, 0, customer_credit, allocation, partial)
            note.flags.ignore_permissions = True
            note.submit()
            if mixed:
                original_user = frappe.session.user
                try:
                    frappe.set_user("Administrator")
                    mixed_credit.reconcile(invoice, note, applied)
                finally:
                    frappe.set_user(original_user)

        check_credit(note, invoice, credit_reference, credit_cents, posting_date, 1, customer_credit, allocation, partial)
        invoice.reload()
        if mixed:
            journal = mixed_credit.verify_allocation(invoice, note, applied)
            mixed_credit.validate_quote(invoice, total_cents, original_open_cents, receipt_sha256, journal)
            note.reload()
            if cents(note.outstanding_amount) != -(credit_cents - applied):
                raise AccessDenied
        original_postings = invoice_postings(invoice)
        note_postings = invoice_postings(note)
        outstanding = original_open_cents - applied if mixed else (0 if customer_credit else total_cents - credit_cents)
        if (cents(invoice.outstanding_amount) != outstanding or not original_postings
                or sum(note_postings.values()) != 0 or sum(
                    value for (account, _, _, party), value in note_postings.items()
                    if account == invoice.debit_to and party == invoice.customer
                ) != -credit_cents
                or (not partial and note_postings != {account: -value for account, value in original_postings.items()})):
            raise AccessDenied
        payment_rows = frappe.get_all("Payment Ledger Entry", filters={
            "company": company, "voucher_type": "Sales Invoice", "voucher_no": note.name, "delinked": 0,
            "party": invoice.customer, "account": invoice.debit_to,
        }, fields=["against_voucher_no", "against_voucher_type", "amount_in_account_currency"])
        if not payment_rows or any(row.against_voucher_type != "Sales Invoice"
                or row.against_voucher_no != (note.name if customer_credit else invoice.name) for row in payment_rows
                ) or sum(cents(row.amount_in_account_currency) for row in payment_rows) != -credit_cents:
            raise AccessDenied
        result = {
            "document": note.name, "reference": credit_reference, "original_document": invoice.name,
            "docstatus": 1, "total_cents": credit_cents, "outstanding_cents": outstanding,
        }
        if not legacy:
            result["settlement_mode"] = settlement_mode
            result["customer_credit_cents"] = credit_cents - applied if customer_credit else 0
        if mixed:
            result.update(original_open_cents=original_open_cents, applied_cents=applied, receipt_sha256=receipt_sha256)
        return result
    except AccessDenied:
        deny()


def verified_cash_settlement(invoice, total_cents):
    return cash_settlement_fingerprint(invoice, total_cents) is not None


def cash_settlement_fingerprint(invoice, total_cents, excluded_journal=None):
    reductions = frappe.get_all("Payment Ledger Entry", filters={
        "company": invoice.company, "party_type": "Customer", "party": invoice.customer,
        "account": invoice.debit_to, "against_voucher_type": invoice.doctype, "against_voucher_no": invoice.name,
        "delinked": 0, "voucher_no": ["!=", invoice.name],
    }, fields=["name", "voucher_type", "voucher_no", "posting_date", "amount_in_account_currency"])
    receipts = []
    for row in reductions:
        if excluded_journal and row.voucher_type == "Journal Entry" and row.voucher_no == excluded_journal:
            continue
        reduction = -cents(row.amount_in_account_currency)
        if reduction <= 0:
            return None
        if row.voucher_type == "Payment Entry":
            payment = frappe.get_doc("Payment Entry", row.voucher_no)
            if (payment.docstatus != 1 or payment.company != invoice.company or payment.payment_type != "Receive"
                    or payment.party_type != "Customer" or payment.party != invoice.customer
                    or payment.paid_from != invoice.debit_to or payment.paid_from_account_currency != "CHF"
                    or payment.paid_to_account_currency != "CHF" or payment.deductions
                    or cents(payment.received_amount) < reduction
                    or frappe.db.get_value("Account", payment.paid_to, "account_type") not in ("Bank", "Cash")):
                return None
            cash_account = payment.paid_to
        elif row.voucher_type == "Journal Entry":
            journal = frappe.get_doc("Journal Entry", row.voucher_no)
            if journal.docstatus != 1 or journal.company != invoice.company or journal.is_opening == "Yes" or len(journal.accounts) != 2:
                return None
            bank = [entry for entry in journal.accounts if not entry.party and cents(entry.debit) == reduction
                    and not cents(entry.credit) and frappe.db.get_value("Account", entry.account, "account_type") in ("Bank", "Cash")]
            if len(bank) != 1:
                return None
            cash_account = bank[0].account
        else:
            return None
        receipts.append((reduction, row.name, row.voucher_type, row.voucher_no, str(row.posting_date), cash_account))
    if not receipts or sum(receipt[0] for receipt in receipts) != total_cents:
        return None
    return hashlib.sha256(json.dumps(sorted(receipts), separators=(",", ":")).encode()).hexdigest()


def allocate_credit(invoice, credit_cents, total_cents):
    if any(row.qty != 1 or cents(row.amount) < 0 for row in invoice.items):
        raise AccessDenied
    if sum(cents(row.amount) for row in invoice.items) != total_cents:
        raise AccessDenied
    shares = [(*divmod(cents(row.amount) * credit_cents, total_cents), row.name) for row in invoice.items]
    remainder = credit_cents - sum(amount for amount, _, _ in shares)
    ranked = sorted(shares, key=lambda row: -row[1])
    return {name: amount + (index < remainder) for index, (amount, _, name) in enumerate(ranked)
            if amount or index < remainder}


def check_credit(note, invoice, reference, total_cents, posting_date, docstatus, customer_credit, allocation, partial):
    if (
        note.docstatus != docstatus or note.custom_clubunio_reference != reference
        or not note.is_return or note.return_against != invoice.name or bool(note.update_outstanding_for_self) != customer_credit
        or note.customer != invoice.customer or note.company != invoice.company or note.debit_to != invoice.debit_to
        or note.currency != "CHF" or str(note.posting_date) != posting_date
        or note.update_stock or note.get("is_pos") or note.taxes or note.advances
        or note.get("custom_clubunio_qrr") or note.get("esr_reference_code")
        or cents(note.grand_total) != -total_cents or cents(note.total_taxes_and_charges or 0) != 0
    ):
        raise AccessDenied
    original_rows = {row.name: row for row in invoice.items}
    if len(note.items) != len(allocation) or {row.sales_invoice_item for row in note.items} != allocation.keys():
        raise AccessDenied
    for row in note.items:
        original = original_rows[row.sales_invoice_item]
        if (row.item_code != original.item_code or row.income_account != original.income_account
                or row.qty != -original.qty or row.cost_center != original.cost_center or row.project != original.project
                or (not partial and row.rate != original.rate)
                or cents(row.amount) != -allocation[row.sales_invoice_item]):
            raise AccessDenied


def invoice_postings(invoice):
    totals = defaultdict(int)
    for row in frappe.get_all("GL Entry", filters={
        "voucher_type": "Sales Invoice", "voucher_no": invoice.name,
        "company": invoice.company, "is_cancelled": 0,
    }, fields=["account", "cost_center", "project", "party", "debit", "credit"]):
        totals[row.account, row.cost_center, row.project, row.party] += cents(row.debit) - cents(row.credit)
    return {account: total for account, total in totals.items() if total}


def lock_invoice(doctype, kind, document, reference, company, total_cents, supplier_reference=None, expense_account=None,
                 fiscal=None):
    from clubunio_accounting.fiscal import validate_fiscal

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
        or invoice.get("is_pos") or invoice.is_opening == "Yes" or invoice.advances
        or cents(invoice.grand_total) != total_cents
    ):
        raise AccessDenied
    if kind == "expense" and fiscal is not None:
        raise AccessDenied
    validate_fiscal(invoice, fiscal)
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
                   supplier_reference=None, expense_account=None, fiscal=None):
    try:
        if operation not in ("issue", "cancel"):
            raise AccessDenied
        invoice = lock_invoice(doctype, kind, document, reference, company, total_cents, supplier_reference, expense_account,
                               fiscal=fiscal)
        before = int(invoice.docstatus)
        target = 1 if operation == "issue" else 2
        if before == target:
            return {"document": document, "reference": reference, "docstatus": target}
        if operation == "issue" and before == 0:
            from clubunio_accounting.fiscal import validate_fiscal

            validate_fiscal(invoice, fiscal, check_master_data=True)
            invoice.flags.ignore_permissions = True
            invoice.submit()
            validate_fiscal(invoice, fiscal, check_master_data=True)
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
