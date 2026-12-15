"""Prove native allocation of one imported customer advance in the synthetic RAM DEV pool."""

import hashlib
import json
import os

import frappe
from frappe.utils import getdate

from bexio_customer_advance import allocate, verify_import
from bexio_opening_import import InvalidPlan, ensure_site, load_plan, native_cents, native_reconcile
from contract import SITE_SUFFIX
from native_bexio_opening_probe import FIXTURES
from provision import SECRET_ROOT, SITES, ensure_pool


def require(condition, message):
    if not condition:
        raise ValueError(message)


def gl_snapshot(company):
    return frappe.db.sql(
        """
        SELECT name, account, debit, credit, is_cancelled, posting_date
        FROM `tabGL Entry` WHERE company = %s ORDER BY name
        """, (company,),
    )


def unrelated_posting(company):
    income, expense, center = frappe.db.get_value(
        "Company", company, ["default_income_account", "default_expense_account", "cost_center"],
    )
    require(all((income, expense, center)), "Synthetic chart is incomplete")
    entry = frappe.get_doc({
        "doctype": "Journal Entry", "company": company, "voucher_type": "Journal Entry",
        "posting_date": getdate(), "accounts": [
            {"account": expense, "cost_center": center, "debit_in_account_currency": 1},
            {"account": income, "cost_center": center, "credit_in_account_currency": 1},
        ],
    }).insert()
    entry.submit()
    return entry.name


def main():
    ensure_pool()
    os.chdir(SITES)
    site_uuid, company = FIXTURES["b"]
    frappe.init(f"club-{site_uuid.replace('-', '')}.{SITE_SUFFIX}")
    try:
        require(ensure_site(frappe, site_uuid) == company, "Unexpected synthetic site")
        raw = (SECRET_ROOT / "native-advance-b.json").read_bytes()
        sha = hashlib.sha256(raw).hexdigest()
        plan = load_plan(raw, sha, site_uuid, company, 4242)
        items = [item for item in plan["open_item_recipes"] if item["kind"] == "receivable"]
        advance, = [item for item in items if item.get("document_type") == "unapplied_cash"]
        invoice, = [item for item in items if item["document_type"] == "invoice"]
        amount = -advance["outstanding_cents"]
        invoice_id, advance_id = invoice["reference"], advance["reference"]

        frappe.connect()
        frappe.set_user("Administrator")
        native_reconcile(frappe, plan, sha)
        payments = frappe.db.count("Payment Entry", {"company": company})
        journals = frappe.db.count("Journal Entry", {"company": company})
        general_ledger = gl_snapshot(company)

        initial_cents = native_cents(frappe.db.get_value("Sales Invoice", invoice_id, "outstanding_amount"))
        result = {"allocated_cents": amount, "remaining_cents": initial_cents - amount}
        require(allocate(frappe, plan, sha, advance_id) == {"mode": "preview", **result}
                and verify_import(frappe, plan, sha)["settled_advances"] == 0,
                "Advance preview wrote a settlement")
        require(allocate(frappe, plan, sha, advance_id, apply=True) == {"mode": "allocated", **result},
                "Confirmed advance was not settled")
        after_cents = native_cents(frappe.db.get_value("Sales Invoice", invoice_id, "outstanding_amount"))
        require(after_cents == initial_cents - amount
                and allocate(frappe, plan, sha, advance_id, apply=True) == {"mode": "already_allocated", **result}
                and verify_import(frappe, plan, sha)["settled_advances"] == 1, "Verified settlement did not replay")
        require(frappe.db.count("Payment Entry", {"company": company}) == payments
                and frappe.db.count("Journal Entry", {"company": company}) == journals
                and gl_snapshot(company) == general_ledger, "Allocation created or modified a general ledger booking")
        require(frappe.db.exists("Payment Ledger Entry", {
            "company": company, "voucher_type": "Journal Entry", "voucher_no": advance_id,
            "against_voucher_type": "Sales Invoice", "against_voucher_no": invoice_id, "delinked": 0,
        }), "Native payment ledger did not bind the advance to the selected invoice")
        unrelated = unrelated_posting(company)
        require(verify_import(frappe, plan, sha)["settled_advances"] == 1, "Unrelated posting invalidated opening proof")
        require(allocate(frappe, plan, sha, advance_id, apply=True) == {"mode": "already_allocated", **result},
                "Replay attempted to settle again alongside a later posting")
        frappe.db.savepoint("advance_tamper_test")
        frappe.db.set_value("Sales Invoice", invoice_id, "outstanding_amount", 0)
        try:
            verify_import(frappe, plan, sha)
        except InvalidPlan as error:
            require(str(error) == "open_item_changed", "Historical verification hid a changed balance")
        else:
            raise ValueError("Historical verification accepted an unexplained settlement")
        frappe.db.rollback(save_point="advance_tamper_test")
        require(verify_import(frappe, plan, sha)["settled_advances"] == 1, "Verified state did not survive tamper rollback")

        frappe.db.rollback()
        native_reconcile(frappe, plan, sha)
        require(gl_snapshot(company) == general_ledger and not frappe.db.exists("Journal Entry", unrelated),
                "General ledger changed after rollback")
        print(json.dumps({
            "native_allocation_confirmed": True, "allocated_cents": amount,
            "receivable_before_cents": initial_cents, "receivable_after_cents": after_cents,
            "general_ledger_unchanged": True, "payments_created": False,
            "verified_replay": True, "historical_verification": True, "unexplained_balance_denied": True,
            "unrelated_posting_ignored": True, "rollback_verified": True,
        }))
    finally:
        if frappe.db:
            frappe.db.rollback()
        frappe.destroy()


if __name__ == "__main__":
    main()
