"""Validate and reconcile credits for a partly paid ClubUnio invoice."""

import re

import frappe

from clubunio_accounting.sso import AccessDenied


def validate_quote(invoice, total, original_open, receipt_hash, allocation_journal=None):
    from clubunio_accounting.finance import cash_settlement_fingerprint

    if (type(original_open) is not int or not 0 < original_open < total
            or not isinstance(receipt_hash, str) or not re.fullmatch(r"[0-9a-f]{64}", receipt_hash)):
        raise AccessDenied
    if receipt_hash != cash_settlement_fingerprint(invoice, total - original_open, allocation_journal):
        frappe.throw(frappe._("This invoice cannot be changed in its current accounting state."), frappe.ValidationError)


def reconcile(invoice, note, allocation):
    from clubunio_accounting.finance import cents

    match = frappe.get_doc({
        "doctype": "Payment Reconciliation", "company": invoice.company, "party_type": "Customer",
        "party": invoice.customer, "receivable_payable_account": invoice.debit_to,
        "payment_name": note.name, "invoice_name": invoice.name,
    })
    match.get_unreconciled_entries()
    payments = [row.as_dict() for row in match.payments
                if row.reference_type == "Sales Invoice" and row.reference_name == note.name]
    invoices = [row.as_dict() for row in match.invoices
                if row.invoice_type == "Sales Invoice" and row.invoice_number == invoice.name]
    if len(payments) != 1 or len(invoices) != 1:
        raise AccessDenied
    match.allocate_entries({"payments": payments, "invoices": invoices})
    if len(match.allocation) != 1:
        raise AccessDenied
    row = match.allocation[0]
    if (row.reference_type != "Sales Invoice" or row.reference_name != note.name
            or row.invoice_type != "Sales Invoice" or row.invoice_number != invoice.name
            or cents(row.allocated_amount) != allocation or cents(row.difference_amount or 0) != 0):
        raise AccessDenied
    match.reconcile()


def verify_allocation(invoice, note, allocation):
    from clubunio_accounting.finance import cents

    common = {
        "delinked": 0, "company": invoice.company, "party_type": "Customer",
        "party": invoice.customer, "account": invoice.debit_to,
        "against_voucher_type": "Sales Invoice", "voucher_type": "Journal Entry",
    }
    ids = set(frappe.get_all("Payment Ledger Entry", filters={**common, "against_voucher_no": invoice.name},
                             pluck="voucher_no"))
    matched = []
    for journal_id in ids:
        journal = frappe.get_doc("Journal Entry", journal_id)
        if journal.voucher_type != "Credit Note" or not journal.is_system_generated:
            continue
        if {row.reference_name for row in journal.accounts} != {invoice.name, note.name}:
            continue
        if (journal.company != invoice.company or journal.docstatus != 1 or len(journal.accounts) != 2
                or any(row.account != invoice.debit_to or row.party_type != "Customer" or row.party != invoice.customer
                       or row.account_currency != "CHF" or row.reference_type != "Sales Invoice" for row in journal.accounts)):
            raise AccessDenied
        amounts = {row.reference_name: cents(row.debit_in_account_currency) - cents(row.credit_in_account_currency)
                   for row in journal.accounts}
        if amounts != {invoice.name: -allocation, note.name: allocation}:
            raise AccessDenied
        ledger = frappe.get_all("Payment Ledger Entry", filters={**common, "voucher_no": journal_id},
                                fields=["against_voucher_no", "amount_in_account_currency"])
        if len(ledger) != 2 or {row.against_voucher_no: cents(row.amount_in_account_currency) for row in ledger} != amounts:
            raise AccessDenied
        matched.append(journal_id)
    if len(matched) != 1:
        raise AccessDenied
    return matched[0]
