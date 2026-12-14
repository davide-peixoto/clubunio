"""Bound financial actions for ClubUnio-originated ERPNext sales and purchase invoices."""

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
