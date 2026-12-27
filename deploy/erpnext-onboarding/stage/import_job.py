"""Operator entry point. Read a private normalised annual snapshot on STDIN."""
import json, os, sys, fcntl
from pathlib import Path
from annual import preview, migrate, check


def unique(rows):
    result={}
    for key,value in rows:
        check(key not in result,"duplicate key")
        result[key]=value
    return result


def run(action,expected):
    import frappe
    from contract import technical_site
    from provision import ensure_pool,SECRET_ROOT,SITES
    ensure_pool()
    job=json.loads((SECRET_ROOT/"job.json").read_text())
    n=job["tenant"]
    check(type(n) is int and n>253 and os.environ["CLUBUNIO_ERP_POOL"]==f"clubunio-erp-stage-{n}","pool")
    check(job["request"]==expected and job["template"]=="ch-club-v1" and not job["managed"],"job")
    check(action in ("preview","apply"),"mode")
    data=sys.stdin.buffer.read(64*1024*1024+1)
    check(len(data)<=64*1024*1024,"snapshot too large")
    source=json.loads(data,object_pairs_hook=unique)
    digest=preview(job,source)
    check(all(type(v) is int for v in source["balances"].values()) and sum(source["balances"].values())==0,"balances")
    check(all(v==0 for v in source["outstanding"].values()),"open balances require separate reconciliation")
    if action=="preview":
        return dict(fingerprint=digest,invoices=len(source["invoices"]),allocations=len(source["allocations"]))
    check(len(sys.argv)==4 and sys.argv[3]==digest,"preview mismatch")
    site=technical_site(dict(site_uuid=expected))
    record=json.loads((SECRET_ROOT/"sites"/(site+".json")).read_text())["result"]
    check(record["site_uuid"]==expected and record["environment"]=="stage" and record["site"]==site,"site")
    os.chdir(SITES)
    with (SECRET_ROOT/"annual.lock").open("a") as lock:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        frappe.init(site)
        frappe.connect()
        try:
            frappe.set_user("Administrator")
            result=migrate(frappe,job,source,record["connection"])
            frappe.db.commit()
            return result
        finally:
            frappe.db.rollback()
            frappe.destroy()


if __name__=="__main__":
    try:
        print(json.dumps(run(*sys.argv[1:3])))
    except Exception as error:
        sys.exit("Stage import refused: "+type(error).__name__)
