"""Validate the isolated rehearsal before installing only two unassigned roles on the Pi."""
import hashlib
import json
import os
from pathlib import Path
import socket
import subprocess
import sys

OWNER = "clubunio-erp-dev-backend-1"
HOME = Path("/root/clubunio-releases/owner-rights-20261226")

RUN = """
import os, json, sys, frappe
mode = sys.argv[1]
os.chdir("/home/frappe/frappe-bench/sites")
frappe.init(site="erp-dev.clubunio.com", sites_path=".")
frappe.connect()
try:
    exec(sys.stdin.read())
    guard(False)
    tables = ["Issue", REPLY, "Customer", "User", "Has Role", "User Permission",
              "Email Queue", "Sales Invoice", "Payment Entry"]
    before = {t: frappe.db.count(t) for t in tables}
    original_policy = original(acl())
    result = install(verify=mode == "verify")
    require(not install(verify=True)["new_roles"], "Not idempotent")
    require({t: frappe.db.count(t) for t in tables} == before, "Unexpected data change")
    if mode == "apply":
        frappe.db.commit()
    else:
        frappe.db.rollback()
    for dt in POLICY:
        frappe.clear_cache(doctype=dt)
    require(original(acl()) == original_policy, "Effective permission drift")
    if mode == "rehearse" and result["new_roles"]:
        require(not any(frappe.db.exists("Role", role) for role in TITLES), "Rollback failed")
    else:
        install(verify=True)
    print(json.dumps({"mode": mode, **result}))
finally:
    frappe.db.rollback()
    frappe.destroy()
"""


def main():
    if os.geteuid() != 0 or socket.gethostname() != "svs-pi-server" or Path.cwd() != HOME:
        raise RuntimeError("Wrong host or release folder")
    if sys.argv[1:] not in (["rehearse"], ["apply"], ["verify"]):
        raise ValueError("Expected rehearse, apply or verify")
    os.umask(0o077)
    source = (HOME / "configure.py").read_bytes()
    backup = HOME / "backup"
    meta = json.loads((backup / "latest.json").read_text())
    proof = json.loads((HOME / "copy-proof.json").read_text())
    image = subprocess.check_output(["docker", "inspect", "--format", "{{.Image}}", OWNER], text=True).strip()
    if (meta["site"] != "erp-dev.clubunio.com" or not meta["authenticated_decrypt_verified"]
            or hashlib.sha256((backup / meta["file"]).read_bytes()).hexdigest() != meta["sha256"]
            or proof["rights_sha256"] != hashlib.sha256(source).hexdigest()
            or image != proof["image_id"] or proof["case_grants_checked"] != 2
            or not all(proof[key] for key in ("isolated_restore", "cross_environment_denied",
                       "editor_approver_split", "revocation_denied", "rollback_ok",
                       "effective_acl_preserved", "isolated_network", "live_database_not_used"))):
        raise RuntimeError("Verify Pi backup, image and native permission test")
    subprocess.run(["docker", "exec", "-i", OWNER, "env/bin/python", "-c", RUN, sys.argv[1]],
                   input=source, check=True, timeout=120)


if __name__ == "__main__":
    main()
