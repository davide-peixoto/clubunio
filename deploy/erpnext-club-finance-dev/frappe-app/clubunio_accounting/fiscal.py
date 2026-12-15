"""Verify the explicitly mapped CHF invoice against ERPNext master data."""

import json

import frappe

from clubunio_accounting.finance import cents
from clubunio_accounting.sso import AccessDenied


def validate_fiscal(invoice, fiscal, check_master_data=False):
    if fiscal is None:
        if invoice.taxes or cents(invoice.total_taxes_and_charges or 0) != 0:
            raise AccessDenied
        return
    if not isinstance(fiscal, dict) or set(fiscal) != {"items", "tax_account", "tax_cents"}:
        raise AccessDenied
    items, account, tax_cents = fiscal["items"], fiscal["tax_account"], fiscal["tax_cents"]
    if (not isinstance(items, list) or not 1 <= len(items) <= 100 or len(items) != len(invoice.items)
        or type(tax_cents) is not int or tax_cents < 0 or cents(invoice.total_taxes_and_charges or 0) != tax_cents
        or invoice.taxes_and_charges or invoice.discount_amount or invoice.additional_discount_percentage
        or invoice.get("tax_withholding_category") or invoice.get("apply_tds")
    ):
        raise AccessDenied
    if account is None:
        if invoice.taxes or tax_cents:
            raise AccessDenied
    elif not isinstance(account, str) or not account or len(account) > 140 or len(invoice.taxes) != 1:
        raise AccessDenied
    else:
        tax = invoice.taxes[0]
        if (tax.account_head != account or tax.charge_type != "On Net Total"
            or tax.included_in_print_rate != 1 or cents(tax.rate) != 0
        ):
            raise AccessDenied
        if check_master_data and not frappe.db.exists("Account", {
            "name": account, "company": invoice.company, "account_type": "Tax",
            "root_type": "Liability", "account_currency": "CHF", "is_group": 0, "disabled": 0,
        }):
            raise AccessDenied
    for row, expected in zip(invoice.items, items):
        if not isinstance(expected, dict) or set(expected) != {
            "item_code", "income_account", "gross_cents", "template", "rate_basis_points",
        }:
            raise AccessDenied
        template, rate = expected["template"], expected["rate_basis_points"]
        if (type(rate) is not int or not 0 <= rate <= 10000
            or type(expected["gross_cents"]) is not int or expected["gross_cents"] < 0
            or expected["gross_cents"] != cents(row.rate) or cents(row.qty) != 100
            or row.item_code != expected["item_code"] or row.income_account != expected["income_account"]
            or (row.item_tax_template or None) != template or cents(row.discount_percentage or 0) != 0
            or cents(row.discount_amount or 0) != 0
        ):
            raise AccessDenied
        if check_master_data and (not frappe.db.exists("Item", {
            "name": row.item_code, "disabled": 0, "is_stock_item": 0, "is_sales_item": 1,
        }) or not frappe.db.exists("Account", {
            "name": row.income_account, "company": invoice.company, "root_type": "Income",
            "account_currency": "CHF", "is_group": 0, "disabled": 0,
        })):
            raise AccessDenied
        if account is None:
            if template is not None or rate:
                raise AccessDenied
            continue
        try:
            applied = json.loads(row.item_tax_rate or "{}")
        except (TypeError, ValueError) as exc:
            raise AccessDenied from exc
        if (not isinstance(template, str) or not template or not isinstance(applied, dict)
            or set(applied) != {account} or cents(applied[account]) != rate
        ):
            raise AccessDenied
        if check_master_data:
            if not frappe.db.exists("Item Tax Template", {"name": template, "company": invoice.company, "disabled": 0}):
                raise AccessDenied
            master = frappe.get_doc("Item Tax Template", template)
            if len(master.taxes) != 1 or master.taxes[0].tax_type != account or cents(master.taxes[0].tax_rate) != rate:
                raise AccessDenied
