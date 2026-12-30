"""Build a separate internal Stage project from the reviewed Swiss operator bundle."""
import json, os, secrets, subprocess, sys, shutil, uuid
from pathlib import Path

IMAGE = "sha256:719b8776927168223d83d3e3e42e7253411abe7ea410c1f682354f94c6553b31"
BASE = Path("/opt/clubunio-erp-stage-253/package")
HERE = Path(__file__).resolve().parent


def prepare(job):
    import fcntl
    os.umask(0o077)
    tenant = job["tenant"]
    if type(tenant) != int or tenant <= 0 or tenant == 253 or job["managed"] or job["stage"] != "site":
        raise ValueError("invalid Stage target")
    if job["template"] != "ch-club-v1" or job["data"]["vat"] != "no" or job["name"] != job["data"]["company_name"]:
        raise ValueError("unsupported template or stale name")
    key = str(uuid.UUID(job["request"]))
    project = f"clubunio-erp-stage-{tenant}"
    root = Path("/opt") / project
    if root.resolve() != root or not root.is_dir() or root.stat().st_uid != os.getuid():
        raise ValueError("pre-create a private Stage project directory")
    lock = (root / ".lock").open("a")
    fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    private = root / "secrets"
    private.mkdir(mode=0o700,exist_ok=True)
    binding = private / "job.json"
    if binding.exists():
        if json.loads(binding.read_text()) != job:
            raise ValueError("project already bound")
    else:
        with binding.open("x") as stream:
            json.dump(job,stream)
    db = private / "database-password"
    if not db.exists():
        with db.open("x") as stream:
            stream.write(secrets.token_hex(32))
    subprocess.run(["sha256sum","--check","--quiet",str(HERE/"bundle.sha256")],cwd=BASE,check=True)
    package = root / "operator"
    package.mkdir(exist_ok=True)
    for line in (HERE/"bundle.sha256").read_text().splitlines():
        name = line.split()[1]
        content = (BASE/name).read_text().replace("clubunio-erp-stage-253",project)
        if name == "contract.py":
            content = content.replace("clubs.erp-dev.clubunio.com","erp-stage.internal")
        if name == "provision.py":
            content = content.replace('"environment": "dev"', '"environment": "stage"')
        if tenant == 264 and name in ("compose.yaml", "permissions.py"):
            import hashlib
            sha, old, new = {
                "compose.yaml": ('70400c07ad7bd3f9676d4d31c497d605461393c7c0509c6bc42a546257a32284', '      PYTHONPATH: /opt/clubunio/frappe-app\n', '      PYTHONPATH: /opt/clubunio/frappe-app\n      FRAPPE_REDIS_CACHE: redis://redis:6379/14\n      FRAPPE_REDIS_QUEUE: redis://redis:6379/15\n'),
                "permissions.py": ('045a792f864396475968a5462b80167f88a4b90f361e0c4352e991957d5c28a7', '        OFFICE_ROLE: {\n            **lookups, **drafts,\n            **{doctype: {"read", "select", "create", "write", "print"} for doctype in INVOICE_DOCTYPES},\n            "Bank Account": {"read", "select"},\n        },', '        OFFICE_ROLE: {\n            **lookups,\n            **{doctype: {"read", "select"} for doctype in (*MASTER_DOCTYPES, *INVOICE_DOCTYPES)},\n            "Bank Account": {"read", "select"},\n        },'),
            }[name]
            if hashlib.sha256(content.encode()).hexdigest() != sha or content.count(old) != 1:
                raise ValueError("Stage 264 operator template changed")
            content = content.replace(old, new)
        (package/name).write_text(content)
    app = package/"frappe-app/clubunio_accounting"
    app.mkdir(parents=True,exist_ok=True)
    for name in ("__init__.py","modules.txt"):
        shutil.copyfile(BASE/"frappe-app"/app.name/name,app/name)
    (app/"clubunio_accounting").mkdir(exist_ok=True)
    (app/"clubunio_accounting/__init__.py").touch()
    (app/"hooks.py").write_text('app_name="clubunio_accounting"\napp_title="ClubUnio Accounting"\napp_publisher="ClubUnio"\napp_license="GPL-3.0"\n')
    with (app/"hooks.py").open("a") as hooks:
        hooks.write('app_description="Isolated Stage accounting"\napp_email="stage@example.invalid"\n')
    shutil.copyfile(HERE/"install.py",package/"install.py")
    env = dict(os.environ,CLUBUNIO_ERP_DEV_IMAGE=IMAGE,CLUBUNIO_ERP_DEV_SECRETS=str(private))
    compose = ["docker","compose","-p",project,"-f",str(package/"compose.yaml")]
    for args in (["up","-d","--pull","never","db","redis"],["run","--rm","-T","operator"],
                 ["run","--rm","-T","operator","/opt/clubunio/install.py"]):
        subprocess.run(compose+args,env=env,check=True,stdin=subprocess.DEVNULL,timeout=7200)
    print(json.dumps({"tenant":tenant,"site":key,"template":job["template"]}))


if __name__ == "__main__":
    if os.uname().nodename.split(".")[0] != "svs-pi-server":
        raise SystemExit("Stage host required")
    prepare(json.load(sys.stdin))
