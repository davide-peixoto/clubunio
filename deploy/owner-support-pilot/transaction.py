# Appended to support.py by pilot.py, executed inside the existing Pi backend.
import json
import os
import sys

import frappe

mode = sys.argv[1]
os.chdir("/home/frappe/frappe-bench/sites")
frappe.init(site=SITE, sites_path=".")
frappe.connect()
try:
    frappe.set_user("Administrator")
    frappe.flags.mute_emails = True
    if frappe.db.count("Email Account", {"enable_outgoing": 1}):
        raise RuntimeError("Outbound mail enabled")
    before = run(frappe, "check")
    result = run(frappe, "apply" if mode == "rehearse" else mode)
    if mode in ("apply", "rehearse"):
        if run(frappe, "apply")["inserted"] or run(frappe, "verify")["missing"]:
            raise RuntimeError("Repeat check failed")
    if mode == "apply":
        frappe.db.commit()
    else:
        frappe.db.rollback()
    after = run(frappe, "check")
    if after["missing"] != (0 if mode == "apply" else before["missing"]):
        raise RuntimeError("Unexpected post-transaction state")
    print(json.dumps({"mode": mode, "remaining": after["missing"], **result}))
finally:
    frappe.db.rollback()
    frappe.destroy()
