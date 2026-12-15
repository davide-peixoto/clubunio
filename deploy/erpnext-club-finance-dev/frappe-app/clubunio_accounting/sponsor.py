"""Posting operations for a bound ClubUnio sponsor invoice."""

import frappe

from clubunio_accounting.finance import change_invoice
from clubunio_accounting.sso import AccessDenied, deny, site_context


@frappe.whitelist(methods=["POST"])
def invoice_action(operation, document, reference, company, total_cents):
    return change_invoice("Sales Invoice", "sponsor-invoice", operation, document, reference, company, total_cents)


@frappe.whitelist(methods=["GET"])
def mapping(company, item_code, income_account):
    try:
        site, _ = site_context()
        if frappe.session.user != "clubunio-connector@" + site or not frappe.get_request_header("Authorization", "").startswith("token "):
            raise AccessDenied
        if any(not isinstance(value, str) or not 0 < len(value) <= 140 for value in (company, item_code, income_account)):
            raise AccessDenied
        companies = frappe.get_all("Company", fields=["name", "default_currency"], limit_page_length=2)
        if len(companies) != 1 or companies[0].name != company or companies[0].default_currency != "CHF":
            raise AccessDenied
        item = frappe.get_doc("Item", item_code)
        account = frappe.get_doc("Account", income_account)
        if (item.disabled or not item.is_sales_item or item.is_stock_item or item.taxes
                or account.company != company or account.root_type != "Income" or account.is_group or account.disabled):
            raise AccessDenied
        return {"company": company, "item_code": item.name, "income_account": account.name}
    except (AccessDenied, frappe.DoesNotExistError):
        deny()
