"""Allocate a confirmed imported CHF customer advance on its isolated DEV site."""

import argparse
import contextlib
import fcntl
import json
import os
from pathlib import Path
import sys
import traceback

from bexio_opening_import import (
    InvalidPlan, PLAN_LIMIT, REF, UUID4, ensure_site, load_plan, matched_advance_invoice,
    native_cents, native_reconcile, require, validate_frappe_target,
)
from contract import SITE_SUFFIX


def verify_import(frappe, plan, sha):
    lock_company(frappe, plan["target_company"])
    settled = native_reconcile(frappe, plan, sha, historical=True)
    return {"mode": "historical_verification", "settled_advances": len(settled)}


def lock_company(frappe, company):
    require(frappe.db.get_value("Company", company, "name", for_update=True) == company, "unexpected_erp_company")


def allocate(frappe, plan, sha, advance_reference, apply=False):
    matches = [item for item in plan["open_item_recipes"]
               if item["reference"] == advance_reference and item.get("document_type") == "unapplied_cash"]
    require(len(matches) == 1, "advance_not_in_confirmed_plan")
    advance = matches[0]
    invoice = matched_advance_invoice(plan, advance)
    invoice_id = invoice["reference"]
    amount = -advance["outstanding_cents"]
    company = plan["target_company"]

    lock_company(frappe, company)
    validate_frappe_target(frappe, plan)
    for doctype, reference in (("Journal Entry", advance_reference), ("Sales Invoice", invoice_id)):
        require(frappe.db.get_value(doctype, reference, "name", for_update=True) == reference, "opening_document_missing")
    settled = native_reconcile(frappe, plan, sha, historical=True)
    outstanding_before = native_cents(frappe.db.get_value("Sales Invoice", invoice_id, "outstanding_amount"))
    if settled.get(advance_reference) == invoice_id:
        return {"mode": "already_allocated", "allocated_cents": amount, "remaining_cents": outstanding_before}
    require(outstanding_before >= amount, "advance_exceeds_current_outstanding")
    require(not frappe.get_single_value("Accounts Settings", "auto_reconcile_payments"), "native_auto_reconciliation_enabled")

    work = frappe.get_doc({
        "doctype": "Payment Reconciliation", "company": company, "party_type": "Customer",
        "party": advance["target_party"], "receivable_payable_account": advance["journal_lines"][0]["account"],
        "payment_name": advance_reference, "invoice_name": invoice_id,
    })
    work.get_unreconciled_entries()
    advances = [row for row in work.payments if row.reference_type == "Journal Entry" and row.reference_name == advance_reference]
    invoices = [row for row in work.invoices if row.invoice_type == "Sales Invoice" and row.invoice_number == invoice_id]
    require(len(advances) == len(invoices) == 1, "advance_invoice_not_uniquely_available")
    credit, receivable = advances[0], invoices[0]
    require(native_cents(credit.amount) == amount and native_cents(receivable.outstanding_amount) == outstanding_before
            and receivable.currency == "CHF" and credit.reference_row, "advance_invoice_amount_changed")
    work.allocate_entries({"payments": [credit.as_dict()], "invoices": [receivable.as_dict()]})
    require(len(work.allocation) == 1, "advance_proposal_not_unique")
    allocation = work.allocation[0]
    require(allocation.reference_type == "Journal Entry" and allocation.reference_name == advance_reference
            and allocation.reference_row == credit.reference_row and allocation.invoice_type == "Sales Invoice"
            and allocation.invoice_number == invoice_id and native_cents(allocation.allocated_amount) == amount
            and native_cents(allocation.difference_amount) == 0, "advance_proposal_changed")
    remaining = outstanding_before - amount
    if not apply:
        return {"mode": "preview", "allocated_cents": amount, "remaining_cents": remaining}

    types = ("Payment Entry", "Journal Entry", "GL Entry")
    counts = [frappe.db.count(doctype, {"company": company}) for doctype in types]
    work.reconcile()
    after = native_reconcile(frappe, plan, sha, historical=True)
    require(after == {**settled, advance_reference: invoice_id}
            and native_cents(frappe.db.get_value("Sales Invoice", invoice_id, "outstanding_amount")) == remaining,
            "advance_settlement_not_verified")
    require([frappe.db.count(doctype, {"company": company}) for doctype in types] == counts, "advance_unexpected_posting")
    return {"mode": "allocated", "allocated_cents": amount, "remaining_cents": remaining}


def main():
    import frappe
    from provision import SECRET_ROOT, SITES, ensure_pool

    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--site-id", required=True)
    parser.add_argument("--tenant", required=True, type=int)
    parser.add_argument("--plan", required=True, type=Path)
    parser.add_argument("--sha256", required=True)
    action = parser.add_mutually_exclusive_group(required=True)
    action.add_argument("--advance", help="The confirmed opening journal reference")
    action.add_argument("--verify-import", action="store_true", help="Verify original opening postings and recognized subsequent allocations")
    parser.add_argument("--apply", action="store_true", help="Commit the verified settlement in the isolated DEV company")
    args = parser.parse_args()
    require(UUID4.fullmatch(args.site_id) and (args.advance is None or REF.fullmatch(args.advance)), "invalid_identity")
    require(not args.apply or args.advance, "apply_requires_advance")
    os.umask(0o077)
    ensure_pool()
    os.chdir(SITES)
    frappe.init(f"club-{args.site_id.replace('-', '')}.{SITE_SUFFIX}")
    try:
        company = ensure_site(frappe, args.site_id)
        with args.plan.open("rb") as source:
            plan = load_plan(source.read(PLAN_LIMIT + 1), args.sha256, args.site_id, company, args.tenant)
        with (SECRET_ROOT / "pool.lock").open("a") as lock:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            frappe.connect()
            frappe.set_user("Administrator")
            with (SECRET_ROOT / "bexio-native.log").open("a", encoding="utf-8") as log:
                with contextlib.redirect_stdout(log), contextlib.redirect_stderr(log):
                    try:
                        if args.verify_import:
                            result = verify_import(frappe, plan, args.sha256)
                        else:
                            result = allocate(frappe, plan, args.sha256, args.advance, args.apply)
                        if result["mode"] == "allocated":
                            frappe.db.commit()
                        else:
                            frappe.db.rollback()
                    except BaseException:
                        frappe.db.rollback()
                        traceback.print_exc()
                        raise
        print(json.dumps(result))
    finally:
        frappe.destroy()


if __name__ == "__main__":
    try:
        main()
    except InvalidPlan as error:
        sys.exit(str(error))
    except Exception:
        sys.exit("Bexio advance allocation failed. Inspect the private operator log.")
