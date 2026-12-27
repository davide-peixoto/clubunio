"""Stage-only constraints for Frappe v16. Run in bench/sites using the container Python.
Usage: python - 253 plan|apply|verify|rollback < permissions.py
"""
import json
import os
import sys
from pathlib import Path

import frappe
from frappe.permissions import get_rights, setup_custom_perms

SITES = {
    "253": ("sv-sissach-erp-pilot.stage.clubunio.com", "SV Sissach – ERPNext Pilot"),
    "264": ("club-6cb48bac5be54fec9156b7161920c40f.erp-stage.internal", "FC Auenblick Stage"),
}
tenant, action = sys.argv[1:]
site, company = SITES[tenant]
if action not in ("plan", "apply", "verify", "rollback"):
    raise ValueError(action)
frappe.init(site=site)
frappe.connect()
if frappe.local.site != site or frappe.get_all("Company", pluck="name", limit_page_length=2) != [company]:
    raise RuntimeError("Stage company mismatch")
if tenant == "253":
    from clubunio_accounting import policy253 as policy
else:
    from clubunio_accounting import stage_policy as policy
policy.verify_company()
prefix = "CU" + tenant + " "
asset = prefix + "Assets"
admin = prefix + "ERP Admin"
sales = prefix + "Sales"
purchase = prefix + "Purchase"
office = "CU264 Read Only" if tenant == "264" else policy.PROFILES["office"][2][0]
for role in (asset,admin,sales,purchase):
    if not frappe.db.exists("Role", {"name": role, "disabled": 0}):
        raise RuntimeError("Missing Stage role " + role)

# Derived financial entries are posted by the ERP, never granted for direct editing.
asset_docs = {
    "Asset", "Asset Category", "Asset Capitalization", "Asset Depreciation Schedule",
    "Asset Repair", "Asset Value Adjustment", "Asset Maintenance", "Asset Movement",
    "Asset Activity", "Asset Maintenance Log", "Asset Maintenance Team",
    "Asset Shift Allocation", "Asset Shift Factor",
}
# ERPNext's standard roles overlap beyond their own workspace. Do not constrain
# genuinely shared read-only reference data (customers, items, cost centres).
restricted = {
    "Work Order": {"Stock User"},
    "Stock Ledger Entry": {"Accounts Manager"},
    "Stock Entry": {"Manufacturing User"},
    "Sales Order": {"Stock User", "Accounts User"},
    "Purchase Order": {"Stock User"},
    "Quality Inspection Parameter": {"Stock User", "Manufacturing User"},
    "Quality Inspection Parameter Group": {"Stock User", "Manufacturing User"},
    "Quality Inspection Template": {"Stock User", "Manufacturing User"},
}
partners = {"Address", "Contact"}
if tenant == "264":
    partners.update({"Customer", "Supplier"})
reader_docs = {"Sales Invoice","Purchase Invoice","GL Entry","Payment Entry","Journal Entry","Company",
               "Account","Bank Account","Cost Center","Fiscal Year"} if tenant == "264" else set()
managed_docs = sorted(asset_docs | set(restricted) | partners | reader_docs | {
    "Company", "Sales Invoice", "Purchase Invoice", "GL Entry", "Payment Entry",
    "Journal Entry", "Bank Transaction", "Project", "Task", "Quality Inspection",
})
reports = {"Fixed Asset Register": asset, "Sales Register": sales}
backup = Path(frappe.get_site_path(".cu-stage-module-acl-v1.json"))
db = frappe.db


def snapshot():
    # Do not back up user, company or transaction records.
    def role_record(r):
        return {k: r.get(k) for k in ("role", "permlevel", "if_owner", "mask", *get_rights(r.parent))}
    return {
        "site": site,
        "documents": {
            dt: sorted([role_record(r) for r in frappe.get_all("Custom DocPerm", filters={"parent": dt}, fields=["*"])],
                       key=lambda r: json.dumps(r, sort_keys=True))
            for dt in managed_docs
        },
        "reports": {r: report_roles(r, "Custom Role") for r in reports},
    }


def report_roles(report, dt):
    name = db.get_value(dt, {"report": report}) if dt == "Custom Role" else report
    if not name:
        return None
    return sorted({row.role for row in frappe.get_doc(dt, name).roles})


def set_report(report, roles):
    name = db.get_value("Custom Role", {"report": report})
    if roles is None:
        if name:
            frappe.delete_doc("Custom Role", name)
        return
    doc = frappe.get_doc("Custom Role", name) if name else frappe.new_doc("Custom Role")
    doc.report = report
    doc.set("roles", [{"role": r} for r in roles])
    doc.save()


def change(dt, role, rights):
    row = db.get_value("Custom DocPerm", {"parent":dt,"role":role,"permlevel":0,"if_owner":0},"name")
    if not row and not rights:
        return
    values = {right: int(right in rights) for right in get_rights(dt)}
    if not row:
        frappe.get_doc(dict(doctype="Custom DocPerm", parent=dt, parenttype="DocType",
            parentfield="permissions", role=role, permlevel=0, **values)).insert()
    else:
        db.set_value("Custom DocPerm", row, values)


def apply():
    if tenant == "264" and not db.exists("Role", office):
        frappe.get_doc(dict(doctype="Role", role_name=office, desk_access=1)).insert()
    for dt in managed_docs:
        setup_custom_perms(dt)
        # Disable sharing on sensitive operational documents: an ad hoc share
        # cannot stand in for a ClubUnio role. Existing direct shares abort.
        if db.exists("DocShare", {"share_doctype": dt}):
            raise RuntimeError("Review existing shares for " + dt)
        for row in frappe.get_all("Custom DocPerm", filters={"parent":dt}, fields=["name","role","share","permlevel","read","select","if_owner"]):
            if dt in ("Address","Contact") and row.role=="All" and row.if_owner:
                db.set_value("Custom DocPerm",row.name,{k:0 for k in get_rights(dt) if k not in ("read","select")})
            if row.role not in policy.MANAGED:
                continue
            if dt in partners:
                continue
            if row.role in restricted.get(dt, set()) or (dt in asset_docs and row.role != asset):
                db.set_value("Custom DocPerm", row.name, {k:0 for k in get_rights(dt)})
            else:
                if row.share:
                    db.set_value("Custom DocPerm", row.name, "share", 0)
                if row.select and not row.read:
                    db.set_value("Custom DocPerm", row.name, "select", 0)
        if dt in asset_docs:
            fields = {"read", "report"}
            if dt in ("Asset", "Asset Movement"):
                fields |= {"create", "write", "submit", "print"}
            change(dt, asset, fields)
            # Keep management operations available to the explicit ERP admin.
            if dt not in ("Asset Activity", "Asset Depreciation Schedule"):
                fields = {"read", "create", "write", "report", "print"}
                if frappe.get_meta(dt).is_submittable:
                    fields |= {"submit", "cancel", "amend"}
                change(dt, admin, fields)
        if dt == "Company":
            change(dt, "Accounts Manager", {"read"})
            change(dt, admin, {"read", "write"})
        if dt == "Sales Invoice":
            change(dt, sales, {"read","create","write","submit","print","report"})
        if dt == "Purchase Invoice":
            change(dt, purchase, {"read","create","write","submit","print","report"})
        if dt in reader_docs:
            change(dt, office, {"read","select"})
        if tenant == "264" and dt in partners | {"Sales Invoice","Purchase Invoice","GL Entry","Payment Entry","Journal Entry"}:
            change(dt,"ClubUnio Finance Office",{"read","select"})
        frappe.clear_cache(doctype=dt)
    for report, role in reports.items():
        current = report_roles(report, "Custom Role")
        roles = current if current is not None else report_roles(report, "Report")
        if not roles:
            raise RuntimeError("Report without an existing audience " + report)
        if role not in roles:
            set_report(report, sorted(set(roles) | {role}))


def restore(original):
    for dt, rows in original["documents"].items():
        db.delete("Custom DocPerm", {"parent": dt})
        for values in rows:
            frappe.get_doc(dict(doctype="Custom DocPerm", parent=dt, parenttype="DocType",
                parentfield="permissions", **values)).insert()
        frappe.clear_cache(doctype=dt)
    for report, roles in original["reports"].items():
        set_report(report, roles)


def main():
    original = snapshot()
    if action == "verify":
        saved = json.loads(backup.read_text())
        if original != saved["after"]:
            raise RuntimeError("Stage permissions changed since installation")
        print("Stage",tenant,"verified",len(managed_docs),"DocTypes,",len(reports),"reports")
        return
    if action == "rollback":
        saved = json.loads(backup.read_text())
        if saved["after"] != original:
            raise RuntimeError("Current permissions differ from the applied version")
        restore(saved["before"])
        if snapshot() != saved["before"]:
            raise RuntimeError("Rollback mismatch")
        db.commit()
        backup.rename(backup.with_suffix(".restored.json"))
        frappe.clear_cache()
        print("Stage", tenant, "rollback verified")
        return
    apply()
    candidate = snapshot()
    count = sum(original["documents"][dt] != candidate["documents"][dt] for dt in managed_docs)
    print("Stage", tenant, action, "changed DocTypes", count, "of", len(managed_docs),
          "reports", sum(original["reports"][r] != candidate["reports"][r] for r in reports))
    if original == candidate:
        db.rollback()
        return
    if action == "apply":
        if backup.exists():
            prior = json.loads(backup.read_text())
            for dt in partners | reader_docs:
                if dt not in prior["after"]["documents"]:
                    for key in ("before", "after"):
                        prior[key]["documents"][dt] = original["documents"][dt]
            # A repeat of the Stage 264 operator can restore draft rights for
            # the historic office profile. Revoke these specific flags only.
            if tenant == "264":
                for dt in partners | {"Sales Invoice", "Purchase Invoice"}:
                    rows = original["documents"][dt]
                    for row in rows:
                        if row["role"] == "ClubUnio Finance Office" and not row["permlevel"]:
                            row.update(create=0, write=0, print=0)
                    rows.sort(key=lambda r: json.dumps(r,sort_keys=True))
            if prior["after"] != original:
                raise RuntimeError("Unexpected permission drift")
            original = prior["before"]
        pending = backup.with_suffix(".pending")
        with os.fdopen(os.open(pending, os.O_CREAT|os.O_EXCL|os.O_WRONLY, 0o600), "w") as handle:
            json.dump({"before":original,"after":candidate},handle,sort_keys=True)
        db.commit()
        pending.replace(backup)
        frappe.clear_cache()
    else:
        db.rollback()


try:
    main()
finally:
    db.rollback()
    frappe.destroy()
