"""Test mixed credits on the synthetic DEV fixture with all writes rolled back."""

import json
import os
from unittest.mock import patch

import frappe
from frappe.utils import add_days, getdate

from bexio_opening_import import ensure_site
from clubunio_accounting import finance
from contract import SITE_SUFFIX
from native_bexio_opening_probe import COMPANY, SITE_ID
from provision import SITES, ensure_pool


def receipt(invoice, cash, amount):
    center = frappe.db.get_value("Company", COMPANY, "cost_center")
    return frappe.get_doc({
        "doctype": "Journal Entry", "voucher_type": "Journal Entry", "company": COMPANY,
        "posting_date": invoice.posting_date,
        "accounts": [
            {"account": cash, "cost_center": center, "debit_in_account_currency": amount},
            {"account": invoice.debit_to, "cost_center": center, "credit_in_account_currency": amount,
             "party_type": "Customer", "party": invoice.customer, "reference_type": "Sales Invoice", "reference_name": invoice.name},
        ],
    }).insert().submit().name


def exercise(site, customer, cash, posting_date, serial, amount, stale=False):
    reference = f"clubunio:dev:4242:invoice:{serial}"
    invoice = frappe.get_doc({
        "doctype": "Sales Invoice", "company": COMPANY, "customer": customer, "set_posting_time": 1,
        "posting_date": posting_date, "due_date": add_days(posting_date, 14), "currency": "CHF",
        "disable_rounded_total": 1, "custom_clubunio_reference": reference,
        "items": [{"item_code": "CLU-CONTRIBUTION", "qty": 1, "rate": 68.77}],
    }).insert().submit()
    original_receipt = receipt(invoice, cash, 20)
    frappe.set_user("clubunio-connector@" + site)
    identity = dict(document=invoice.name, reference=reference, company=COMPANY, total_cents=6877)
    quote = finance.credit_quote(**identity)
    assert quote["original_open_cents"] == 4877
    ref = f"clubunio:dev:4242:credit-note:{serial}"
    arguments = dict(**identity, credit_reference=ref, posting_date=str(posting_date),
                     credit_cents=amount, settlement_mode="mixed", original_open_cents=quote["original_open_cents"],
                     receipt_sha256=quote["receipt_sha256"])
    if stale:
        frappe.set_user("Administrator")
        frappe.get_doc("Journal Entry", original_receipt).cancel()
        receipt(invoice, cash, 20)
        assert finance.cents(invoice.reload().outstanding_amount) == 4877
        frappe.set_user("clubunio-connector@" + site)
        try:
            finance.credit_note(**arguments)
        except frappe.ValidationError:
            assert not frappe.db.exists("Sales Invoice", {"custom_clubunio_reference": ref})
            return {"stale_receipt_rejected": True}
        raise ValueError("A changed receipt passed its original quote")

    cash_rows = frappe.db.count("GL Entry", {"company": COMPANY, "account": cash})
    payments = frappe.db.count("Payment Entry")
    result = finance.credit_note(**arguments)
    applied = min(amount, 4877)
    assert result["applied_cents"] == applied
    assert result["outstanding_cents"] == 4877 - applied
    assert result["customer_credit_cents"] == amount - applied
    assert finance.credit_note(**arguments) == result
    assert frappe.db.count("GL Entry", {"company": COMPANY, "account": cash}) == cash_rows
    assert frappe.db.count("Payment Entry") == payments
    assert frappe.db.get_value("Journal Entry", original_receipt, "docstatus") == 1
    assert frappe.db.count("Sales Invoice", {"custom_clubunio_reference": ref}) == 1
    return {"credit_cents": amount, "applied_cents": applied, "remaining_cents": result["outstanding_cents"],
            "customer_credit_cents": result["customer_credit_cents"], "replay": True}


def main():
    ensure_pool()
    os.chdir(SITES)
    site = f"club-{SITE_ID.replace('-', '')}.{SITE_SUFFIX}"
    frappe.init(site)
    try:
        assert ensure_site(frappe, SITE_ID) == COMPANY
        frappe.connect()
        frappe.set_user("Administrator")
        customer = frappe.db.get_value("Customer", {"customer_name": "Bexio Probe Customer"}, "name")
        cash = frappe.db.get_value("Company", COMPANY, "default_cash_account")
        posting_date = getdate(frappe.db.get_value("Fiscal Year", "2026-2027", "year_start_date"))
        results = []
        with patch.object(finance, "site_context", return_value=(site, SITE_ID)), patch.object(
            frappe, "get_request_header", return_value="token synthetic-probe",
        ), patch.object(frappe.db, "commit", side_effect=RuntimeError("Rollback-only probe disallows commits")):
            for serial, amount in enumerate([1900, 4877, 6000, 6000], 9412000):
                try:
                    results.append(exercise(site, customer, cash, posting_date, serial, amount, stale=serial == 9412003))
                finally:
                    frappe.db.rollback()
                    frappe.set_user("Administrator")
                    assert not frappe.db.exists("Sales Invoice", {"custom_clubunio_reference": f"clubunio:dev:4242:invoice:{serial}"})
        print(json.dumps({"cases": results, "rolled_back": True, "payment_entries_created": False}))
    finally:
        if frappe.db:
            frappe.db.rollback()
        frappe.destroy()


if __name__ == "__main__":
    main()
