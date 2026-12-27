"""Stage-only role tests. Run in bench/sites with Python -, then 253 or 264.
No OIDC identity, browser login, mail, payment, business document or live token.
"""
import json
import secrets
import sys
from contextlib import ExitStack
from types import SimpleNamespace
from unittest.mock import patch

import frappe
from frappe.api import v1
from frappe.boot import get_app_data, get_module_sidebars
from frappe.desk.doctype.dock.dock import resolve_dock
from frappe.desk.query_report import get_report_doc
from clubunio_accounting import cu_navigation, sso
from frappe.model.delete_doc import check_permission_and_not_submitted
from frappe.model.docstatus import DocStatus

tenant = sys.argv[1] if len(sys.argv) > 1 else "253"
sites = {
    "253": ("sv-sissach-erp-pilot.stage.clubunio.com", "sv-sissach-erp-pilot-stage.clubunio.com"),
    "264": ("club-6cb48bac5be54fec9156b7161920c40f.erp-stage.internal", "erp-264-stage.clubunio.com"),
}
if tenant == "253":
    from clubunio_accounting import policy253 as policy
elif tenant == "264":
    from clubunio_accounting import stage_policy as policy
else:
    raise ValueError("Stage 253 or 264 only")
assert (policy.SITE, sso.PUBLIC_HOST) == sites[tenant]
other_host = sites["264" if tenant == "253" else "253"][1]
frappe.init(site=policy.SITE)
frappe.connect()
policy.verify_company()
assert frappe.conf.clubunio_stage_tenant == int(tenant)
assert __debug__, "Assertions must be enabled"

# Independent oracle. Do not derive expectations from the implementation under test.
financial = {"admin", "bookkeeper"}
rules = {
    "Sales Invoice": (financial | {"sales", "office"}, financial | {"sales"}),
    "Purchase Invoice": (financial | {"purchase", "office"}, financial | {"purchase"}),
    "Payment Entry": (financial | {"office"}, financial),
    "Journal Entry": (financial | {"office"}, financial),
    "Stock Entry": ({"stock"}, {"stock"}),
    "Work Order": ({"manufacturing"}, {"manufacturing"}),
    "Quality Inspection": ({"quality"}, {"quality"}),
    "Asset": ({"assets"}, {"assets"}),
    "Project": ({"projects"}, {"projects"}),
    "Sales Order": ({"sales"}, {"sales"}),
    "Purchase Order": ({"purchase"}, {"purchase"}),
}
reports = {
    "General Ledger": financial, "Sales Register": financial | {"sales"},
    "Purchase Register": financial | {"purchase"}, "Stock Balance": {"stock"},
    "Project Summary": {"projects"}, "Work Order Summary": {"manufacturing"},
    "Quality Inspection Summary": {"quality"}, "Fixed Asset Register": {"assets"},
}
modules = {
    "sales": "Selling", "purchase": "Buying", "stock": "Stock", "projects": "Projects",
    "manufacturing": "Manufacturing", "assets": "Assets", "quality": "Quality",
    "office": "Accounts", "bookkeeper": "Accounts", "admin": "Accounts", "erp_admin": "Setup"
}
checks = dict(document=0, api_list=0, api_doc=0, report=0, setup=0, session=0, dock=0, company=0, drift=0, invoice=0)
def require(condition, *args):
    if not condition:
        raise AssertionError((tenant, *args))


def gate(category, name, allowed, function):
    try:
        result = function()
    except frappe.PermissionError:
        require(not allowed, category, name, "unexpected denial")
        result = None
    else:
        require(allowed, category, name, "unexpected permission")
    checks[category] += 1
    return result


def exercise_session(user, subject, keys):
    # Use Frappe's real auth hook. Only the external exchange and session store
    # are fixtures. Never create or clear a genuine session during this probe.
    profile = "admin" if "admin" in keys else "bookkeeper" if "bookkeeper" in keys else "office"
    row = dict(role=profile, account_id=7000, roles=keys, version=99)
    request = SimpleNamespace(host=sso.PUBLIC_HOST, scheme="https", path="/desk", headers={})
    frappe.local.request = request
    frappe.local.session.sid = secrets.token_urlsafe(32)
    cache_key = sso.session_key(frappe.local.session.sid)
    saved = json.dumps(dict(row,subject=subject))
    original = frappe.cache.get
    with ExitStack() as stack:
        stack.enter_context(patch.object(frappe.cache,"get",side_effect=lambda k,*a,**kw: saved if k==cache_key else original(k,*a,**kw)))
        stack.enter_context(patch.object(sso,"site_credentials",return_value={}))
        bridge = stack.enter_context(patch.object(sso,"authorize_identity",return_value=row))
        revoke = stack.enter_context(patch.object(sso,"revoke_person"))
        gate("session","correct",True,sso.authorize_erp_request)
        request.host = other_host
        gate("session","wrong site",False,sso.authorize_erp_request)
        request.host = sso.PUBLIC_HOST
        request.path = "/desk/setup/home"
        gate("session","setup", "erp_admin" in keys, sso.authorize_erp_request)
        request.path = "/api/resource/Company"
        bridge.return_value = dict(row, version=100)
        gate("session","wrong version",False,sso.authorize_erp_request)
        revoke.assert_called_once_with(user, disable=False)
        revoke.reset_mock()
        bridge.return_value = dict(row, roles=["erp_admin"] if "erp_admin" not in keys else ["office"])
        gate("session","changed roles",False,sso.authorize_erp_request)
        revoke.assert_called_once_with(user, disable=False)
        revoke.reset_mock()
        bridge.side_effect = sso.AccessDenied
        gate("session","revoked",False,sso.authorize_erp_request)
        revoke.assert_called_once_with(user, disable=True)
    frappe.local.request = None


def test_user(key):
    keys = key.split(",")
    full = "erp_admin" in keys
    roles = policy.expected({"roles":keys})
    subject = "role-probe-"+secrets.token_hex(16)
    user = sso.local_user(sso.PUBLIC_HOST,subject)
    frappe.get_doc(dict(doctype="User",email=user,first_name="Test",enabled=1,
        send_welcome_email=0,user_type="System User",roles=[dict(role=r) for r in roles])).insert(ignore_permissions=True)
    frappe.set_user(user)
    setattr(frappe.local, "cu"+tenant+"_roles",keys)
    require(not ({"Administrator","System Manager"} & set(frappe.get_roles(user))), key)
    company=frappe.get_doc("Company",policy.COMPANY)
    require(bool(frappe.has_permission("Company","write",doc=company))==full,key,"Company write")
    # Exercise create through /api/resource's real handler. A failed permission
    # check is mandatory, and a sentinel prevents any insert if that regresses.
    frappe.local.form_dict = frappe._dict(data=json.dumps({"company_name":"Permission probe","abbr":"XPR"}))
    with patch.object(type(company),"db_insert",side_effect=AssertionError("Unexpected Company insert")):
        gate("company","create",False,lambda: v1.create_doc("Company"))
    # Use the actual API preconditions, without requesting a destructive
    # operation against a real company. No SQL write or deletion follows.
    gate("company","delete",False,lambda:check_permission_and_not_submitted(company))
    gate("company","rename",False,lambda:company.run_method("before_rename",company.name,"Probe",False))
    # Reuse the source node's type for merge validation on this single-company site.
    gate("company","merge",False,lambda:company.run_method("before_rename",company.name,company.name,True))
    gate("company","trash",False,lambda:policy.company_guard(company,"on_trash"))
    for dt in ("Company","User","Role"):
        require(not frappe.has_permission(dt,"create"),key,dt,"create")
        require(not frappe.has_permission(dt,"delete"),key,dt,"delete")
        checks["setup"]+=2
    if key == "office":
        for dt in ("Customer","Address","Supplier","Contact","GL Entry","Bank Account"):
            for right in ("create","write","delete","share"):
                require(not frappe.has_permission(dt,right),key,dt,right)
                checks["document"]+=1
    for dt,(reading,editing) in rules.items():
        read = full or bool(reading.intersection(keys))
        edit = full or bool(editing.intersection(keys))
        for right, granted in [("read",read),("create",edit),("write",edit),("share",False)]:
            require(bool(frappe.has_permission(dt,right)) == granted,key,dt,right,granted)
            checks["document"]+=1
        frappe.local.form_dict = frappe._dict(limit_page_length=1)
        gate("api_list",dt,read,lambda:v1.document_list(dt))
        # Direct checks for existing records only. Never print a name or value.
        if samples[dt]:
            frappe.local.form_dict = frappe._dict()
            gate("api_doc",dt,read,lambda:v1.read_doc(dt,samples[dt]))
        if dt in ("Sales Invoice","Purchase Invoice"):
            # Stage web has an outbound SSO channel. Exercise real in-memory
            # permission gates only, never save or dispatch submission hooks.
            invoice=frappe.get_doc(dict(doctype=dt,company=policy.COMPANY,
                name="CU-PROBE-UNSAVED",docstatus=0,items=[dict(qty=1,rate=1)]))
            require(not invoice.flags.ignore_permissions and invoice.meta.is_submittable,key,dt)
            for right in ("create","write","submit"):
                gate("invoice",(dt,right),edit,lambda:invoice.check_permission(right))
            invoice.docstatus=DocStatus.SUBMITTED
            gate("invoice",(dt,"draft-to-submit"),edit,lambda:invoice.check_docstatus_transition(DocStatus.DRAFT))
    for name, permitted in reports.items():
        gate("report",name,full or bool(permitted.intersection(keys)),lambda:get_report_doc(name))
    info=frappe._dict(module_sidebars=get_module_sidebars(),app_data=get_app_data(),dock=resolve_dock(),entity_module={})
    policy.boot(info)
    info.workspaces = {"pages":[dict(name="Accounting",public=1,content=frappe.db.get_value("Workspace","Accounting","content"))]}
    cu_navigation.boot(info)
    visible = set(info.module_sidebars)
    intended = set(modules.values()) if full else {modules[k] for k in keys}
    require((visible - {"Swiss Finance"}) == intended,key,sorted(visible),intended)
    if "Swiss Finance" in visible:
        require(full or bool(financial.intersection(keys)),key,"Swiss Finance")
    for code, shell, invoice in [("sales","Selling","Sales Invoice"),("purchase","Buying","Purchase Invoice")]:
        if code in keys:
            require(invoice in [x.get("link_to") for x in info.module_sidebars[shell]["items"]],key,invoice)
    for app in info.app_data:
        require(all(item["link_to"] in visible for item in app["dock"]),key,"unexpected app icon")
    if not full:
        for sidebar in info.module_sidebars.values():
            require(all(r["label"] not in ("Setup",frappe._("Setup")) for r in sidebar["items"] if r["type"]=="Section Break"),key,"Setup section")
    blocks=json.loads(info.workspaces["pages"][0]["content"])
    require(any(block.get("data",{}).get("card_name")=="Setup" for block in blocks)==full,key,"Setup card")
    if key in ("admin","erp_admin"):
        page=cu_navigation.desktop(json.dumps(dict(name="Accounting",title="Accounting",public=1)))
        require(any(card["label"] in ("Setup",frappe._("Setup")) for card in page["cards"]["items"])==full,key,"Setup card endpoint")
    checks["dock"]+=1
    exercise_session(user,subject,keys)
    frappe.set_user("Administrator")
    print("PASS",key,",".join(sorted(visible)),flush=True)


try:
    before = frappe.db.count("User")
    samples = {dt:frappe.db.get_value(dt,{},"name") for dt in rules}
    with patch.object(frappe, "get_all", return_value=[policy.COMPANY,"Other"]):
        gate("setup","extra firm",False,policy.verify_company)
    with patch.object(frappe, "get_all", return_value=["Other"]):
        gate("setup","foreign firm",False,policy.verify_company)
    with patch.object(frappe,"get_all",return_value=[frappe._dict(write=1)]):
        gate("drift","reader write drift",False,lambda:policy.expected({"roles":["office"]}))
    with patch.object(frappe,"get_all",return_value=[]):
        gate("drift","reader missing grants",False,lambda:policy.expected({"roles":["office"]}))
    for key in [*modules,"sales,purchase","stock,manufacturing","quality,assets","projects,sales,office"]:
        print("Testing",tenant,key,flush=True)
        test_user(key)
finally:
    frappe.db.rollback()
    require(frappe.db.count("User")==before,"User rollback")
    frappe.destroy()
print("Stage",tenant,"rollback verified",json.dumps(checks,sort_keys=True))
