"""Generate a deterministic, Stage-only archive. No recursive collection or private configuration."""
import hashlib
import io
import json
from pathlib import Path
import tarfile
import sys

here = Path(__file__).resolve().parent
root = here.parents[1]
base = json.loads((here / "baseline.json").read_text())
extra = json.loads((here / "license-baseline.json").read_text())
def digest(b):
    return hashlib.sha256(b).hexdigest()
def add(name, data):
    entry = tarfile.TarInfo(name)
    entry.size = len(data)
    entry.mode = 0o600
    archive.addfile(entry, io.BytesIO(data))
with tarfile.open(fileobj=sys.stdout.buffer, mode="w|") as archive:
    entries = {}
    for key, before in (base | extra).items():
        f = (root / key).resolve()
        assert f.is_relative_to(root) and key.startswith(("app/ClubUnio/","deploy/erpnext-onboarding/setup-worker.php","resources/views/clubunio/","lang/"))
        data = f.read_text(encoding="utf8").replace("clubora.", "clubunio.").encode()
        entries[key] = [before, digest(data)]
        add(key,data)
    routes = (root/"routes/api.php").read_text(encoding="utf8")
    start = routes.index("Route::post('clubunio/stage/erp-sites/{tenant}/access-sync'")
    end = routes.index("Route::post('clubunio/stage/erp-sites/{tenant}/authorize'")
    add("sync.route",routes[start:end].encode())
    for key in ["stage.sql","license.sql","baseline.json","verify.php","apply.py","license-check.php"]:
        data = (here/key).read_text(encoding="utf8").encode()
        add(key, data)
    add("manifest.json",json.dumps(entries,sort_keys=True).encode())
