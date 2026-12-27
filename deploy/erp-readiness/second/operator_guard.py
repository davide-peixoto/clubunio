"""Verify the isolated 264 operator. Repair only the known generated role template on explicit --apply."""
import argparse
import ast
import fcntl
import hashlib
import os
from pathlib import Path
import subprocess

ROOT = Path("/opt/clubunio-erp-stage-264")
WEB = "clubunio-erp-stage-264-web-1"
SITE = "club-6cb48bac5be54fec9156b7161920c40f.erp-stage.internal"
ORIGINAL = "fa6e9858262c0e197b2b3a31561d12abd3df9d7c345227c10e2d11023ee8b03f"
BEFORE = '''        OFFICE_ROLE: {
            **lookups, **drafts,
            **{doctype: {"read", "select", "create", "write", "print"} for doctype in INVOICE_DOCTYPES},
            "Bank Account": {"read", "select"},
        },'''
AFTER = '''        OFFICE_ROLE: {
            **lookups,
            **{doctype: {"read", "select"} for doctype in (*MASTER_DOCTYPES, *INVOICE_DOCTYPES)},
            "Bank Account": {"read", "select"},
        },'''
PROBE = """
import frappe
frappe.init(site=%r)
frappe.connect()
from clubunio_accounting import stage_policy
stage_policy.verify_company()
assert frappe.conf.clubunio_stage_tenant == 264
assert 'clubunio_accounting.sso.authorize_erp_request' in frappe.get_hooks("auth_hooks")
assert 'clubunio_accounting.stage_policy.boot' in frappe.get_hooks("boot_session")
assert 'clubunio_accounting.cu_navigation.boot' in frappe.get_hooks("boot_session")
assert 'clubunio_accounting.stage_policy.setup_permission' in frappe.get_hooks('has_permission')['Company']
assert stage_policy.PROFILES['office'][2] == ['CU264 Read Only']
for role in ('ClubUnio Finance Office','CU264 Read Only'):
    rows=frappe.get_all('Custom DocPerm',filters={'role':role},fields=['parent','write','create','delete','submit','cancel','amend'])
    assert rows and not any(r.get(k) for r in rows for k in ('write','create','delete','submit','cancel','amend'))
frappe.destroy()
""" % SITE


COMPOSE_SHA = "ac2ed49558a36b5d1a5ac45e7cc8a01eff95e180e38a1939ee90b67aac08f59e"
PREPARE_SHA = {
    "bd4d73ac59e5c588cea4b3e435037cab5c2224aca7e1062707d37b7e7777133d",
    "5fcc0cb1d0aade0799d72d466b56ac6c1e66726cdbe210663eb2859387abffbc",
}
OLD_ENV = "      PYTHONPATH: /opt/clubunio/frappe-app\n"
NEW_ENV = OLD_ENV + "      FRAPPE_REDIS_CACHE: redis://redis:6379/14\n      FRAPPE_REDIS_QUEUE: redis://redis:6379/15\n"
OLD_WRITE = "        (package/name).write_text(content)"
NEW_WRITE = f"""        if tenant == 264 and name in ("compose.yaml", "permissions.py"):
            import hashlib
            sha, old, new = {{
                "compose.yaml": ({COMPOSE_SHA!r}, {OLD_ENV!r}, {NEW_ENV!r}),
                "permissions.py": ({ORIGINAL!r}, {BEFORE!r}, {AFTER!r}),
            }}[name]
            if hashlib.sha256(content.encode()).hexdigest() != sha or content.count(old) != 1:
                raise ValueError("Stage 264 operator template changed")
            content = content.replace(old, new)
{OLD_WRITE}"""


def planned(path, allowed_hashes, old, new):
    if path.resolve(strict=True)!=path or path.stat().st_uid!=os.getuid():
        raise ValueError("Invalid generated file")
    data=path.read_text()
    original=data.replace(new,old)
    if hashlib.sha256(original.encode()).hexdigest() not in allowed_hashes or original.count(old)!=1:
        raise ValueError("Operator source changed. Review before continuing")
    updated=original.replace(old,new)
    if path.suffix==".py":
        ast.parse(updated)
    return data,updated


def main():
    args=argparse.ArgumentParser()
    args.add_argument("--apply", action="store_true")
    options=args.parse_args()
    if not __debug__ or Path.cwd()!=ROOT:
        raise ValueError("Run on the Stage 264 Pi root without optimization")
    os.umask(0o077)
    lock=(ROOT/".lock").open("a")
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    docker=["sudo","-n","docker"]
    active=subprocess.check_output(docker+["ps","--filter","label=com.docker.compose.project=clubunio-erp-stage-264",
        "--filter","label=com.docker.compose.service=operator","--quiet"],text=True)
    if active.strip():
        raise RuntimeError("Stage 264 operator in use")
    files={
        ROOT/"operator/permissions.py":({ORIGINAL},BEFORE,AFTER),
        ROOT/"operator/compose.yaml":({COMPOSE_SHA},OLD_ENV,NEW_ENV),
        ROOT/"prepare.py":(PREPARE_SHA,OLD_WRITE,NEW_WRITE),
    }
    updates={p:planned(p,*spec) for p,spec in files.items()}
    if not options.apply and any(src!=dst for src,dst in updates.values()):
        raise ValueError("Legacy operator still active")
    # Use the running public app to check effective roles before editing operator sources.
    subprocess.run(docker+["exec","-i",WEB,"env/bin/python","-B","-"],
                   input=('import os;os.chdir("sites")\n'+PROBE).encode(),check=True)
    backup=ROOT/"before-operator-guard-264"
    for path,(old,new) in updates.items():
        if old==new:
            continue
        backup.mkdir(exist_ok=True,mode=0o700)
        saved=backup/path.name
        if saved.exists() and saved.read_text()!=old:
            raise ValueError("Divergent prior backup")
        if not saved.exists():
            saved.write_text(old)
        tmp=path.with_suffix(".cu264-new")
        with tmp.open("x") as stream:
            stream.write(new)
        tmp.replace(path)
    print("PASS: operator cache and permission templates, hooks and read-only permissions")


if __name__=="__main__":
    main()
