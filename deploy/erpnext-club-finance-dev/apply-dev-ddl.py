"""Back up and apply the isolated ERPNext pilot schema on the ClubUnio DEV VPS."""

import hashlib
import json
import os
from pathlib import Path
import socket
import subprocess
import time


HOME = Path("/root/clubunio-releases/erpnext-pilot-dev-20261213")
KEY = Path("/root/clubunio-backups/master.key")
PG = ["/usr/sbin/runuser", "-u", "postgres", "--"]
PSQL = PG + ["/usr/bin/psql", "-X", "-qAt", "-v", "ON_ERROR_STOP=1", "-d", "clubunio_dev"]


def run(command, body=None):
    result = subprocess.run(command, input=body, capture_output=True, timeout=600)
    if result.returncode:
        (HOME / "private-operations-error.log").write_bytes(result.stdout + result.stderr)
        raise RuntimeError("DEV pilot database command failed. See the private operation log.")
    return result.stdout


def main():
    if os.geteuid() != 0 or socket.getfqdn() != "vps.clubunio.com":
        raise RuntimeError("Run as the existing administrator on the exact DEV VPS")
    os.umask(0o077)
    if HOME.is_symlink() or HOME.stat().st_mode & 0o077 or KEY.is_symlink() or KEY.stat().st_mode & 0o077:
        raise RuntimeError("Expected private release and backup key paths")
    if run(PSQL + ["-c", "SELECT current_database() || ':' || current_user"]).strip() != b"clubunio_dev:postgres":
        raise RuntimeError("Unexpected database owner")
    preview = (HOME / "rollback.sql").read_bytes()
    apply = (HOME / "apply.sql").read_bytes()
    if not (preview.startswith(b"BEGIN;\n") and preview.endswith(b"ROLLBACK;\n")
            and apply == preview.removesuffix(b"ROLLBACK;\n") + b"COMMIT;\n"):
        raise RuntimeError("Apply and rollback must have identical guarded migration statements")
    backup = HOME / f"database-{time.time_ns()}.dump.enc"
    crypt = ["/usr/bin/openssl", "enc", "-aes-256-cbc", "-pbkdf2", "-iter", "200000", "-pass", f"file:{KEY}"]
    dump = run(PG + ["/usr/bin/pg_dump", "-Fc", "--lock-wait-timeout=10s", "clubunio_dev"])
    run(crypt + ["-salt", "-out", str(backup)], dump)
    recovered = run(crypt + ["-d", "-in", str(backup)])
    if recovered != dump:
        raise RuntimeError("Encrypted DEV backup differs from original dump")
    run(["/usr/bin/pg_restore", "-f", "/dev/null"], recovered)
    run(PSQL, preview)
    run(PSQL, apply)
    names = run(PSQL + ["-c", "SELECT migration FROM clubunio.migrations WHERE migration LIKE '2026_12_13_%erpnext%' ORDER BY migration"])
    expected = b"2026_12_13_010000_erpnext_confirmed_balances\n2026_12_13_100000_create_erpnext_sites\n2026_12_13_100001_create_erpnext_member_links\n2026_12_13_110000_create_erpnext_site_requests\n"
    if names != expected:
        raise RuntimeError("DEV migration ledger does not match the four reviewed entries")
    summary = {"database": "clubunio_dev", "migrations": 4, "encrypted_backup": backup.name,
               "backup_readback_verified": True, "rollback_preview_verified": True,
               "sql_sha256": hashlib.sha256(apply).hexdigest()}
    (HOME / "ddl-applied.json").write_text(json.dumps(summary))
    print(json.dumps(summary))


if __name__ == "__main__":
    main()
