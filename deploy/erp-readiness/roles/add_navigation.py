"""Add the shared Stage-only navigation hook after the existing site-specific policy.
Use from both fresh installations and already-running Stage 253/264 role deployments.
"""
from pathlib import Path
import hashlib
import os
import sys

bindings = {
    "253": ("/opt/clubunio-erp-stage-253/package/frappe-app/clubunio_accounting",
            "b097f55cb3bc0fb3e19ebd6b248642d05cd0e5c1536a6c96eb17309afddfb5ab"),
    "264": ("/opt/clubunio-erp-stage-264/public-app/clubunio_accounting",
            "4deb21621fb373109d4d90c1c4376f91ddd40a50ecf317c7b26613a4f809181b"),
}
path, expected = bindings[sys.argv[1]]
app = Path(path)
source = Path(__file__).with_name("navigation.py").read_text(encoding="utf8")
if app.resolve(strict=True) != app:
    raise RuntimeError("Unexpected package path")
hook = app / "hooks.py"
original = hook.read_text()
append = '''
# Stage module roles: filter the native setup group after workspace resolution.
boot_session = [boot_session, "clubunio_accounting.cu_navigation.boot"]
override_whitelisted_methods = {
    **globals().get("override_whitelisted_methods", {}),
    "frappe.desk.desktop.get_desktop_page": "clubunio_accounting.cu_navigation.desktop",
}
doc_events["Company"]["before_insert"] = doc_events["Company"]["validate"]
'''
target = app / "cu_navigation.py"
if not original.endswith(append):
    if hashlib.sha256(original.encode()).hexdigest() != expected:
        raise RuntimeError("Unexpected hooks.py revision")
    updated = original + append
else:
    updated = original
compile(updated,"hooks.py","exec")
compile(source,"cu_navigation.py","exec")
if target.exists() and target.read_text() != source:
    raise RuntimeError("Unexpected navigation code")
if not target.exists():
    with target.open("x") as out:
        out.write(source)
    os.chmod(target,0o644)
if updated != original:
    if hook.read_text() != original:
        raise RuntimeError("Concurrent hooks change")
    with hook.open("w") as out:
        out.write(updated)
print(sys.argv[1], "hooks",hashlib.sha256(updated.encode()).hexdigest())
