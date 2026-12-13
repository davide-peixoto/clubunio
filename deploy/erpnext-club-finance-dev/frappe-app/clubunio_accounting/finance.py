"""Bound financial actions for ClubUnio-originated ERPNext sales invoices."""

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
            "reference_doctype": "Sales Invoice", "reference_name": invoice.name, "docstatus": 1,
        })
        or frappe.db.exists("Sales Invoice", {
            "return_against": invoice.name, "is_return": 1, "docstatus": 1,
        })
    )


@frappe.whitelist(methods=["POST"])
def invoice_action(operation, document, reference, company, total_cents):
    try:
        site, _ = site_context()
        if frappe.session.user != "clubunio-connector@" + site or not frappe.get_request_header("Authorization", "").startswith("token "):
            raise AccessDenied
        if operation not in ("issue", "cancel") or not isinstance(document, str) or not re.fullmatch(
            r"[A-Za-z0-9_.-]{1,140}", document
        ):
            raise AccessDenied
        if not isinstance(reference, str) or not re.fullmatch(r"clubunio:[A-Za-z0-9-]{1,32}:[1-9][0-9]*:invoice:[1-9][0-9]*", reference):
            raise AccessDenied
        if type(total_cents) is not int or total_cents <= 0:
            raise AccessDenied
        if not frappe.db.get_value("Sales Invoice", document, "name", for_update=True):
            raise AccessDenied
        invoice = frappe.get_doc("Sales Invoice", document)
        if (
            invoice.company != company or invoice.custom_clubunio_reference != reference
            or invoice.currency != "CHF" or invoice.is_return or invoice.update_stock or not invoice.disable_rounded_total
            or invoice.is_pos or invoice.is_opening == "Yes" or invoice.advances or invoice.taxes
            or cents(invoice.grand_total) != total_cents or cents(invoice.total_taxes_and_charges or 0) != 0
        ):
            raise AccessDenied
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
