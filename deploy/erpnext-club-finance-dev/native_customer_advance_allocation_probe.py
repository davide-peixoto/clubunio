"""Prove native allocation of one imported customer advance in the synthetic RAM DEV pool."""

import hashlib
import json
import os

import frappe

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
        """, company,
    )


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
        party_account = advance["journal_lines"][0]["account"]
        require(advance["target_party"] == invoice["target_party"] and party_account == invoice["journal_lines"][0]["account"],
                "Synthetic advance and invoice are not compatible")
        amount = -advance["outstanding_cents"]
        invoice_id, advance_id = invoice["reference"], advance["reference"]

        frappe.connect()
        frappe.set_user("Administrator")
        native_reconcile(frappe, plan, sha)
        payments = frappe.db.count("Payment Entry", {"company": company})
        journals = frappe.db.count("Journal Entry", {"company": company})
        general_ledger = gl_snapshot(company)

        reconciliation = frappe.get_doc({
            "doctype": "Payment Reconciliation", "company": company, "party_type": "Customer",
            "party": advance["target_party"], "receivable_payable_account": party_account, "payment_name": advance_id,
        })
        reconciliation.get_unreconciled_entries()
        credit, = [row for row in reconciliation.payments
                   if row.reference_type == "Journal Entry" and row.reference_name == advance_id]
        receivable, = [row for row in reconciliation.invoices
                       if row.invoice_type == "Sales Invoice" and row.invoice_number == invoice_id]
        initial_cents = native_cents(receivable.outstanding_amount)
        require(native_cents(credit.amount) == amount and 0 < amount <= initial_cents,
                "Synthetic amount does not fit the selected invoice")
        reconciliation.allocate_entries({"payments": [credit.as_dict()], "invoices": [receivable.as_dict()]})
        allocation, = reconciliation.allocation
        require(allocation.reference_name == advance_id and allocation.reference_row == credit.reference_row
                and allocation.invoice_number == invoice_id and native_cents(allocation.allocated_amount) == amount
                and native_cents(allocation.difference_amount) == 0, "Allocation does not match the exact native pair")

        reconciliation.reconcile()
        after_cents = native_cents(frappe.db.get_value("Sales Invoice", invoice_id, "outstanding_amount"))
        require(after_cents == initial_cents - amount, "Invoice remaining amount was not updated")
        require(not any(row.reference_name == advance_id for row in reconciliation.payments),
                "Consumed advance remains available on retry")
        require(frappe.db.count("Payment Entry", {"company": company}) == payments
                and frappe.db.count("Journal Entry", {"company": company}) == journals
                and gl_snapshot(company) == general_ledger, "Allocation created or modified a general ledger booking")
        require(frappe.db.exists("Payment Ledger Entry", {
            "company": company, "voucher_type": "Journal Entry", "voucher_no": advance_id,
            "against_voucher_type": "Sales Invoice", "against_voucher_no": invoice_id, "delinked": 0,
        }), "Native payment ledger did not bind the advance to the selected invoice")
        try:
            native_reconcile(frappe, plan, sha)
        except InvalidPlan as error:
            replay_conflict = str(error)
            require(replay_conflict in {"open_item_changed", "unapplied_cash_changed", "unapplied_cash_ledger_changed"},
                    "Unexpected mismatch in migration replay")
        else:
            raise ValueError("Migration replay did not recognize mutable settlement fields")

        frappe.db.rollback()
        native_reconcile(frappe, plan, sha)
        require(gl_snapshot(company) == general_ledger, "General ledger changed after rollback")
        print(json.dumps({
            "native_allocation_confirmed": True, "allocated_cents": amount,
            "receivable_before_cents": initial_cents, "receivable_after_cents": after_cents,
            "general_ledger_unchanged": True, "payments_created": False,
            "import_replay_conflict": replay_conflict, "rollback_verified": True,
        }))
    finally:
        if frappe.db:
            frappe.db.rollback()
        frappe.destroy()


if __name__ == "__main__":
    main()
