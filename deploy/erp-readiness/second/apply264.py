"""Apply only to the onboarded 264 site, as owner admin on the Stage Pi."""
import hashlib
import os
from pathlib import Path
import shutil
import subprocess

ROOT = Path("/opt/clubunio-erp-stage-264")
APP = ROOT / "public-app/clubunio_accounting"
SITE = "club-6cb48bac5be54fec9156b7161920c40f.erp-stage.internal"
WEB = "clubunio-erp-stage-264-web-1"
OLD = {
    "sso.py": "b47e9ba6cc823a6addfa4dd3da3dcbd67ab8bd67636e2be24612b85a34dcaea6",
    "hooks.py": "86a48e29219ffaa6a85b6db682c33babde19062638f47553b1c9b9137b71d22d",
    "stage_policy.py": "e0a33104d623ce9a1c904fdb2ab043a6008ff687d98931a0c0386560130123f3",
}


def patch(files):
    files["hooks.py"] += '''
boot_session = "clubunio_accounting.stage_policy.boot"
doc_events = {"Company": {key: "clubunio_accounting.stage_policy.company_guard"
                          for key in ("validate", "on_trash", "before_rename")}}
has_permission = {key: "clubunio_accounting.stage_policy.setup_permission"
                  for key in ("Company", "Letter Head", "Email Template", "Print Format")}
'''
    files["stage_policy.py"] = files["stage_policy.py"].replace(
        "ClubUnio Stage Finance Admin", "ClubUnio Finance Admin")
    sso = files["sso.py"]
    sso = sso.replace("        if (user==", "        policy.verify_company()\n        if (user==")
    a = sso.index("        policy.verify_company()\n        keys = ")
    b = sso.index("    except AccessDenied:", a)
    sso = sso[:a] + '''        from frappe.permissions import get_roles
        keys = policy.selected(authority)
        if (authority != {"role":session["role"], "roles":session.get("roles",[session["role"]]),
                           "account_id":session["account_id"], "version":session.get("version",1)}
                or set(get_roles(user, with_standard=False)) != policy.expected(authority)):
            revoke_person(user, disable=False)
            deny()
        frappe.local.cu264_roles = keys
        if "erp_admin" not in keys and (path == "/desk/setup" or path.startswith("/desk/setup/")):
            deny()
''' + sso[b:]
    if SITE not in sso or "erp-264-stage.clubunio.com" not in sso:
        raise ValueError("Unexpected SSO target")
    files["sso.py"] = sso
    return files


def docker(*args):
    return subprocess.check_output(["sudo", "-n", "docker", *args],text=True)


def main():
    os.umask(0o077)
    if ROOT != Path.cwd() or APP.resolve(strict=True) != APP:
        raise ValueError("Wrong Stage root")
    if SITE not in docker("exec", WEB, "ls", "sites").split():
        raise ValueError("Wrong web container")
    files = {}
    for name, sha in OLD.items():
        source = APP / name
        if source.is_symlink() or source.stat().st_uid != os.getuid():
            raise ValueError("Unexpected file owner")
        if hashlib.sha256(source.read_bytes()).hexdigest() != sha:
            raise ValueError("Review updated files before applying changes")
        files[name] = source.read_text()
    patch(files)
    for name, text in files.items():
        compile(text,name,"exec")
    saved = ROOT / "before-readiness-264"
    saved.mkdir(mode=0o700)
    for name,text in files.items():
        shutil.copy2(APP / name,saved / name)
        staging = saved / (name+".new")
        staging.write_text(text)
        staging.replace(APP / name)
    docker("exec", WEB, "bench", "--site", SITE, "clear-cache")
    processes = [x.split() for x in docker("top", WEB, "-eo","pid,ppid,comm").splitlines()[1:]]
    parents = {pid for pid,_,cmd in processes if cmd=="docker-init"}
    master, = [pid for pid,ppid,cmd in processes if cmd=="gunicorn" and ppid in parents]
    subprocess.run(["sudo","-n","kill","-HUP",master],check=True)
    print("Stage 264 hooks installed; workers reloading")


if __name__ == "__main__":
    main()
