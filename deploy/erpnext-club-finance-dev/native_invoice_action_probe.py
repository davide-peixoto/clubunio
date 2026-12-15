"""Check actual ERPNext postings and their reversal in the synthetic DEV site."""

import json
import os
import sys
from unittest.mock import patch

import frappe
from frappe.utils import add_days

from clubunio_accounting import finance, sponsor
from contract import POOL
from provision import SITES


def exercise_document(document, action, arguments, connector):
    selector = {"voucher_type": document.doctype, "voucher_no": document.name, "is_cancelled": 0}
    before_payments = frappe.db.count("Payment Entry")
    try:
        action("issue", *arguments)
    except frappe.PermissionError:
        pass
    else:
        raise RuntimeError("Unbound actor could issue a financial document")
    frappe.set_user(connector)
    assert action("issue", *arguments)["docstatus"] == 1
    count = frappe.db.count("GL Entry", selector)
    assert count >= 2
    assert action("issue", *arguments)["docstatus"] == 1
    assert frappe.db.count("GL Entry", selector) == count
    assert action("cancel", *arguments)["docstatus"] == 2
    assert action("cancel", *arguments)["docstatus"] == 2
    assert not frappe.db.count("GL Entry", selector)
    assert frappe.db.count("Payment Entry") == before_payments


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
        supplier_reference = "clubunio:dev:4242:supplier:42000002"
        supplier = frappe.get_doc({
            "doctype": "Supplier", "supplier_name": "ClubUnio synthetic expense probe",
            "supplier_type": "Individual", "supplier_group": "ClubUnio Suppliers",
            "custom_clubunio_reference": supplier_reference,
        }).insert()
        expense_reference = "clubunio:dev:4242:expense:42000002"
        expense = frappe.get_doc({
            "doctype": "Purchase Invoice", "company": company, "supplier": supplier.name, "set_posting_time": 1,
            "posting_date": posting_date, "due_date": add_days(posting_date, 14), "currency": "CHF",
            "disable_rounded_total": 1, "custom_clubunio_reference": expense_reference, "bill_no": expense_reference,
            "items": [{"item_code": "CLU-EXPENSE", "qty": 1, "rate": 20.23}],
        }).insert()
        connector = "clubunio-connector@" + site
        invoice_args = (invoice.name, reference, company, 8750)
        sponsor_reference = "clubunio:dev:4242:sponsor-invoice:42000004"
        sponsor_invoice = frappe.get_doc({
            "doctype": "Sales Invoice", "company": company, "customer": customer, "set_posting_time": 1,
            "posting_date": posting_date, "due_date": add_days(posting_date, 14), "currency": "CHF",
            "disable_rounded_total": 1, "custom_clubunio_reference": sponsor_reference,
            "items": [{"item_code": "CLU-CONTRIBUTION", "qty": 1, "rate": 25}],
        }).insert()
        sponsor_args = (sponsor_invoice.name, sponsor_reference, company, 2500)
        expense_args = (expense.name, expense_reference, company, 2023, supplier_reference, expense.items[0].expense_account)
        with patch.object(finance, "site_context", return_value=(site, sys.argv[1])), patch.object(
            frappe, "get_request_header", return_value="token synthetic-probe"
        ):
            exercise_document(invoice, finance.invoice_action, invoice_args, connector)
            frappe.set_user(connector)
            with patch.object(sponsor, "site_context", return_value=(site, sys.argv[1])):
                account = sponsor_invoice.items[0].income_account
                assert sponsor.mapping(company, "CLU-CONTRIBUTION", account) == {
                    "company": company, "item_code": "CLU-CONTRIBUTION", "income_account": account,
                }
                try:
                    sponsor.mapping("Unrelated company", "CLU-CONTRIBUTION", account)
                except frappe.PermissionError:
                    pass
                else:
                    raise RuntimeError("Unrelated company passed sponsor catalog verification")
            try:
                finance.invoice_action("issue", *sponsor_args)
            except frappe.PermissionError:
                pass
            else:
                raise RuntimeError("Sponsor reference passed the general invoice entry point")
            frappe.set_user("Administrator")
            exercise_document(sponsor_invoice, sponsor.invoice_action, sponsor_args, connector)
            frappe.set_user(connector)
            try:
                finance.expense_action("issue", *expense_args[:4], "clubunio:dev:4242:supplier:777", expense_args[5])
            except frappe.PermissionError:
                pass
            else:
                raise RuntimeError("An unrelated supplier passed expense validation")
            frappe.set_user("Administrator")
            exercise_document(expense, finance.expense_action, expense_args, connector)
        print(json.dumps({"native_invoice_posted": True, "native_invoice_cancelled": True,
                          "native_sponsor_invoice_posted_and_cancelled": True,
                          "native_expense_posted": True, "native_expense_cancelled": True,
                          "duplicate_postings": False, "unauthorized_actor_denied": True,
                          "unrelated_supplier_denied": True, "payments_created": False}))
    finally:
        frappe.db.rollback()
        frappe.destroy()


if __name__ == "__main__":
    main()
