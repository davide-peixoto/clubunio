"""Run only two approved site-local methods in a fresh process."""
import hashlib
import inspect
import json
import os
import sys

import frappe

SITE = "erp-dev.clubunio.com"
APPROVED = {
    "counts": ("frappe.desk.notifications.clear_notifications", "Daily Maintenance",
               "08e93ac9e157b2e8b7d17f0b87f99c4ab53118bce8832c45a3b2815add36c7e8"),
    "preferences": ("frappe.model.utils.user_settings.sync_user_settings", "Hourly Maintenance",
                    "3f236b49f9da5eb1e0b1c5f0c8197cd7bcd77cc341eeb7ac65bf65675bbf5df9"),
}


def require(condition):
    if not condition:
        raise RuntimeError("Unexpected owner maintenance configuration")


def run(task, isolated=False):
    method, frequency, digest = APPROVED[task]
    require(frappe.local.site == SITE and frappe.conf.pause_scheduler
            and frappe.conf.db_host == ("qa-db" if isolated else "db")
            and frappe.get_installed_apps() == ["frappe", "erpnext", "erpnextswiss", "cu_owner_issue"])
    require(frappe.get_hooks("notification_config") == ["frappe.core.notifications.get_notification_config",
                                                        "erpnext.startup.notifications.get_notification_config"])
    jobs = frappe.get_all("Scheduled Job Type", filters={"method": method}, fields=["stopped", "frequency"])
    require(len(jobs) == 1 and not jobs[0].stopped and jobs[0].frequency == frequency)
    impl = frappe.get_attr(method)
    require(hashlib.sha256(inspect.getsource(impl).encode()).hexdigest() == digest)
    frappe.flags.mute_emails = True
    require(not frappe.db.count("Email Account") and not frappe.db.count("Email Queue"))
    before = frappe.db.count("Scheduled Job Log")
    impl()
    require(not frappe.db.count("Email Queue") and frappe.db.count("Scheduled Job Log") == before)
    if task == "preferences":
        frappe.db.commit()
    else:
        frappe.db.rollback()


if __name__ == "__main__":
    os.chdir("sites")
    frappe.init(site=SITE, sites_path=".")
    frappe.connect()
    try:
        run(sys.argv[1])
        print(json.dumps({"job": sys.argv[1], "ok": True}))
    finally:
        frappe.db.rollback()
        frappe.destroy()
