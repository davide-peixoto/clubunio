"""Single-site operation inside the verified image. No synthetic records on the bound site."""
import hashlib
import json
import os
import sys

import frappe
from frappe.installer import install_app, remove_from_installed_apps


def require(ok):
    if not ok:
        raise RuntimeError("Operator site check failed")


def evidence():
    result = {}
    for dt in ["Customer", "Sales Invoice", "Payment Entry", "Bank Transaction", "Issue", "ClubUnio Support Reply",
               "Has Role", "Custom DocPerm", "DocPerm", "User Permission"]:
        rows = frappe.db.sql("select * from `tab" + dt + "` order by name", as_dict=True)
        result[dt] = hashlib.sha256(json.dumps(rows, default=str, sort_keys=True).encode()).hexdigest()
    for dt in ["User", "Email Queue"]:
        result[dt] = frappe.db.count(dt)
    return result


site, app = "erp-dev.clubunio.com", "cu_owner_issue"
os.chdir("/home/frappe/frappe-bench/sites")
frappe.init(site=site, sites_path=".")
frappe.connect()
try:
    require(frappe.local.site == site and frappe.session.user == "Administrator")
    require(not frappe.db.count("Email Account", {"enable_outgoing": 1}))
    frappe.flags.mute_emails = True
    mode = sys.argv[1]
    expected = ["frappe", "erpnext", "erpnextswiss"]
    require(frappe.get_installed_apps() in (expected, expected + [app]))
    for env in ("dev", "stage"):
        actor = "owner-interface-" + env + "@example.invalid"
        require(frappe.db.get_value("User", actor, "user_type") == "Website User"
                and frappe.has_permission("Issue", "create", user=actor)
                and not frappe.has_permission("ClubUnio Support Reply", "submit", user=actor)
                and not frappe.has_permission("Payment Entry", "create", user=actor))
    if mode == "install":
        require(app not in frappe.get_installed_apps())
        install_app(app)
    elif mode == "remove" and app in frappe.get_installed_apps():
        remove_from_installed_apps(app)
    if mode in ("install", "remove"):
        # A permission check may already have populated local.doc_events_hooks.
        # Use the same fresh context as the next REST request.
        frappe.clear_cache()
        frappe.destroy()
        frappe.init(site=site, sites_path=".")
        frappe.connect()
    if mode in ("install", "verify"):
        import cu_owner_issue
        require(frappe.get_installed_apps() == expected + [app] and cu_owner_issue.__version__ == "1.0.0")
        hooks = frappe.get_doc_hooks().get("Issue", {})
        for event in ("before_validate", "before_save"):
            require(hooks[event].count("cu_owner_issue.binding.preserve") == 1)
    else:
        require(mode in ("baseline", "remove") and frappe.get_installed_apps() == expected)
    print("CU_CHECK=" + json.dumps(evidence()))
finally:
    frappe.db.rollback()
    frappe.destroy()
