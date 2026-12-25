"""Patch the existing Stage SSO and reconciliation code, preserving other work."""
from pathlib import Path
import shutil

base = Path("/opt/clubunio-erp-stage-253/package/frappe-app")
app = base / "clubunio_accounting"
sso = app / "sso.py"
sync = base / "cu253/access253.py"
hooks = app / "hooks.py"
changes = {}
def edit(p, a, b):
    text = changes.get(p, p.read_text())
    if not text.count(a):
        raise ValueError(a)
    changes[p] = text.replace(a,b)

imports = "from clubunio_accounting import policy253 as policy\n"
edit(sso, "import requests\n", "import requests\n"+imports)
edit(sso,'    role = ROLES[authority["role"]]','    policy.verify_company()\n    roles = policy.expected(authority)')
edit(sso,'[{"role": role}]','[{"role": r} for r in sorted(roles)]')
edit(sso,'(set(ROLES.values()) | {"ClubUnio Stage Finance Admin"})','policy.MANAGED')
edit(sso,'!= {role}:','!= roles:')
edit(sso,'"role": authority["role"], "version":','"role": authority["role"], "roles": policy.selected(authority), "version":')
edit(sso,'response = no_referrer_redirect(desk_destination(transaction["destination"]))','''target = desk_destination(transaction["destination"])
        if target == "/desk/setup/home":
            target = policy.landing(authority)
        response = no_referrer_redirect(target)''')
edit(sso,'        if authority != {"role":session["role"], "account_id":session["account_id"], "version":session.get("version",1)}:\n            revoke_person(user, disable=False)\n            deny()', '''        policy.verify_company()
        from frappe.permissions import get_roles
        keys = policy.selected(authority)
        if (authority != {"role":session["role"], "roles":session.get("roles",[session["role"]]),
                           "account_id":session["account_id"], "version":session.get("version",1)}
                or set(get_roles(user, with_standard=False)) != policy.expected(authority)):
            revoke_person(user, disable=False)
            deny()
        frappe.local.cu253_roles = keys
        if "erp_admin" not in keys and (path == "/desk/setup" or path.startswith("/desk/setup/")):
            deny()''')
edit(sso,'    return data\n\n\ndef exchange_claims','    data["roles"] = policy.selected(data)\n    return data\n\n\ndef exchange_claims')
edit(sync,"from clubunio_accounting import sso", imports+"from clubunio_accounting import sso")
edit(sync,"expected=sso.ROLES.get(profile)","expected=policy.expected(row) if profile!='none' else set()")
edit(sync,"(set(sso.ROLES.values())|{'ClubUnio Stage Finance Admin'})","policy.MANAGED")
edit(sync,"actual!={expected}","actual!=expected")
edit(sync,"[{'role':expected}]","[{'role':r} for r in sorted(expected)]")
edit(sync,"    rows=exchange([])","    policy.verify_company()\n    rows=exchange([])")
assert not any(x in hooks.read_text() for x in ("boot_session =", "has_permission =", "doc_events ="))
changes[hooks] = hooks.read_text()+'''
boot_session = "clubunio_accounting.policy253.boot"
doc_events = {"Company": {key: "clubunio_accounting.policy253.company_guard"
                          for key in ("validate", "on_trash", "before_rename")}}
has_permission = {key: "clubunio_accounting.policy253.setup_permission"
                  for key in ("Company", "Letter Head", "Email Template", "Print Format")}
'''
for p,text in changes.items():
    compile(text,str(p),"exec")
backup = base.parent.parent / "before-module-roles"
backup.mkdir(mode=0o700)
for p,text in changes.items():
    shutil.copy2(p,backup / p.name)
    p.write_text(text)
shutil.copyfile(Path(__file__).with_name("policy253.py"),app/"policy253.py")
