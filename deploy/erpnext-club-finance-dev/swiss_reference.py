"""Prepare and verify a lossless ERPNextSwiss to ONFUSE reference transfer."""

import argparse
import hashlib
import hmac
import json
import os
import re
from pathlib import Path

from contract import POOL, unique_object


CARRY = (0, 9, 4, 6, 8, 2, 7, 1, 3, 5)
REFERENCE_FIELDS = ("esr_reference", "custom_clubunio_qrr", "esr_reference_code")
INVOICE_FIELDS = ("name", "company", "customer", "docstatus", "posting_date", "currency", "grand_total")


def normalize(value):
    if value is None or value == "":
        return None
    if not isinstance(value, str) or len(value) > 80:
        raise ValueError("Invalid reference type")
    normalized = value.replace(" ", "").upper()
    if re.fullmatch(r"[0-9]{27}", normalized):
        carry = 0
        for digit in normalized:
            carry = CARRY[(carry + int(digit)) % 10]
        if carry == 0:
            return normalized
    if re.fullmatch(r"RF[0-9]{2}[0-9A-Z]{1,21}", normalized):
        expanded = "".join(
            char if char.isdigit() else str(ord(char) - 55)
            for char in normalized[4:] + normalized[:4]
        )
        if int(expanded) % 97 == 1:
            return normalized
    raise ValueError("Unsupported reference format or checksum")


def reference_plan(rows):
    mapping = {}
    names = set()
    owners = {}
    conflicts = []
    for row in rows:
        name = row["name"]
        if not isinstance(name, str) or not name or len(name) > 140 or name in names:
            raise ValueError("Invalid or repeated invoice identifier")
        names.add(name)
        try:
            supplied = {normalize(row.get(field)) for field in REFERENCE_FIELDS} - {None}
        except ValueError:
            conflicts.append({"invoice": name, "reason": "invalid_reference"})
            continue
        if len(supplied) > 1:
            conflicts.append({"invoice": name, "reason": "different_references"})
        elif supplied:
            reference = supplied.pop()
            if reference in owners:
                conflicts.append({"invoice": name, "reason": "reference_already_assigned"})
            else:
                owners[reference] = name
                mapping[name] = reference
    return {"mapping": mapping, "conflicts": conflicts, "invoice_count": len(names)}


def site_guard(frappe, site):
    if not re.fullmatch(r"migration-[a-f0-9]{32}\.localhost", site):
        raise ValueError("Migration requires an isolated DEV rehearsal site")
    frappe.init(site)
    if frappe.conf.get("clubunio_finance_pool") != POOL:
        raise ValueError("Isolated finance pool marker missing")
    if frappe.conf.get("db_host") != "db":
        raise ValueError("Unexpected database host")
    if not frappe.conf.get("mute_emails") or not frappe.conf.get("pause_scheduler"):
        raise ValueError("Migration requires muted email and a paused scheduler")
    frappe.connect()


def read_rows(frappe):
    meta = frappe.get_meta("Sales Invoice")
    fields = list(INVOICE_FIELDS) + [field for field in REFERENCE_FIELDS if meta.has_field(field)]
    return frappe.get_all("Sales Invoice", fields=fields, order_by="name asc", limit_page_length=0)


def snapshot_sha(rows):
    encoded = json.dumps(
        [{field: row[field] for field in INVOICE_FIELDS} for row in rows],
        sort_keys=True, separators=(",", ":"), ensure_ascii=True, default=str,
    )
    return hashlib.sha256(encoded.encode()).hexdigest()


def create_snapshot(frappe, path):
    rows = read_rows(frappe)
    plan = reference_plan(rows)
    plan["invoice_identity_sha256"] = snapshot_sha(rows)
    with path.open("x", encoding="utf-8") as handle:
        json.dump(plan, handle, sort_keys=True, ensure_ascii=False)
    return {
        "invoice_count": plan["invoice_count"], "references": len(plan["mapping"]),
        "conflicts": len(plan["conflicts"]), "manifest_sha256": hashlib.sha256(path.read_bytes()).hexdigest(),
    }


def transfer(frappe, path, expected_hash):
    raw = path.read_bytes()
    if not isinstance(expected_hash, str) or not hmac.compare_digest(hashlib.sha256(raw).hexdigest(), expected_hash):
        raise ValueError("Reference manifest differs from the reviewed snapshot")
    plan = json.loads(raw, object_pairs_hook=unique_object)
    if plan["conflicts"]:
        raise ValueError("Resolve all reference conflicts before transfer")
    if len(set(plan["mapping"].values())) != len(plan["mapping"]):
        raise ValueError("Repeated destination reference")
    if not frappe.get_meta("Sales Invoice").has_field("esr_reference_code"):
        raise ValueError("ONFUSE invoice reference field missing")
    rows = read_rows(frappe)
    if (
        snapshot_sha(rows) != plan["invoice_identity_sha256"]
        or len(rows) != plan["invoice_count"]
        or set(plan["mapping"]) - {row["name"] for row in rows}
    ):
        raise ValueError("Invoice identities or core financial fields changed since snapshot")
    changes = []
    for row in rows:
        name = row["name"]
        expected = plan["mapping"].get(name)
        present = {normalize(row.get(field)) for field in REFERENCE_FIELDS} - {None}
        if present - {expected} or expected is None and present:
            raise ValueError("Retained reference differs from snapshot")
        stored = row.get("esr_reference_code")
        if expected is not None and stored not in (None, "", expected):
            raise ValueError("ONFUSE reference already populated with a different value")
        if expected is not None and not stored:
            if normalize(expected) != expected:
                raise ValueError("Reference plan contains a non-canonical reference")
            changes.append((name, expected))
    for name, value in changes:
        frappe.db.set_value("Sales Invoice", name, "esr_reference_code", value, update_modified=False)
    return {"invoice_count": len(rows), "updated": len(changes)}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("action", choices=("snapshot", "transfer"))
    parser.add_argument("site")
    parser.add_argument("manifest", type=Path)
    parser.add_argument("--manifest-sha256")
    args = parser.parse_args()
    import frappe

    os.umask(0o077)
    site_guard(frappe, args.site)
    try:
        if args.action == "snapshot":
            result = create_snapshot(frappe, args.manifest)
        else:
            result = transfer(frappe, args.manifest, args.manifest_sha256)
            frappe.db.commit()
        print(json.dumps(result))
    except Exception:
        frappe.db.rollback()
        raise
    finally:
        frappe.destroy()


if __name__ == "__main__":
    main()
