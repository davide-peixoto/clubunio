"""Prepare synthetic canonical Bexio exports on the dedicated DEV probe site."""

import hashlib
import json
import os
import argparse
from pathlib import Path

from bexio_opening_import import ensure_site
from contract import SITE_SUFFIX
from template import ensure_record, ensure_swiss_budget_dimension


SITE_ID = "91bae131-e7a5-40e6-b252-8f29a84fa414"
COMPANY = "ClubUnio DEV Probe"
CUTOFF = "2026-07-01"


def write(path, payload):
    raw = json.dumps(payload, ensure_ascii=False, sort_keys=True).encode()
    path.write_bytes(raw)
    return hashlib.sha256(raw).hexdigest()


def seed():
    import frappe
    from provision import SECRET_ROOT, SITES, ensure_pool

    os.umask(0o077)
    ensure_pool()
    os.chdir(SITES)
    frappe.init(f"club-{SITE_ID.replace('-', '')}.{SITE_SUFFIX}")
    if ensure_site(frappe, SITE_ID) != COMPANY:
        raise ValueError("Unexpected synthetic company")
    frappe.connect()
    try:
        frappe.set_user("Administrator")
        ensure_swiss_budget_dimension(frappe)
        company = frappe.get_doc("Company", COMPANY)
        customer = ensure_record(frappe, "Customer", {"customer_name": "Bexio Probe Customer"}, {
            "customer_name": "Bexio Probe Customer", "customer_type": "Individual",
            "customer_group": "ClubUnio Customers", "territory": "Switzerland",
        })
        supplier = ensure_record(frappe, "Supplier", {"supplier_name": "Bexio Probe Supplier"}, {
            "supplier_name": "Bexio Probe Supplier", "supplier_type": "Company",
            "supplier_group": "ClubUnio Suppliers",
        })
        clearing = frappe.db.get_value("Account", {"company": COMPANY, "account_type": "Temporary", "is_group": 0}, "name")
        equity = frappe.db.get_value("Account", {"company": COMPANY, "root_type": "Equity", "is_group": 0}, "name")
        if not all((clearing, equity, company.default_cash_account, company.default_receivable_account, company.default_payable_account)):
            raise ValueError("Unexpected synthetic chart")
        source = {
            "tenant_id": 4242, "source_company": "Synthetic Bexio DEV", "target_site": SITE_ID,
            "target_company": COMPANY, "cutoff": CUTOFF, "currency": "CHF",
            "bank": company.default_cash_account, "equity": equity, "clearing": clearing,
            "receivable": company.default_receivable_account, "payable": company.default_payable_account,
            "customer": customer, "supplier": supplier,
        }
        frappe.db.commit()
        print(json.dumps({"fixture_sha256": write(SECRET_ROOT / "bexio-seed.json", source)}))
    finally:
        frappe.destroy()


def manifests(seed_path, directory):
    fixture = json.loads(seed_path.read_text(encoding="utf-8"))
    if fixture["target_site"] != SITE_ID or fixture["target_company"] != COMPANY or fixture["cutoff"] != CUTOFF:
        raise ValueError("Unexpected synthetic fixture")
    common = {"version": 1, "tenant_id": fixture["tenant_id"], "company": fixture["source_company"],
              "currency": "CHF", "cutoff": CUTOFF}
    site = {"site_id": SITE_ID, "erpnext_company": COMPANY}
    accounts = [
        {"id": "1000", "type": "other", "balance_cents": 1500},
        {"id": "1100", "type": "receivable", "balance_cents": 2500},
        {"id": "2000", "type": "payable", "balance_cents": -1000},
        {"id": "2900", "type": "other", "balance_cents": -3000},
    ]
    items = [
        {"kind": "receivable", "source_id": "22", "account": "1100", "party": "300",
         "document_number": "RE-2026-42", "document_date": "2026-06-10", "due_date": "2026-06-24",
         "payment_reference": "210000000003139471430009017", "outstanding_cents": 3000, "total_cents": 10000},
        {"kind": "receivable", "source_id": "33", "account": "1100", "party": "300", "document_type": "credit_note",
         "document_number": "GU-2026-43", "document_date": "2026-06-15", "due_date": "2026-07-01",
         "payment_reference": "0000000042", "outstanding_cents": -500, "total_cents": -500},
        {"kind": "payable", "source_id": "44", "account": "2000", "party": "400",
         "document_number": "BILL-12", "document_date": "2026-06-20", "due_date": "2026-06-25",
         "outstanding_cents": 1000, "total_cents": 1000},
    ]
    account_map = dict(zip((row["id"] for row in accounts), (fixture[key] for key in ("bank", "receivable", "payable", "equity"))))
    mapping = {**common, **site, "counts": {"accounts": len(accounts), "parties": 2},
               "accounts": [{"source": source, "target": target} for source, target in account_map.items()],
               "parties": [{"kind": "receivable", "source": "300", "target": fixture["customer"]},
                           {"kind": "payable", "source": "400", "target": fixture["supplier"]}]}
    target_accounts = [{**row, "id": account_map[row["id"]], "balance_cents": 0} for row in accounts]
    target_accounts.append({"id": fixture["clearing"], "type": "other", "balance_cents": 0})
    source = {**common, "provider": "bexio", "accounts": accounts, "open_items": items,
              "counts": {"accounts": len(accounts), "open_items": len(items)}}
    target = {**common, **site, "provider": "erpnext", "accounts": target_accounts, "open_items": [],
              "counts": {"accounts": len(target_accounts), "open_items": 0, "posted_ledger_entries": 0}}
    for name, document in (("source", source), ("mapping", mapping), ("target", target)):
        write(directory / f"bexio-{name}.json", document)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--offline-seed", type=Path)
    parser.add_argument("--offline-output", type=Path)
    args = parser.parse_args()
    if args.offline_seed and args.offline_output:
        manifests(args.offline_seed, args.offline_output)
    elif args.offline_seed or args.offline_output:
        parser.error("Specify both offline arguments or neither")
    else:
        seed()
