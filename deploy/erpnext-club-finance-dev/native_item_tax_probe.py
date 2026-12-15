"""Exercise mixed inclusive item rates and GL posting on synthetic DEV only."""

import json
import os

import frappe
from frappe.utils import add_days

from bexio_opening_import import ensure_site
from clubunio_accounting.finance import cents, invoice_postings
from contract import SITE_SUFFIX
from native_bexio_opening_probe import COMPANY, SITE_ID
from provision import SITES, ensure_pool


def main():
    ensure_pool()
    os.chdir(SITES)
    frappe.init(f"club-{SITE_ID.replace('-', '')}.{SITE_SUFFIX}")
    try:
        if ensure_site(frappe, SITE_ID) != COMPANY:
            raise ValueError("Unexpected synthetic site")
        frappe.connect()
        frappe.set_user("Administrator")
        customer = frappe.db.get_value("Customer", {"customer_name": "Bexio Probe Customer"}, "name")
        liability = frappe.db.get_value("Account", {
            "company": COMPANY, "root_type": "Liability", "is_group": 1, "parent_account": ["is", "not set"],
        }, "name")
        account = frappe.get_doc({
            "doctype": "Account", "company": COMPANY, "account_name": "Synthetic output VAT", "parent_account": liability,
            "account_type": "Tax", "account_currency": "CHF",
        }).insert()
        posting_date = frappe.db.get_value("Fiscal Year", "2026-2027", "year_start_date")
        prices = [(8.1, 108.10), (2.6, 102.60), (0, 100)]
        items = []
        for index, (tax_rate, gross) in enumerate(prices, start=1):
            code = f"CLU-TAX-PROBE-{index}"
            item = frappe.get_doc({
                "doctype": "Item", "item_code": code, "item_name": code, "item_group": "Services",
                "stock_uom": "Nos", "is_stock_item": 0,
            }).insert()
            template = frappe.get_doc({
                "doctype": "Item Tax Template", "title": f"Synthetic VAT {tax_rate}", "company": COMPANY,
                "taxes": [{"tax_type": account.name, "tax_rate": tax_rate}],
            }).insert()
            items.append({"item_code": item.name, "qty": 1, "rate": gross, "item_tax_template": template.name})
        invoice = frappe.get_doc({
            "doctype": "Sales Invoice", "company": COMPANY, "customer": customer, "currency": "CHF",
            "set_posting_time": 1, "posting_date": posting_date, "due_date": add_days(posting_date, 14),
            "disable_rounded_total": 1, "ignore_pricing_rule": 1, "items": items,
            "taxes": [{"charge_type": "On Net Total", "description": "Synthetic VAT", "account_head": account.name,
                       "rate": 0, "included_in_print_rate": 1}],
        }).insert()
        assert [cents(row.net_amount) for row in invoice.items] == [10000, 10000, 10000]
        assert cents(invoice.total_taxes_and_charges) == 1070 and cents(invoice.grand_total) == 31070
        invoice.submit()
        posted_tax = sum(value for (gl_account, _cost_center, _project, _party), value in invoice_postings(invoice).items()
                         if gl_account == account.name)
        assert posted_tax == -1070
        print(json.dumps({"mixed_inclusive_items": 3, "tax_cents": 1070, "gross_cents": 31070,
                          "tax_gl_verified": True}))
    finally:
        if frappe.db:
            frappe.db.rollback()
        frappe.destroy()


if __name__ == "__main__":
    main()
