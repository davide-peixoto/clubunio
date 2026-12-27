"""Pinned Stage-only package. Check the release.tar digest separately before extraction."""
import grp
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys

if not __debug__:
    raise RuntimeError("Validation required")
here = Path(__file__).resolve().parent
app = Path("/home/runcloud/webapps/ClubUnioStage")
assert app.resolve(strict=True) == app and here.parent == Path("/root") and here.name.startswith("cu-erp-qa-")
worker = "deploy/erpnext-onboarding/setup-worker.php"
def target(key):
    path = Path("/var/lib/cu-stage-253/setup-worker.php") if key == worker else app/key
    assert path.resolve()==path and (key==worker or path.is_relative_to(app))
    return path

def digest(f):
    return hashlib.sha256(f.read_bytes()).hexdigest() if f.exists() else None

def run(*args):
    subprocess.run(args, cwd=app, check=True)

def replace(source, dest):
    tmp = dest.with_name("."+dest.name+".cu-qa")
    assert not tmp.exists() and not tmp.is_symlink()
    if dest.exists():
        attrs = dest.stat()
        shutil.copy2(dest,tmp)
        tmp.write_bytes(source.read_bytes())
        os.chown(tmp, attrs.st_uid, attrs.st_gid)
    else:
        shutil.copyfile(source,tmp)
        os.chown(tmp,0,grp.getgrnam("clubunio-stage").gr_gid)
        os.chmod(tmp,0o640)
    os.replace(tmp,dest)

manifest = json.loads((here/"manifest.json").read_text())
initial = json.loads((here/"baseline.json").read_text())
before = here/"before"
op=sys.argv[1]
assert op in ("check","apply","rollback")
route = "routes/api.php"
marker = "Route::post('clubunio/stage/erp-sites/{tenant}/authorize'"
if op != "rollback":
    source = target(route).read_text()
    assert source.count(marker)==1
    if "clubunio.stage.erp-sites.access-sync" not in source:
        source=source.replace(marker,(here/"sync.route").read_text()+marker)
    assert (here/"sync.route").read_text() in source
    (here/route).parent.mkdir(exist_ok=True)
    (here/route).write_text(source)
    manifest[route]=[digest(target(route)),digest(here/route)]
else:
    manifest=json.loads((before/"restore.json").read_text())

for name,(old,new) in manifest.items():
    assert (here/name).resolve(strict=True).is_relative_to(here)
    current=digest(target(name))
    assert digest(here/name)==new and current in [old,new,initial.get(name,old)], name
    if op!="rollback":
        manifest[name][0]=current
    else:
        assert current==new and digest(before/name)==old
    run("php","-l",str(here/name))
if op=="check":
    sys.exit(0)
if op=="apply":
    before.mkdir(mode=0o700)
    for name in manifest:
        if target(name).exists():
            (before/name).parent.mkdir(parents=True,exist_ok=True)
            shutil.copy2(target(name),before/name)
    (before/"restore.json").write_text(json.dumps(manifest))
    for ddl in ["stage.sql","license.sql"]:
        with (here/ddl).open() as sql:
            subprocess.run(["sudo","-u","postgres","psql","-X","-v","ON_ERROR_STOP=1","clubunio_stage"],stdin=sql,check=True)
for name,(old,new) in sorted(manifest.items(),key=lambda item:item[1][0] is not None,reverse=op=="rollback"):
    if old!=new:
        assert digest(before/name)==old and digest(target(name))==(old if op=="apply" else new)
        if op=="rollback" and old is None:
            target(name).unlink()
        else:
            replace((here if op=="apply" else before)/name,target(name))
run("sudo","-u","clubunio-stage","php","artisan","route:cache")
run("sudo","-u","clubunio-stage","php","artisan","view:clear")
