"""Exercise mixed inclusive item rates and GL posting on synthetic DEV only."""

import base64
import hashlib
import json
import os
from unittest.mock import patch

import frappe
from frappe.utils import add_days
from swiss_accounting_software.qr_bill import mod10_recursive

from bexio_opening_import import ensure_site
from clubunio_accounting import finance, invoice_print
from clubunio_accounting.finance import cents, invoice_postings
from contract import SITE_SUFFIX
from native_bexio_opening_probe import COMPANY, SITE_ID
from native_invoice_pdf_probe import seeded_row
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
        checks = []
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
            checks.append({"item_code": item.name, "gross_cents": cents(gross), "template": template.name,
                           "rate_basis_points": cents(tax_rate)})
        reference = "clubunio:dev:4242:invoice:42000106"
        digits = "9" + str(int(hashlib.sha256(reference.encode()).hexdigest(), 16) % 10**25).zfill(25)
        qrr = digits + str(mod10_recursive(digits))
        company_address = frappe.db.get_value("Address", {
            "custom_clubunio_reference": "clubunio-site-company-" + SITE_ID,
        }, "name")
        customer_address = frappe.get_doc({
            "doctype": "Address", "address_title": "Synthetic taxed invoice recipient", "address_type": "Billing",
            "address_line1": "Teststrasse", "address_line2": "2", "pincode": "4450", "city": "Sissach",
            "country": "Switzerland", "links": [{"link_doctype": "Customer", "link_name": customer}],
        }).insert().name
        bank = seeded_row("Bank Account", {"name": "Synthetic taxed PDF account", "account_name": "PDF test",
                                           "company": COMPANY, "is_company_account": 1, "iban": "CH4431999123000889012"})
        seeded_row("Swiss QR Bill Settings", {"name": COMPANY, "company": COMPANY, "bank_account": bank, "qr_code_type": "QRR"})
        invoice = frappe.get_doc({
            "doctype": "Sales Invoice", "company": COMPANY, "customer": customer, "currency": "CHF",
            "set_posting_time": 1, "posting_date": posting_date, "due_date": add_days(posting_date, 14),
            "disable_rounded_total": 1, "ignore_pricing_rule": 1, "items": items,
            "custom_clubunio_reference": reference, "custom_clubunio_qrr": qrr, "esr_reference_code": qrr,
            "company_address": company_address, "customer_address": customer_address,
            "taxes": [{"charge_type": "On Net Total", "description": "Synthetic VAT", "account_head": account.name,
                       "rate": 0, "included_in_print_rate": 1}],
        }).insert()
        assert [cents(row.net_amount) for row in invoice.items] == [10000, 10000, 10000]
        assert cents(invoice.total_taxes_and_charges) == 1070 and cents(invoice.grand_total) == 31070
        for check, row in zip(checks, invoice.items):
            check["income_account"] = row.income_account
        fiscal = {"tax_account": account.name, "tax_cents": 1070, "items": checks}
        with patch.object(finance, "site_context", return_value=(frappe.local.site, SITE_ID)), patch.object(
            frappe, "get_request_header", return_value="token synthetic-probe"
        ), patch.object(invoice_print, "site_context", return_value=(frappe.local.site, SITE_ID)):
            frappe.set_user("clubunio-connector@" + frappe.local.site)
            try:
                finance.invoice_action("issue", invoice.name, reference, COMPANY, 31070,
                                       {**fiscal, "tax_cents": 1069})
            except frappe.PermissionError:
                pass
            else:
                raise AssertionError("Wrong tax was accepted")
            assert frappe.db.get_value("Sales Invoice", invoice.name, "docstatus") == 0
            result = finance.invoice_action("issue", invoice.name, reference, COMPANY, 31070, fiscal)
            assert result["docstatus"] == 1
            invoice.reload()
            posted_tax = sum(value for (gl_account, _cost_center, _project, _party), value in invoice_postings(invoice).items()
                             if gl_account == account.name)
            assert posted_tax == -1070
            result = invoice_print.invoice_pdf(invoice.name, reference, COMPANY, 31070, qrr, "de", fiscal)
            assert base64.b64decode(result["content"], validate=True).startswith(b"%PDF-")
            cancelled = finance.invoice_action("cancel", invoice.name, reference, COMPANY, 31070, fiscal)
            assert cancelled["docstatus"] == 2
        print(json.dumps({"mixed_inclusive_items": 3, "tax_cents": 1070, "gross_cents": 31070,
                          "tax_gl_verified": True, "verified_connector_issue": True, "wrong_tax_denied": True,
                          "taxed_pdf": True, "cancelled": True}))
    finally:
        if frappe.db:
            frappe.db.rollback()
        frappe.destroy()


if __name__ == "__main__":
    main()
