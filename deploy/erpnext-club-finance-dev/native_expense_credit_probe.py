"""Exercise a supplier credit in a rollback-only synthetic ERPNext site."""

import json
import os
from unittest.mock import patch

import frappe

from bexio_opening_import import ensure_site
from clubunio_accounting import expense_credit, finance
from contract import SITE_SUFFIX
from native_bexio_opening_probe import COMPANY, CUTOFF, SITE_ID
from provision import SITES, ensure_pool


def denied(action, error=frappe.PermissionError):
    try:
        action()
    except error:
        return
    raise AssertionError("Unexpected credit authorization")


def main():
    ensure_pool()
    site = f"club-{SITE_ID.replace('-', '')}.{SITE_SUFFIX}"
    os.chdir(SITES)
    frappe.init(site)
    if ensure_site(frappe, SITE_ID) != COMPANY:
        raise ValueError("Unexpected synthetic company")
    frappe.connect()
    frappe.set_user("Administrator")
    try:
        supplier_reference = "clubunio:dev:4242:supplier:42000038"
        supplier = frappe.get_doc({
            "doctype": "Supplier", "supplier_name": "Synthetic supplier credit probe", "supplier_type": "Individual",
            "supplier_group": "ClubUnio Suppliers", "custom_clubunio_reference": supplier_reference,
        }).insert()

        def original(identifier):
            reference = f"clubunio:dev:4242:expense:{identifier}"
            invoice = frappe.get_doc({
                "doctype": "Purchase Invoice", "company": COMPANY, "supplier": supplier.name, "currency": "CHF",
                "set_posting_time": 1, "posting_date": CUTOFF, "bill_date": CUTOFF, "due_date": "2026-07-15",
                "disable_rounded_total": 1, "custom_clubunio_reference": reference, "bill_no": reference,
                "items": [{"item_code": "CLU-EXPENSE", "qty": 1, "rate": rate} for rate in (20.23, 30.02)],
            }).insert().submit()
            return invoice, {
                "document": invoice.name, "reference": reference, "credit_reference": f"clubunio:dev:4242:expense-credit:{identifier}",
                "company": COMPANY, "total_cents": 5025, "supplier_reference": supplier_reference,
                "expense_account": invoice.items[0].expense_account, "posting_date": CUTOFF,
            }

        invoice, args = original(42000038)
        linked, linked_args = original(42000039)
        frappe.get_doc({"doctype": "Payment Entry Reference", "parent": "Synthetic payment marker",
                        "parenttype": "Payment Entry", "parentfield": "references", "docstatus": 1,
                        "reference_doctype": linked.doctype, "reference_name": linked.name,
                        "allocated_amount": 1}).db_insert()
        payments = frappe.db.count("Payment Entry")
        files = frappe.db.count("File")
        with patch.object(finance, "site_context", return_value=(site, SITE_ID)), patch.object(
            frappe, "get_request_header", return_value="token synthetic-probe"
        ):
            denied(lambda: expense_credit.credit_expense(**args))
            frappe.set_user("clubunio-connector@" + site)
            denied(lambda: expense_credit.credit_expense(**{**args, "supplier_reference": "clubunio:dev:4242:supplier:3"}))
            denied(lambda: expense_credit.credit_expense(**{**args, "company": "Wrong synthetic company"}))
            denied(lambda: expense_credit.credit_expense(**{**args, "credit_reference": linked_args["credit_reference"]}))
            denied(lambda: expense_credit.credit_expense(**linked_args), frappe.ValidationError)
            result = expense_credit.credit_expense(**args)
            assert result == expense_credit.credit_expense(**args)
            denied(lambda: expense_credit.credit_expense(**{**args, "posting_date": "2026-07-02"}))
        invoice.reload()
        note = frappe.get_doc(invoice.doctype, result["document"])
        balances = expense_credit.payable_allocations(invoice)
        assert len(balances) == 1 and balances[0].voucher_no == note.name
        assert invoice.outstanding_amount == 0 and note.outstanding_amount == 0
        assert frappe.db.count(invoice.doctype, {"return_against": invoice.name, "is_return": 1}) == 1
        assert frappe.db.count("Payment Entry") == payments and frappe.db.count("File") == files
        print(json.dumps({"full_supplier_credit_cents": result["total_cents"], "credited_open_invoice_outstanding_cents": 0,
                          "payment_ledger_cents": finance.cents(balances[0].amount_in_account_currency),
                          "idempotent_replay": True, "wrong_supplier_company_reference_denied": True,
                          "unbound_actor_denied": True, "payment_reference_denied": True}))
    finally:
        frappe.db.rollback()
        frappe.destroy()


if __name__ == "__main__":
    main()
