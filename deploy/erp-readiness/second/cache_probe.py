"""On the Stage Pi verify real operator and web Redis selections and hook isolation."""
import fcntl
import os
from pathlib import Path
import secrets
import subprocess

ROOT=Path("/opt/clubunio-erp-stage-264")
WEB=ROOT.name+"-web-1"
IMAGE="sha256:b1d6ea530584648368aa4bfeda933225e40ee44403f50002c464e753db5da454"
CHECK="""
import os, sys
import frappe
os.chdir("/home/frappe/frappe-bench/sites")
frappe.init(site="club-6cb48bac5be54fec9156b7161920c40f.erp-stage.internal")
frappe.connect()
assert frappe.conf.clubunio_stage_tenant==264
assert frappe.get_all("Company",pluck="name")==["FC Auenblick Stage"]
process,key=sys.argv[1:3]
operator=process=="operator"
cache_db=14 if operator else 0
queue_db=15 if operator else 1
assert frappe.cache.connection_pool.connection_kwargs["db"] == cache_db
assert frappe.conf.redis_queue == "redis://redis:6379/"+str(queue_db)
from frappe.utils.background_jobs import get_redis_conn
assert get_redis_conn().connection_pool.connection_kwargs["db"]==queue_db
if operator:
    assert frappe.cache.get_value(key) is None
    frappe.cache.set_value(key,"operator",expires_in_sec=120)
    assert frappe.cache.get_value(key)=="operator"
    assert frappe.get_hooks("auth_hooks")==["clubunio_accounting.sso.guard"]
else:
    if process=="before":
        frappe.cache.set_value(key,"web",expires_in_sec=120)
    assert frappe.cache.get_value(key)=="web"
    assert "clubunio_accounting.sso.authorize_erp_request" in frappe.get_hooks("auth_hooks")
    hooks=frappe.get_hooks("boot_session")
    assert "clubunio_accounting.stage_policy.boot" in hooks
    assert "clubunio_accounting.cu_navigation.boot" in hooks
    from clubunio_accounting import stage_policy
    assert stage_policy.expected({"roles":["office"]})=={"CU264 Read Only"}
frappe.db.rollback()
frappe.destroy()
print("PASS",process,cache_db,queue_db)
"""


def main():
    if ROOT!=Path.cwd():
        raise RuntimeError("Wrong Stage root")
    lock=(ROOT/".lock").open("a")
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    key="stage264-isolation-"+secrets.token_hex(12)
    docker=["sudo","-n","docker"]
    if subprocess.check_output(docker+["inspect",WEB,"--format","{{.Image}}"],text=True).strip()!=IMAGE:
        raise RuntimeError("Unexpected Stage image")
    web=docker+["exec",WEB,"env/bin/python","-B","-c",CHECK]
    op=docker+["compose","-p",ROOT.name,"-f","operator/compose.yaml","run","--rm","--no-deps","-T",
               "--pull","never","operator","-B","-c",CHECK,"operator",key]
    op=["sudo","-n","env","CLUBUNIO_ERP_DEV_IMAGE="+IMAGE,"CLUBUNIO_ERP_DEV_SECRETS="+str(ROOT/"secrets")]+op[2:]
    subprocess.run(web+["before",key],check=True)
    subprocess.run(op,check=True)
    subprocess.run(web+["after",key],check=True)


if __name__=="__main__":
    main()
