"""Verify the two generated DEV sites use different databases and the expected template."""

import json
import os
import re
import tempfile
from pathlib import Path

import frappe

from contract import POOL, technical_site
from permissions import ADMIN_ROLE, OFFICE_ROLE, SERVICE_ROLE
from provision import SITES
from swiss_reference import create_snapshot, transfer
from test_contract import QRR, REQUEST


def probe(site, club, lang):
    frappe.init(site)
    if not (
        frappe.conf.get("clubunio_finance_pool") == POOL
        and frappe.conf.get("db_host") == "db"
        and frappe.conf.get("mute_emails")
        and frappe.conf.get("pause_scheduler")
    ):
        raise ValueError("Unexpected site binding")
    db = frappe.conf.db_name
    frappe.connect()
    try:
        connector = "clubunio-connector@" + site
        data = {
            "company": frappe.get_all("Company", pluck="name"),
            "accounts": frappe.get_all("Account", filters={"account_number": ["in", ["3300", "6300"]]}, pluck="account_number"),
            "fiscal_year": frappe.db.get_value("Fiscal Year", "2026-2027", ["year_start_date", "year_end_date"]),
            "language": frappe.db.get_single_value("System Settings", "language"),
            "login_disabled": frappe.db.get_single_value("Website Settings", "disable_signup"),
            "invoices": frappe.db.count("Sales Invoice"),
            "payments": frappe.db.count("Payment Entry"),
            "reference_field": frappe.get_meta("Sales Invoice").get_field("custom_clubunio_reference").unique,
            "connector_role": SERVICE_ROLE in frappe.get_roles(connector),
            "connector_can_draft": frappe.has_permission("Sales Invoice", "create", user=connector),
            "connector_can_submit": frappe.has_permission("Sales Invoice", "submit", user=connector),
            "connector_can_pay": frappe.has_permission("Payment Entry", "create", user=connector),
            "connector_can_manage_users": frappe.has_permission("User", "create", user=connector),
            "interactive_roles": frappe.db.count("Role", {"name": ["in", [ADMIN_ROLE, OFFICE_ROLE]]}),
        }
        if (
            data["company"] != [club] or set(data["accounts"]) != {"3300", "6300"}
            or [str(value) for value in data["fiscal_year"]] != ["2026-07-01", "2027-06-30"]
            or data["language"] != lang or not data["login_disabled"] or not data["reference_field"]
            or data["invoices"] or data["payments"]
            or not data["connector_role"] or not data["connector_can_draft"] or data["connector_can_submit"]
            or data["connector_can_pay"] or data["connector_can_manage_users"] or data["interactive_roles"] != 2
        ):
            raise ValueError("Native template invariants differ")
        return db, data
    finally:
        frappe.destroy()


def exercise_reference_transfer(site, other_db, company):
    frappe.init(site)
    frappe.connect()
    frappe.set_user("Administrator")
    try:
        try:
            frappe.db.sql(f"SELECT name FROM `{other_db}`.`tabCompany` LIMIT 1")
        except Exception as error:
            if not error.args or error.args[0] not in (1044, 1142):
                raise
        else:
            raise ValueError("The site database account could read another club's company")

        invoice = frappe.get_doc({
            "doctype": "Sales Invoice", "name": "CLU-DEV-QR-NATIVE-PROBE",
            "company": company, "customer": "Synthetic reference probe",
            "posting_date": "2026-12-01", "docstatus": 0, "currency": "CHF",
            "grand_total": 123.45, "custom_clubunio_qrr": QRR,
        })
        # The fixture needs an existing row for the migration, without making an accounting booking.
        invoice.db_insert()
        with tempfile.TemporaryDirectory() as directory:
            manifest = Path(directory) / "references.json"
            evidence = create_snapshot(frappe, manifest)
            if evidence["conflicts"] or evidence["references"] != 1:
                raise ValueError("Native reference snapshot differs")
            pin = evidence["manifest_sha256"]
            if transfer(frappe, manifest, pin)["updated"] != 1 or transfer(frappe, manifest, pin)["updated"]:
                raise ValueError("Native reference transfer is not idempotent")
            stored = frappe.db.get_value(
                "Sales Invoice", invoice.name, ["custom_clubunio_qrr", "esr_reference_code"],
            )
            if list(stored) != [QRR, QRR]:
                raise ValueError("Native reference transfer changed the old reference")
        return {"cross_database_read_denied": True, "reference_transfer": True, "duplicate_write_on_retry": False}
    finally:
        frappe.db.rollback()
        frappe.destroy()


def main():
    os.chdir(SITES)
    first = technical_site(REQUEST)
    second = technical_site(dict(REQUEST, site_uuid="e9bc92d0-1974-4fcb-af0b-97d6c6df333c"))
    db_a, result_a = probe(first, REQUEST["legal_name"], "de")
    db_b, result_b = probe(second, "ClubUnio DEV Proof B", "en")
    if db_a == db_b or not all(re.fullmatch(r"[0-9a-f_]{8,32}", name) for name in (db_a, db_b)):
        raise ValueError("The two sites do not have separate generated databases")
    references = exercise_reference_transfer(first, db_b, REQUEST["legal_name"])
    print(json.dumps({
        "environment": "dev", "sites": 2, "isolated_databases": True,
        "site_a": result_a, "site_b": result_b, **references,
    }, default=str))


if __name__ == "__main__":
    main()
