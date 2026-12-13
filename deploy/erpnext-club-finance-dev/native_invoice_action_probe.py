"""Check actual ERPNext postings and their reversal in the synthetic DEV site."""

import json
import os
import sys
from unittest.mock import patch

import frappe
from frappe.utils import add_days

from clubunio_accounting import finance
from contract import POOL
from provision import SITES


def main():
    if sys.argv[1:] != ["91bae131-e7a5-40e6-b252-8f29a84fa414"] or os.environ.get("CLUBUNIO_ERP_POOL") != POOL:
        raise ValueError("Use the dedicated synthetic finance site")
    site = "club-" + sys.argv[1].replace("-", "") + ".clubs.erp-dev.clubunio.com"
    company = "ClubUnio DEV Probe"
    os.chdir(SITES)
    frappe.init(site)
    if frappe.conf.get("clubunio_finance_pool") != POOL or not frappe.conf.get("mute_emails"):
        raise ValueError("Unexpected synthetic site configuration")
    frappe.connect()
    frappe.set_user("Administrator")
    try:
        customer = frappe.db.get_value("Customer", {"customer_name": "Bexio Probe Customer"}, "name")
        posting_date = frappe.db.get_value("Fiscal Year", "2026-2027", "year_start_date")
        reference = "clubunio:dev:4242:invoice:42000001"
        invoice = frappe.get_doc({
            "doctype": "Sales Invoice", "company": company, "customer": customer, "set_posting_time": 1,
            "posting_date": posting_date, "due_date": add_days(posting_date, 14), "currency": "CHF",
            "disable_rounded_total": 1, "custom_clubunio_reference": reference,
            "items": [{"item_code": "CLU-CONTRIBUTION", "qty": 1, "rate": 87.50}],
        }).insert()
        connector = "clubunio-connector@" + site
        selector = {"voucher_type": "Sales Invoice", "voucher_no": invoice.name, "is_cancelled": 0}
        invoice_args = (invoice.name, reference, company, 8750)
        with patch.object(finance, "site_context", return_value=(site, sys.argv[1])), patch.object(
            frappe, "get_request_header", return_value="token synthetic-probe"
        ):
            try:
                finance.invoice_action("issue", *invoice_args)
            except frappe.PermissionError:
                pass
            else:
                raise RuntimeError("Unbound actor could issue the invoice")
            frappe.set_user(connector)
            assert finance.invoice_action("issue", *invoice_args)["docstatus"] == 1
            count = frappe.db.count("GL Entry", selector)
            assert count >= 2
            assert finance.invoice_action("issue", *invoice_args)["docstatus"] == 1
            assert frappe.db.count("GL Entry", selector) == count
            assert finance.invoice_action("cancel", *invoice_args)["docstatus"] == 2
            assert finance.invoice_action("cancel", *invoice_args)["docstatus"] == 2
            assert not frappe.db.count("GL Entry", selector)
        print(json.dumps({"native_invoice_posted": True, "native_invoice_cancelled": True,
                          "duplicate_postings": False, "unauthorized_actor_denied": True}))
    finally:
        frappe.db.rollback()
        frappe.destroy()


if __name__ == "__main__":
    main()
