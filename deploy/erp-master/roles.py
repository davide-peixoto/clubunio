"""Isolated club role provisioning."""
import json
import frappe
from frappe.permissions import get_rights, setup_custom_perms
from clubunio_accounting import policy

prefix = "CU "
asset = prefix + "Assets"
admin = prefix + "ERP Admin"
sales = prefix + "Sales"
purchase = prefix + "Purchase"
office = policy.PROFILES["office"][2][0]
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
partners.update({"Customer", "Supplier"})
reader_docs = {"Sales Invoice","Purchase Invoice","GL Entry","Payment Entry","Journal Entry","Company",
               "Account","Bank Account","Cost Center","Fiscal Year"}
managed_docs = sorted(asset_docs | set(restricted) | partners | reader_docs | {
    "Company", "Sales Invoice", "Purchase Invoice", "GL Entry", "Payment Entry",
    "Journal Entry", "Bank Transaction", "Project", "Task", "Quality Inspection",
})
reports = {"Fixed Asset Register": asset, "Sales Register": sales}

db = frappe.db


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
    policy.verify_company()
    for role in (asset,admin,sales,purchase):
        if not db.exists("Role",role):
            frappe.get_doc(dict(doctype="Role", role_name=role, desk_access=1)).insert()
    if not db.exists("Role", office):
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
        if dt in partners | {"Sales Invoice","Purchase Invoice","GL Entry","Payment Entry","Journal Entry"}:
            change(dt,"ClubUnio Finance Office",{"read","select"})
        frappe.clear_cache(doctype=dt)
    for report, role in reports.items():
        current = report_roles(report, "Custom Role")
        roles = current if current is not None else report_roles(report, "Report")
        if not roles:
            raise RuntimeError("Report without an existing audience " + report)
        if role not in roles:
            set_report(report, sorted(set(roles) | {role}))
