"""Stage 264 only. No public arguments, no local credentials and no initial user provisioning."""
from collections import Counter
import sys
import frappe
from frappe.sessions import clear_sessions
from clubunio_accounting import sso, stage_policy as policy

TENANT = 264
HOST = "erp-264-stage.clubunio.com"
SITE = "club-6cb48bac5be54fec9156b7161920c40f.erp-stage.internal"
UUID = "6cb48bac-5be5-4fec-9156-b7161920c40f"
ISSUER = "https://auth.clubunio.com/realms/clubunio"
API = "https://stage.clubunio.com/api/clubunio/stage/erp-sites/264/"
WANTED = {"disabled","active","lazy","error"}


def require(ok):
    if not ok:
        raise RuntimeError("Invalid Stage 264 contract")


def binding():
    require(frappe.local.site == sso.STAGE_SITE == policy.SITE == SITE)
    require(frappe.conf.clubunio_stage_tenant == TENANT and frappe.conf.clubunio_finance_site_uuid == UUID)
    require(frappe.conf.clubunio_finance_pool == sso.POOL == "clubunio-erp-stage-264")
    require(sso.PUBLIC_HOST == HOST and sso.ISSUER == ISSUER and sso.AUTHORIZATION_URL == API+"authorize")
    policy.verify_company()


def exchange(updates):
    binding()
    credentials = sso.site_credentials(HOST,UUID)
    result = sso.private_json("POST", API+"access-sync",
        headers={"Authorization":"Bearer "+credentials["authorization_bearer"],"Accept":"application/json"},
        json={"issuer":ISSUER,"site":UUID,"tenant":TENANT,"updates":updates})
    rows=result.get("rows")
    require(isinstance(rows,list) and len(rows)<=500)
    accounts=set()
    subjects=set()
    for row in rows:
        require(type(row["account"]) is int and row["account"]>0 and row["account"] not in accounts)
        require(type(row["version"]) is int and row["version"]>0)
        require(isinstance(row["subject"],str) and 0<len(row["subject"])<=255 and row["subject"] not in subjects)
        require(row["profile"] in ("none","office","admin","bookkeeper"))
        require("roles" in row)
        if row["profile"]=="none":
            require(row["roles"]==[])
        else:
            require(bool(policy.expected(row)))
        accounts.add(row["account"])
        subjects.add(row["subject"])
    return rows


def reconcile(row):
    user=sso.local_user(HOST,row["subject"])
    require(user.startswith("clubunio-oidc-") and user.endswith("@"+HOST))
    blocked=row["profile"]=="none"
    with frappe.cache.lock("clubunio-oidc-user:"+user,timeout=30,blocking_timeout=3):
        if not frappe.db.exists("User",user):
            return "disabled" if blocked else "lazy"
        account=frappe.get_doc("User",user)
        actual={entry.role for entry in account.roles}
        require(account.name==user and not account.api_key)
        if blocked or actual-policy.MANAGED:
            if account.enabled or actual or row["state"]!="disabled":
                clear_sessions(user=user,keep_current=False,force=True)
                frappe.db.set_value("User",user,"enabled",0)
                if blocked:
                    frappe.db.delete("Has Role",{"parenttype":"User","parent":user})
                frappe.db.commit()
                frappe.clear_cache(user=user)
            return "disabled" if blocked else "error"
        expected=policy.expected(row)
        if not account.enabled or actual!=expected:
            clear_sessions(user=user,keep_current=False,force=True)
            account.set("roles",[{"role":role} for role in sorted(expected)])
            account.enabled=1
            account.save(ignore_permissions=True)
            frappe.db.commit()
            frappe.clear_cache(user=user)
        return "active"


def main():
    frappe.init(site=SITE)
    frappe.connect()
    try:
        rows=exchange([])
        updates=[]
        counts=Counter()
        for row in rows:
            try:
                state=reconcile(row)
            except Exception:
                frappe.db.rollback()
                state="error"
            require(state in WANTED)
            counts[state]+=1
            if row["state"]!=state:
                updates.append({"account":row["account"],"version":row["version"],"state":state})
        if updates:
            saved={(r["account"],r["version"]):r["state"] for r in exchange(updates)}
            require(all(saved.get((u["account"],u["version"]))==u["state"] for u in updates))
        print("Stage 264 ERP reconciliation",dict(counts),"updates",len(updates))
        return 1 if counts["error"] else 0
    finally:
        frappe.destroy()


if __name__=="__main__":
    try:
        sys.exit(main())
    except Exception as exc:
        print("Stage 264 reconciliation failed",type(exc).__name__,file=sys.stderr)
        sys.exit(1)
