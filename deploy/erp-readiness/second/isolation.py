"""Two real Stage containers. Local ORM/REST probes; no credentials or document data leave the container."""
import http.client
import json
import subprocess
from urllib.parse import parse_qs, urlsplit

SITES = {
    253: ("sv-sissach-erp-pilot.stage.clubunio.com", "sv-sissach-erp-pilot-stage.clubunio.com", "SV Sissach – ERPNext Pilot"),
    264: ("club-6cb48bac5be54fec9156b7161920c40f.erp-stage.internal", "erp-264-stage.clubunio.com", "FC Auenblick Stage"),
}

PROBE = r"""
import os, secrets, sys, frappe
from werkzeug.test import EnvironBuilder
from werkzeug.wrappers import Request

tenant, site, host, company, other_host, other_company = sys.argv[1:]
os.chdir("sites")
frappe.init(site=site)
frappe.connect()
from clubunio_accounting import sso
from frappe.api import v1
import frappe.client
from importlib import import_module
policy=import_module('clubunio_accounting.'+('stage_policy' if tenant=='264' else 'policy253'))
assert frappe.conf.clubunio_stage_tenant == int(tenant)
assert frappe.get_all("Company",pluck="name") == [company]
assert sso.STAGE_SITE==site and sso.PUBLIC_HOST==host
assert "clubunio_accounting.sso.authorize_erp_request" in frappe.get_hooks("auth_hooks")
assert not frappe.db.exists("User",{"name":["like","clubunio-oidc-%@"+other_host]})
policy.verify_company()
def blocked(func, errors):
    try:
        func()
    except errors:
        return
    raise AssertionError("Unexpected authorization")
def request(h):
    frappe.local.request=Request(EnvironBuilder(base_url="https://"+h, path="/api/resource/Company").get_environ())
    frappe.local.form_dict=frappe._dict()
try:
    subject="isolation-test-"+secrets.token_hex(16)
    if tenant=="264":
        import requests
        assert sso.AUTHORIZATION_URL == "https://stage.clubunio.com/api/clubunio/stage/erp-sites/264/authorize"
        uid=frappe.conf.clubunio_finance_site_uuid
        auth=sso.site_credentials(host,uid)["authorization_bearer"]
        with requests.Session() as session:
            session.trust_env=False
            for endpoint,expected in [(sso.AUTHORIZATION_URL,403),
                    ("https://stage.clubunio.com/api/clubunio/stage/erpnext-pilot/authorize",401)]:
                res=session.post(endpoint,headers={"Authorization":"Bearer "+auth,"Accept":"application/json"},
                        json=dict(site=uid,issuer=sso.ISSUER,subject=subject,versioned=True),timeout=(3,8),allow_redirects=False)
                if res.status_code!=expected:
                    raise RuntimeError(f"Stage denial expected {expected} got {res.status_code}")

    local=sso.local_user(host,subject)
    foreign=sso.local_user(other_host,subject)
    assert local != foreign
    assert not frappe.db.exists("User",local)
    frappe.get_doc(dict(doctype="User",email=local,first_name="Isolation",send_welcome_email=0,
        enabled=1,user_type="System User",roles=[dict(role=r) for r in policy.expected({"roles":["erp_admin"]})])).insert(ignore_permissions=True)
    frappe.set_user(local)
    setattr(frappe.local,"cu"+tenant+"_roles",["erp_admin"])
    assert "System Manager" not in frappe.get_roles(local)
    request(other_host)
    blocked(sso.site_context,sso.AccessDenied)
    request(host)
    assert sso.site_context()[0]==host
    frappe.set_user(foreign)
    blocked(sso.authorize_erp_request,frappe.PermissionError)
    frappe.set_user(local)
    setattr(frappe.local,"cu"+tenant+"_roles",["erp_admin"])
    assert v1.read_doc("Company",company).name==company
    blocked(lambda:v1.read_doc("Company",other_company),(frappe.DoesNotExistError,frappe.PermissionError))
    blocked(lambda:frappe.get_doc("Company",other_company),frappe.DoesNotExistError)
    blocked(lambda:v1.read_doc("User",foreign),(frappe.DoesNotExistError,frappe.PermissionError))
    doc=frappe.get_doc("Company",company)
    blocked(lambda:policy.company_guard(doc,"on_trash"),frappe.PermissionError)
    blocked(lambda:policy.company_guard(doc,"before_rename"),frappe.PermissionError)
    blocked(lambda:policy.company_guard(frappe.new_doc("Company"),"validate"),frappe.PermissionError)
    for dt in ("Sales Invoice","Purchase Invoice","Journal Entry" if tenant=="253" else "Payment Entry"):
        assert not frappe.db.exists(dt,{"company":other_company})
        invoice=frappe.db.get_value(dt,{"company":company},"name")
        assert invoice and v1.read_doc(dt,invoice).company == company
        for c,expect in ((company,True),(other_company,False)):
            frappe.local.form_dict=frappe._dict(filters={"company":c},limit_page_length=1)
            assert bool(v1.document_list(dt))==expect,(dt,expect)
finally:
    frappe.set_user("Administrator")
    frappe.db.rollback()
    assert not frappe.db.exists("User",local)
    frappe.clear_cache(user=local)
    frappe.destroy()
print("OK")
"""

def docker(*args):
    return subprocess.check_output(["sudo","-n","docker",*args],text=True).strip()


def inventory(n):
    values = {}
    for service in ("db-1","redis-1","web-1"):
        name=f"clubunio-erp-stage-{n}-{service}"
        fmt='{{json .NetworkSettings.Networks}}'
        networks=set(json.loads(docker("inspect",name,"--format",fmt)))
        mounts={m["Source"] for m in json.loads(docker("inspect",name,"--format","{{json .Mounts}}"))}
        assert docker("inspect",name,"--format","{{.State.Running}}")=="true"
        assert not docker("port",name)
        values[service]=(networks,mounts)
    return values


def gateway264():
    ip=docker("inspect","clubunio-erp-stage-264-gateway","--format",'{{(index .NetworkSettings.Networks "clubunio-erp-stage-264_stage-private-edge").IPAddress}}')
    host=SITES[264][1]
    for path, expected in (("/",302),("/api/method/clubunio_accounting.sso.start",303),("/desk/setup/home",403)):
        conn=http.client.HTTPConnection(ip,8080,timeout=10)
        conn.request("GET",path,headers={"Host":host, "X-Forwarded-Proto":"https"})
        response=conn.getresponse()
        assert response.status==expected
        if expected==303:
            loc=urlsplit(response.getheader("Location"))
            query=parse_qs(loc.query)
            assert loc.scheme=="https" and loc.hostname=="auth.clubunio.com"
            assert query["client_id"]==["clubunio-erp-stage-264"]
            assert query["redirect_uri"]==["https://"+host+"/api/method/clubunio_accounting.sso.callback"]
            assert query["code_challenge_method"]==["S256"]
        conn.close()
    return "dedicated OIDC redirect, anonymous desk denied"


def main():
    if not __debug__:
        raise RuntimeError("Assertions required")
    a,b=inventory(253),inventory(264)
    for i in (0,1):
        assert not (set.union(*(t[i] for t in a.values())) & set.union(*(t[i] for t in b.values())))
    print("PASS: separate web, Redis and DB networks and mounts")
    print("PASS:",gateway264())
    for n, (site,host,company) in SITES.items():
        _,foreign,other=SITES[264 if n==253 else 253]
        result=subprocess.run(["sudo","-n","docker","exec","-i",f"clubunio-erp-stage-{n}-web-1",
            "env/bin/python","-B","-",str(n),site,host,company,foreign,other],
            input=PROBE,text=True,capture_output=True)
        if result.returncode or result.stdout.strip()!="OK":
            import re
            raise RuntimeError((n,"probe failed",re.findall(r'File "<stdin>", line (\d+)',result.stderr),
                                result.stderr.splitlines()[-1].split(":")[0][:50] if result.stderr else ""))
        print(f"PASS {n}: company boundary, host, foreign identity, ORM and API v1, rollback")
    print("PASS: actual 264 client unassigned subject HTTP 403, wrong Stage endpoint HTTP 401")

if __name__=="__main__":
    main()
