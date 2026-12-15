"""Prove full native credit behaviour inside a rolled-back synthetic DEV transaction."""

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


def denied(operation):
    try:
        operation()
    except (frappe.PermissionError, frappe.ValidationError):
        return
    raise ValueError("Unexpected successful request")


def verify_additional_credit(posting_date, customer, mode, serial, expected_outstanding):
    frappe.set_user("Administrator")
    reference = f"clubunio:dev:4242:invoice:{serial}"
    invoice = frappe.get_doc({
        "doctype": "Sales Invoice", "company": COMPANY, "customer": customer, "set_posting_time": 1,
        "posting_date": posting_date, "due_date": add_days(posting_date, 14), "currency": "CHF",
        "disable_rounded_total": 1, "custom_clubunio_reference": reference,
        "items": [{"item_code": "CLU-CONTRIBUTION", "qty": 1, "rate": 36.09},
                  {"item_code": "CLU-CONTRIBUTION", "qty": 1, "rate": 32.68}],
    }).insert()
    invoice.submit()
    if mode == "customer":
        clearing = frappe.db.get_value("Company", COMPANY, "default_cash_account")
        center = frappe.db.get_value("Company", COMPANY, "cost_center")
        frappe.get_doc({
            "doctype": "Journal Entry", "voucher_type": "Journal Entry", "company": COMPANY, "posting_date": posting_date,
            "accounts": [
                {"account": clearing, "cost_center": center, "debit_in_account_currency": 68.77},
                {"account": invoice.debit_to, "cost_center": center, "credit_in_account_currency": 68.77,
                 "party_type": "Customer", "party": customer, "reference_type": "Sales Invoice", "reference_name": invoice.name},
            ],
        }).insert().submit()
        invoice.reload()
        assert finance.cents(invoice.outstanding_amount) == 0
    frappe.set_user("clubunio-connector@" + frappe.local.site)
    args = dict(document=invoice.name, reference=reference, credit_reference=f"clubunio:dev:4242:credit-note:{serial}",
                company=COMPANY, total_cents=6877, posting_date=str(posting_date), credit_cents=1900, settlement_mode=mode)
    result = finance.credit_note(**args)
    assert result["outstanding_cents"] == expected_outstanding and result["total_cents"] == 1900
    assert result["customer_credit_cents"] == (1900 if mode == "customer" else 0)
    assert finance.credit_note(**args) == result
    denied(lambda: finance.credit_note(**{**args, "credit_cents": 1901}))
    if mode == "customer":
        reconciliation = frappe.get_doc({
            "doctype": "Payment Reconciliation", "company": COMPANY, "party_type": "Customer",
            "party": customer, "receivable_payable_account": invoice.debit_to, "payment_name": result["document"],
        })
        frappe.set_user("Administrator")
        reconciliation.get_unreconciled_entries()
        credit, = [row for row in reconciliation.payments if row.reference_name == result["document"]]
        assert finance.cents(credit.amount) == 1900
    return result


def main():
    ensure_pool()
    os.chdir(SITES)
    site = f"club-{SITE_ID.replace('-', '')}.{SITE_SUFFIX}"
    frappe.init(site)
    try:
        if ensure_site(frappe, SITE_ID) != COMPANY:
            raise ValueError("Unexpected synthetic site")
        frappe.connect()
        frappe.set_user("Administrator")
        payment_count = frappe.db.count("Payment Entry")
        customer = frappe.db.get_value("Customer", {"customer_name": "Bexio Probe Customer"}, "name")
        posting_date = getdate(frappe.db.get_value("Fiscal Year", "2026-2027", "year_start_date"))
        reference = "clubunio:dev:4242:invoice:9000045"
        invoice = frappe.get_doc({
            "doctype": "Sales Invoice", "company": COMPANY, "customer": customer, "set_posting_time": 1,
            "posting_date": posting_date, "due_date": add_days(posting_date, 14), "currency": "CHF",
            "disable_rounded_total": 1, "custom_clubunio_reference": reference,
            "custom_clubunio_qrr": "999999999999999999999999992", "esr_reference_code": "999999999999999999999999992",
            "items": [{"item_code": "CLU-CONTRIBUTION", "qty": 2, "rate": 51.20},
                      {"item_code": "CLU-CONTRIBUTION", "qty": 1, "rate": 39.17}],
        }).insert()
        invoice.submit()
        args = dict(document=invoice.name, reference=reference, credit_reference="clubunio:dev:4242:credit-note:9000045",
                    company=COMPANY, total_cents=14157, posting_date=str(posting_date))
        with patch.object(finance, "site_context", return_value=(site, SITE_ID)), patch.object(
            frappe, "get_request_header", return_value="token synthetic-probe",
        ):
            denied(lambda: finance.credit_note(**args))
            frappe.set_user("clubunio-connector@" + site)
            denied(lambda: finance.credit_note(**{**args, "credit_reference": "clubunio:dev:4243:credit-note:9000045"}))
            denied(lambda: finance.credit_note(**{**args, "total_cents": 14156}))
            result = finance.credit_note(**args)
            note = frappe.get_doc("Sales Invoice", result["document"])
            assert result["outstanding_cents"] == 0 and result["total_cents"] == 14157 and note.docstatus == 1
            assert not note.custom_clubunio_qrr and not note.esr_reference_code
            assert not frappe.db.exists("Stock Ledger Entry", {"voucher_type": "Sales Invoice", "voucher_no": note.name})
            assert frappe.db.count("Payment Entry") == payment_count
            assert frappe.db.count("GL Entry", {"voucher_type": "Sales Invoice", "voucher_no": note.name}) >= 2
            assert finance.credit_note(**args) == result
            denied(lambda: finance.credit_note(**{**args, "credit_reference": "clubunio:dev:4242:credit-note:9000046"}))
            assert frappe.db.count("Sales Invoice", {"is_return": 1, "return_against": invoice.name}) == 1
            assert frappe.db.get_value("Sales Invoice", invoice.name, "docstatus") == 1
            verify_additional_credit(posting_date, customer, "invoice", 9000047, 4977)
            verify_additional_credit(posting_date, customer, "customer", 9000048, 0)
            assert frappe.db.count("Payment Entry") == payment_count
        print(json.dumps({"native_full_credit": True, "still_submitted": True, "outstanding_cents": 0,
                          "native_partial_credit_cents": 1900, "paid_invoice_customer_credit_cents": 1900,
                          "exact_replay": True, "duplicate_and_unbound_credit_denied": True, "payments_created": False}))
    finally:
        if frappe.db:
            frappe.db.rollback()
        frappe.destroy()


if __name__ == "__main__":
    main()
