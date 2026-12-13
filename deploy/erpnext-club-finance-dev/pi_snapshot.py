#!/usr/bin/env python3
"""Create a host-private Pi ERP DEV snapshot without writing to the source system."""

import gzip
import hashlib
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import stat
import subprocess
import tempfile


BACKEND = "clubunio-erp-dev-backend-1"
SOURCE_SITE = "erp-dev.clubunio.com"
SOURCE_IMAGE = "sha256:21f0bb2bae99bcd44e43a23ae35e8867b9ec047aecbf9425c2cb53d5372f13bc"
SOURCE_SITES = "/home/frappe/frappe-bench/sites"
SOURCE_SITE_PATH = f"{SOURCE_SITES}/{SOURCE_SITE}"


def control(*args, **kwargs):
    return subprocess.run(["docker", *args], check=True, stdout=subprocess.PIPE, **kwargs).stdout


def option_string(value):
    if not isinstance(value, str) or not value or any(ord(c) < 32 for c in value):
        raise ValueError("Unsupported database client setting")
    return '"' + value.replace("\\", "\\\\").replace('"', '\\"') + '"'


def snapshot(root, config):
    name = config.get("db_name")
    if not isinstance(name, str) or not re.fullmatch(r"_?[0-9a-zA-Z_]{4,80}", name):
        raise ValueError("Unexpected source database name")
    if config.get("db_type", "mariadb") != "mariadb":
        raise ValueError("Unexpected source database type")
    options = "[client]\n" + "".join(
        f"{key}={option_string(value)}\n" for key, value in {
            "host": str(config["db_host"]),
            "port": str(config.get("db_port", 3306)),
            "user": config.get("db_user", name),
            "password": config["db_password"],
        }.items()
    )
    command = [
        "docker", "exec", "-i", BACKEND, "mariadb-dump", "--defaults-extra-file=/dev/stdin",
        "--single-transaction", "--quick", "--skip-lock-tables", "--skip-add-locks",
        "--no-tablespaces", "--skip-dump-date", "--hex-blob", name,
    ]
    # No application hooks, source-side backup file writes, or credentials in argv.
    with tempfile.TemporaryFile() as errors:
        with subprocess.Popen(command, stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=errors) as process:
            process.stdin.write(options.encode())
            process.stdin.close()
            with gzip.open(root / "database.sql.gz", "xb") as output:
                shutil.copyfileobj(process.stdout, output)
            if process.wait():
                raise ValueError("Read-only source database dump failed")
    with (root / "site-files.tar.gz").open("xb") as output:
        subprocess.run(
            ["docker", "exec", BACKEND, "tar", "-czf", "-", "-C", SOURCE_SITE_PATH, "public", "private/files"],
            stdout=output, stderr=subprocess.DEVNULL, check=True,
        )
    key = config.get("encryption_key")
    if key:
        (root / "site-crypto.json").write_text(json.dumps({"encryption_key": key}))
    else:
        (root / "site-crypto.json").write_text("{}")
    with gzip.open(root / "database.sql.gz", "rb") as sql:
        if len(sql.read(100)) < 100:
            raise ValueError("Database artifact is empty")


def main():
    os.umask(0o077)
    base = Path.home() / ".clubunio-finance-dev"
    base.mkdir(mode=0o700, exist_ok=True)
    if base.is_symlink() or base.stat().st_uid != os.getuid() or stat.S_IMODE(base.stat().st_mode) != 0o700:
        raise SystemExit("Expected a private DEV working directory")
    root = base / ("migration-" + secrets.token_hex(16))
    root.mkdir(mode=0o700)
    source = control("inspect", "--format", "{{.Image}}", BACKEND, stderr=subprocess.DEVNULL).decode().strip()
    if source != SOURCE_IMAGE:
        raise SystemExit("Source image changed; independently review the new source before snapshot")
    common = json.loads(control("exec", BACKEND, "cat", f"{SOURCE_SITES}/common_site_config.json", stderr=subprocess.DEVNULL))
    site = json.loads(control("exec", BACKEND, "cat", f"{SOURCE_SITE_PATH}/site_config.json", stderr=subprocess.DEVNULL))
    config = common | site
    snapshot(root, config)
    artifacts = {}
    for artifact in sorted(root.iterdir()):
        with artifact.open("rb") as handle:
            artifacts[artifact.name] = {"bytes": artifact.stat().st_size, "sha256": hashlib.file_digest(handle, "sha256").hexdigest()}
    (root / "snapshot.json").write_text(json.dumps({"image": source, "source_site": SOURCE_SITE, "artifacts": artifacts}))
    print(json.dumps({
        "private_directory": str(root), "image": source,
        "database_bytes": artifacts["database.sql.gz"]["bytes"], "file_archive_bytes": artifacts["site-files.tar.gz"]["bytes"],
    }))


if __name__ == "__main__":
    main()
