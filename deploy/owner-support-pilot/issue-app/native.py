"""Disposable bench only. Drive both real REST interfaces without external access."""
import json
import os
from pathlib import Path
import sys
import subprocess
from uuid import uuid4

import frappe
from frappe.app import application
from frappe.installer import remove_from_installed_apps
from werkzeug.test import Client
from werkzeug.wrappers import Response


def check(ok, reason):
    if not ok:
        raise RuntimeError(reason)


app = "cu_owner_issue"
site = "erp-dev.clubunio.com"
config, site_script = json.load(sys.stdin)
check(config["db_host"] == "qa-db" and config["db_name"].startswith("cu_owner_app_"), "Not a clone")
os.chdir("/home/frappe/frappe-bench/sites")
root = Path(site)
root.mkdir(mode=0o700)
for sub in ("public", "private", "logs"):
    (root / sub).mkdir()
(root / "site_config.json").write_text(json.dumps(config))
Path("common_site_config.json").write_text(json.dumps({
    "db_host": "qa-db", "redis_cache": "redis://qa-redis:6379", "redis_queue": "redis://qa-redis:6379"
}))
Path("apps.txt").write_text("frappe\nerpnext\nerpnextswiss\ncu_owner_issue\n")
frappe.init(site=site, sites_path=".")
frappe.connect()
check(frappe.conf.db_host == "qa-db" and not frappe.db.count("Email Account", {"enable_outgoing": 1}), "Nonlocal")
prior = list(frappe.get_installed_apps())
check(app not in prior and len(prior) == 3, "Unexpected apps")
frappe.destroy()


def operation(mode):
    result = subprocess.check_output([sys.executable, "-c", site_script, mode],
                                     cwd="/home/frappe/frappe-bench", timeout=120)
    return json.loads(result.decode().split("CU_CHECK=")[-1])


baseline = operation("baseline")
for mode in ("install", "verify", "remove", "install", "verify"):
    check(operation(mode) == baseline, "Operator drift after " + mode)
frappe.init(site=site, sites_path=".")
frappe.connect()
check(app in frappe.get_installed_apps(), "Installation")
creds = {}
for env in ("dev", "stage"):
    user = frappe.get_doc("User", f"owner-interface-{env}@example.invalid")
    check(user.user_type == "Website User" and user.enabled, "API privilege drift")
    # This disposable DB has synthetic users. Capture the generated secret once.
    check(frappe.conf.db_host == "qa-db" and frappe.conf.db_name.startswith("cu_owner_app_"), "Not a clone")
    from frappe.core.doctype.user.user import generate_keys
    keys = generate_keys(user.name)
    user.reload()
    creds[env] = {"Authorization": "token " + user.api_key + ":" + keys["api_secret"]}
frappe.db.commit()
frappe.destroy()


def request(env, method, route, data=None, denied=False):
    r = Client(application, Response).open("/api/resource/" + route, method=method, json=data,
                                           headers=creds[env], base_url="http://" + site)
    check(r.status_code == 403 if denied else r.status_code < 300,
          f"{method} {route.split('/')[0]}: {r.status_code} {(r.get_json(silent=True) or {}).get('exc_type')}")
    return None if denied else r.get_json()["data"]


ticket = str(uuid4())
seen = set()
for env, origin in [("dev", "https://dev.clubunio.ch"), ("stage", "https://stage.clubunio.com")]:
    prefix = "clubunio:owner:clubunio-" + env + ":"
    tenant = prefix + "tenant:999999001"
    customer = request(env, "POST", "Customer", {"customer_name": "Synthetic CU owner " + env,
        "customer_type": "Company", "customer_group": "Commercial", "territory": "Switzerland",
        "custom_clubunio_owner_reference": tenant})
    data = {"subject": "Synthetic", "customer": customer["name"], "description": "Test", "status": "Open",
            "custom_clubunio_owner_reference": prefix + "ticket:" + ticket,
            "custom_clubunio_tenant_reference": tenant,
            "custom_clubunio_platform_url": origin + "/platform/support?ticket=" + ticket}
    request(env, "POST", "Issue", dict(data, custom_clubunio_tenant_reference=tenant + "1"), True)
    request(env, "POST", "Issue", dict(data, custom_clubunio_platform_url="https://invalid.example"), True)
    request("stage" if env == "dev" else "dev", "POST", "Issue", data, True)
    issue = request(env, "POST", "Issue", data)
    found = request(env, "GET", "Issue/" + issue["name"])
    check(found.get("customer") == customer["name"] and found["status"] == "Open"
          and found["custom_clubunio_owner_reference"] == data["custom_clubunio_owner_reference"]
          and found["custom_clubunio_tenant_reference"] == tenant, "Link lost")
    seen.add(found["name"])
    request(env, "POST", "ClubUnio%20Support%20Reply", {"issue": issue["name"], "body": "Negative"}, True)
    request(env, "POST", "Payment%20Entry", {}, True)
check(len(seen) == 2, "Environment collision")
frappe.init(site=site, sites_path=".")
frappe.connect()
check(not frappe.db.count("Email Queue"), "Unexpected e-mail")
remove_from_installed_apps(app)
frappe.clear_cache()
frappe.destroy()
frappe.init(site=site, sites_path=".")
frappe.connect()
check(list(frappe.get_installed_apps()) == prior, "Rollback")
frappe.destroy()
print("CU_NATIVE_OK")
