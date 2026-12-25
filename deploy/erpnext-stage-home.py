"""Stage 253 only. Apply with sudo python3 on the Pi, or pass --rollback.
Reload only the Stage 253 gunicorn master via its host
PID (docker-init is PID 1, so use kill -HUP on the verified master instead).
"""
import argparse
import ast
import os
import re
import tempfile
from pathlib import Path

SOURCE = Path("/opt/clubunio-erp-stage-253/package/frappe-app/clubunio_accounting/sso.py")
OLD = '''    if value in (None, "", "/desk"):
        return "/desk"
'''
NEW = '''    if value in (None, "", "/desk/setup/home"):
        return "/desk/setup/home"
    if value == "/desk":
        return value
'''


def check(source, default):
    tree = ast.parse(source)
    nodes = [n for n in tree.body if isinstance(n, ast.FunctionDef) and n.name == "desk_destination"]
    if len(nodes) != 1:
        raise RuntimeError("Unexpected SSO module")
    scope = {"re": re, "AccessDenied": PermissionError}
    exec(compile(ast.Module(body=nodes, type_ignores=[]), str(SOURCE), "exec"), scope)
    route = scope["desk_destination"]
    for value in (None, "", default, "/desk", "/desk/sales-invoice/SINV-001", "/desk/purchase-invoice/PINV-001"):
        target = route(value)
        if target != (value or default) or route(target) != target:
            raise RuntimeError("Start or callback destination mismatch")
    for value in ("//example.org", "/desk/setup/home/extra", "/desk/sales-invoice/a/b", "/desk/setup/home?x=1"):
        try:
            route(value)
        except PermissionError:
            continue
        raise RuntimeError("Unexpected destination accepted")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--rollback", action="store_true")
    rollback = parser.parse_args().rollback
    if SOURCE.resolve(strict=True) != SOURCE:
        raise RuntimeError("Unexpected Stage path")
    before, after = (NEW, OLD) if rollback else (OLD, NEW)
    original = SOURCE.read_text()
    if original.count(before) != 1:
        raise RuntimeError("Review changed Stage source before applying")
    updated = original.replace(before, after)
    check(original, "/desk/setup/home" if rollback else "/desk")
    check(updated, "/desk" if rollback else "/desk/setup/home")
    stat = SOURCE.stat()
    with tempfile.NamedTemporaryFile(dir=SOURCE.parent, mode="w", delete=False) as f:
        f.write(updated)
        os.fchown(f.fileno(), stat.st_uid, stat.st_gid)
        os.fchmod(f.fileno(), stat.st_mode & 0o777)
    os.replace(f.name, SOURCE)
    print("Stage 253 route checks passed and SSO module updated")


if __name__ == "__main__":
    main()
