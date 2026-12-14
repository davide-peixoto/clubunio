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
FIXTURES = {
    "a": (SITE_ID, COMPANY),
    "b": ("e9bc92d0-1974-4fcb-af0b-97d6c6df333c", "ClubUnio DEV Proof B"),
    "c": ("afe7d792-dc21-4e16-b783-56020cda6c89", "ClubUnio DEV Proof C"),
}


def write(path, payload):
    raw = json.dumps(payload, ensure_ascii=False, sort_keys=True).encode()
    path.write_bytes(raw)
    return hashlib.sha256(raw).hexdigest()


def native_probe(site_id, company_name, check_plan=None):
    import frappe
    from provision import SECRET_ROOT, SITES, ensure_pool

    os.umask(0o077)
    ensure_pool()
    os.chdir(SITES)
    frappe.init(f"club-{site_id.replace('-', '')}.{SITE_SUFFIX}")
    if ensure_site(frappe, site_id) != company_name:
        raise ValueError("Unexpected synthetic company")
    frappe.connect()
    try:
        frappe.set_user("Administrator")
        if check_plan:
            verify_advance(frappe, check_plan, site_id, company_name)
            return
        ensure_swiss_budget_dimension(frappe)
        company = frappe.get_doc("Company", company_name)
        customer = ensure_record(frappe, "Customer", {"customer_name": "Bexio Probe Customer"}, {
            "customer_name": "Bexio Probe Customer", "customer_type": "Individual",
            "customer_group": "ClubUnio Customers", "territory": "Switzerland",
        })
        supplier = ensure_record(frappe, "Supplier", {"supplier_name": "Bexio Probe Supplier"}, {
            "supplier_name": "Bexio Probe Supplier", "supplier_type": "Company",
            "supplier_group": "ClubUnio Suppliers",
        })
        clearing = frappe.db.get_value("Account", {"company": company_name, "account_type": "Temporary", "is_group": 0}, "name")
        equity = frappe.db.get_value("Account", {"company": company_name, "root_type": "Equity", "is_group": 0}, "name")
        if not all((clearing, equity, company.default_cash_account, company.default_receivable_account, company.default_payable_account)):
            raise ValueError("Unexpected synthetic chart")
        source = {
            "tenant_id": 4242, "source_company": "Synthetic Bexio DEV", "target_site": site_id,
            "target_company": company_name, "cutoff": CUTOFF, "currency": "CHF",
            "bank": company.default_cash_account, "equity": equity, "clearing": clearing,
            "receivable": company.default_receivable_account, "payable": company.default_payable_account,
            "customer": customer, "supplier": supplier,
        }
        frappe.db.commit()
        fixture = next(key for key, identity in FIXTURES.items() if identity == (site_id, company_name))
        file_name = "bexio-seed.json" if fixture == "a" else f"bexio-seed-{fixture}.json"
        print(json.dumps({"fixture_sha256": write(SECRET_ROOT / file_name, source)}))
    finally:
        frappe.destroy()


def verify_advance(frappe, path, site_id, company_name):
    from bexio_opening_import import load_plan

    raw = path.read_bytes()
    plan = load_plan(raw, hashlib.sha256(raw).hexdigest(), site_id, company_name, 4242)
    advances = [item for item in plan["open_item_recipes"] if item.get("document_type") == "unapplied_cash"]
    if not advances or frappe.db.exists("Payment Entry", {"company": company_name}):
        raise ValueError("Opening advances must be available without a payment")
    report = {f"proposed_{advance['kind']}_allocation_cents": propose_advance(frappe, plan, advance)
              for advance in advances}
    report.update(payment_entries=0)
    if "proposed_receivable_allocation_cents" in report:
        report.update(allocatable_customer_advance=True, proposed_allocation_cents=report["proposed_receivable_allocation_cents"])
    if "proposed_payable_allocation_cents" in report:
        report["allocatable_supplier_advance"] = True
    print(json.dumps(report))


def propose_advance(frappe, plan, advance):
    from bexio_opening_import import KINDS, native_cents

    party_type = KINDS[advance["kind"]][1]
    reconciliation = frappe.get_doc({
        "doctype": "Payment Reconciliation", "company": plan["target_company"],
        "party_type": party_type, "party": advance["target_party"],
        "receivable_payable_account": advance["journal_lines"][0]["account"],
        "payment_name": advance["reference"],
    })
    reconciliation.get_unreconciled_entries()
    matches = [row for row in reconciliation.payments if row.reference_name == advance["reference"]]
    if (len(matches) != 1 or matches[0].reference_type != "Journal Entry"
            or native_cents(matches[0].amount) != -advance["outstanding_cents"]):
        raise ValueError("Opening advance was not available for native allocation")
    invoice, = [item for item in plan["open_item_recipes"]
                if item["kind"] == advance["kind"] and item["document_type"] == "invoice"]
    invoice_row, = [row for row in reconciliation.invoices if row.invoice_number == invoice["reference"]]
    reconciliation.allocate_entries({"payments": [matches[0].as_dict()], "invoices": [invoice_row.as_dict()]})
    allocation, = reconciliation.allocation
    if (allocation.reference_name != advance["reference"] or allocation.invoice_number != invoice["reference"]
            or native_cents(allocation.allocated_amount) != -advance["outstanding_cents"]):
        raise ValueError("Native allocation proposal did not preserve the exact available advance")
    return native_cents(allocation.allocated_amount)


def manifests(seed_path, directory, site_id, company_name):
    fixture = json.loads(seed_path.read_text(encoding="utf-8"))
    if fixture["target_site"] != site_id or fixture["target_company"] != company_name or fixture["cutoff"] != CUTOFF:
        raise ValueError("Unexpected synthetic fixture")
    common = {"version": 1, "tenant_id": fixture["tenant_id"], "company": fixture["source_company"],
              "currency": "CHF", "cutoff": CUTOFF}
    site = {"site_id": site_id, "erpnext_company": company_name}
    accounts = [
        {"id": "1000", "type": "other", "balance_cents": 1500},
        {"id": "1100", "type": "receivable", "balance_cents": 2250},
        {"id": "2000", "type": "payable", "balance_cents": -1000},
        {"id": "2900", "type": "other", "balance_cents": -2750},
    ]
    items = [
        {"kind": "receivable", "source_id": "22", "account": "1100", "party": "300",
         "document_number": "RE-2026-42", "document_date": "2026-06-10", "due_date": "2026-06-24",
         "payment_reference": "210000000003139471430009017", "outstanding_cents": 3000, "total_cents": 10000},
        {"kind": "receivable", "source_id": "33", "account": "1100", "party": "300", "document_type": "credit_note",
         "document_number": "GU-2026-43", "document_date": "2026-06-15", "due_date": "2026-07-01",
         "payment_reference": "0000000042", "outstanding_cents": -500, "total_cents": -500},
        {"kind": "receivable", "source_id": "22", "account": "1100", "party": "300", "document_type": "unapplied_cash",
         "document_number": "ZE-2026-19", "document_date": "2026-06-25", "due_date": None,
         "payment_reference": "210000000003139471430009017", "outstanding_cents": -250, "total_cents": -3200},
        {"kind": "payable", "source_id": "44", "account": "2000", "party": "400",
         "document_number": "BILL-12", "document_date": "2026-06-20", "due_date": "2026-06-25",
         "outstanding_cents": 1000, "total_cents": 1000},
    ]
    if site_id == FIXTURES["c"][0]:
        accounts[2]["balance_cents"] += 175
        accounts[3]["balance_cents"] -= 175
        items.append({"kind": "payable", "source_id": "44", "account": "2000", "party": "400",
                      "document_type": "unapplied_cash", "document_number": "VOR-2026-35",
                      "document_date": "2026-06-25", "due_date": None, "payment_reference": "0000001535",
                      "outstanding_cents": -175, "total_cents": -575})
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
    parser.add_argument("--verify-advance", type=Path)
    parser.add_argument("--fixture", choices=FIXTURES, default="a")
    args = parser.parse_args()
    if args.verify_advance and (args.offline_seed or args.offline_output):
        parser.error("Advance verification requires the native probe")
    if args.offline_seed and args.offline_output:
        manifests(args.offline_seed, args.offline_output, *FIXTURES[args.fixture])
    elif args.offline_seed or args.offline_output:
        parser.error("Specify both offline arguments or neither")
    else:
        native_probe(*FIXTURES[args.fixture], args.verify_advance)
