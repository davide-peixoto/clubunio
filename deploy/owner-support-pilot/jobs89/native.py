"""In a disposable isolated bench, inventory scheduled actions and exercise approved jobs."""
import ast
import textwrap
from pathlib import Path

import os, sys, json
config, source = json.load(sys.stdin)
if config["db_host"] != "qa-db" or not config["db_name"].startswith("cu_owner_app_"):
    raise RuntimeError("Wrong fixture")
ctx = {"__name__":"fixture"}
exec(source, ctx)
frappe = ctx["frappe"]
require = ctx["require"]
site = ctx["SITE"]
os.chdir("sites")
root = Path(site)
root.mkdir(mode=0o700)
for sub in ("public", "private", "logs"):
    (root / sub).mkdir()
(root/"site_config.json").write_text(json.dumps(config))
Path("common_site_config.json").write_text(json.dumps({
    "db_host":"qa-db","redis_cache":"redis://qa-redis:6379","redis_queue":"redis://qa-redis:6379"
}))
Path("apps.txt").write_text("frappe\nerpnext\nerpnextswiss\ncu_owner_issue\n")
frappe.init(site=site, sites_path=".")
frappe.connect()
require(frappe.conf.db_host == "qa-db" and frappe.conf.mute_emails and frappe.conf.pause_scheduler)
jobs = frappe.get_all("Scheduled Job Type", fields=["name","method","frequency","cron_format","stopped"],
                      order_by="method")
require(len(jobs) == 91 and all(not j.stopped for j in jobs))
schedule = {row.method: (row.frequency, row.cron_format or "") for row in jobs}
require(len(schedule) == len(jobs))
require(ctx["hashlib"].sha256(json.dumps(schedule, sort_keys=True).encode()).hexdigest()
        == "3f845769cd8b0dd0e1b838c0b665e865c442545459c5e4ed808d381fa0ec7527")
for j in jobs:
    try:
        j.due = bool(frappe.get_doc("Scheduled Job Type", j.name).is_event_due())
    except Exception as error:
        j.due = type(error).__name__
    try:
        method = frappe.get_attr(j.method)
        tree = ast.parse(textwrap.dedent(ctx["inspect"].getsource(method)))
        j.calls = sorted(set(ast.unparse(c.func).split(".")[-1] for c in ast.walk(tree) if isinstance(c, ast.Call)))
    except Exception as error:
        j.calls = [type(error).__name__]
print("INVENTORY=" + json.dumps(jobs), flush=True)
require(not frappe.db.count("Email Queue") and not frappe.db.count("Scheduled Job Log"))
from frappe.desk.notifications import get_notification_config
groups = get_notification_config()["for_doctype"]
key = "notification_count:" + next(iter(groups))
frappe.cache.set_value(key, {"Administrator":42})
require(frappe.cache.get_value(key))
frappe.cache.hset("_user_settings", "Issue::Administrator", '{"fixture":true}')
for _ in range(2):
    for task in ("counts", "preferences"):
        ctx["run"](task, isolated=True)
    require(not frappe.cache.get_value(key))
    rows = frappe.db.sql("SELECT data FROM __UserSettings WHERE user='Administrator' AND doctype='Issue'")
    require(len(rows) == 1 and json.loads(rows[0][0]) == {"fixture":True})
try:
    ctx["run"]("unapproved", isolated=True)
except KeyError:
    pass
else:
    raise RuntimeError("Unknown task accepted")
frappe.destroy()
print("CU_NATIVE_OK")
