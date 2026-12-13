#!/usr/bin/env python3
"""Restore forward and rollback copies of the approved Pi DEV snapshot, on an internal network."""

import hashlib
import json
import os
from pathlib import Path
import re
import secrets
import stat
import subprocess
import sys
import time

from contract import POOL
from pi_snapshot import SOURCE_IMAGE, SOURCE_SITE


DB_IMAGE = "sha256:d36f18d65a0459510b8b0f643b226a6d299e3206486e2b64ff20754a6d291707"
REDIS_IMAGE = "sha256:91c71f9ea78fa3fe268ff832a985c48e592244f707993773f8b3e1b244ac1137"
TARGET_IMAGE = "sha256:b1d6ea530584648368aa4bfeda933225e40ee44403f50002c464e753db5da454"
BENCH = "/home/frappe/frappe-bench"
SCRIPTS = Path(__file__).resolve().parent


def private_file(path):
    if path.is_symlink() or not path.is_file() or path.stat().st_uid != os.getuid() or path.stat().st_mode & 0o077:
        raise ValueError("Expected a protected rehearsal file")
    return path


def validate_snapshot(root):
    if (root.is_symlink() or not root.is_dir() or root.stat().st_uid != os.getuid()
        or stat.S_IMODE(root.stat().st_mode) != 0o700
        or not re.fullmatch(r"migration-[0-9a-f]{32}", root.name)
        or root.parent.resolve() != (Path.home() / ".clubunio-finance-dev").resolve()):
        raise ValueError("Expected the isolated finance DEV snapshot directory")
    info = json.loads(private_file(root / "snapshot.json").read_text())
    expected = {"database.sql.gz", "site-files.tar.gz", "site-crypto.json"}
    if info["image"] != SOURCE_IMAGE or info["source_site"] != SOURCE_SITE or set(info["artifacts"]) != expected:
        raise ValueError("Unexpected snapshot provenance or file list")
    for name, proof in info["artifacts"].items():
        with private_file(root / name).open("rb") as handle:
            if handle.seek(0, 2) != proof["bytes"]:
                raise ValueError("Snapshot size changed")
            handle.seek(0)
            if hashlib.file_digest(handle, "sha256").hexdigest() != proof["sha256"]:
                raise ValueError("Snapshot digest changed")


def docker(args, **kw):
    return subprocess.run(["docker", *args], check=True, stdout=subprocess.PIPE, stderr=subprocess.PIPE, **kw).stdout


def write_json(path, value):
    with path.open("x", encoding="utf-8") as output:
        json.dump(value, output)


class Rehearsal:
    def __init__(self, root):
        self.root = root
        self.name = "clubunio-erp-rehearsal-" + root.name.rsplit("-", 1)[1][:16]
        self.run_dir = root / ("run-" + secrets.token_hex(4))
        self.run_dir.mkdir()
        self.sites = self.run_dir / "sites"
        self.sites.mkdir()
        self.root_secret = secrets.token_hex(32)
        (self.run_dir / "database-password").write_text(self.root_secret)
        (self.run_dir / "root.cnf").write_text(f'[client]\nuser=root\npassword="{self.root_secret}"\n')
        self.containers = []
        self.network_created = False

    def start(self):
        docker(["network", "create", "--internal", "--label", f"clubunio.rehearsal={self.name}", self.name])
        self.network_created = True
        for kind, args in (
            ("db", ["--memory", "1400m", "--tmpfs", "/var/lib/mysql:rw,size=2300m",
                "--env", "MARIADB_ROOT_PASSWORD_FILE=/run/private/database-password",
                "--mount", f"type=bind,source={self.run_dir},target=/run/private,readonly",
                DB_IMAGE, "--character-set-server=utf8mb4", "--collation-server=utf8mb4_unicode_ci"]),
            ("redis", ["--memory", "192m", REDIS_IMAGE, "redis-server", "--save", "", "--appendonly", "no"]),
        ):
            name = self.name + "-" + kind
            docker(["run", "-d", "--name", name, "--network", self.name, "--network-alias", kind,
                    "--label", f"clubunio.rehearsal={self.name}", *args])
            self.containers.append(name)
        for _ in range(45):
            try:
                docker(["exec", self.name + "-db", "healthcheck.sh", "--connect", "--innodb_initialized"])
                return
            except subprocess.CalledProcessError:
                time.sleep(2)
        raise ValueError("Isolated database did not reach readiness")

    def sql(self, script):
        return docker(["exec", "-i", self.name + "-db", "mariadb", "--defaults-extra-file=/run/private/root.cnf"], input=script.encode())

    def restore(self, label):
        site = ("migration-" if label == "forward" else "rollback-") + secrets.token_hex(16) + ".localhost"
        db = "probe_" + secrets.token_hex(10)
        password = secrets.token_hex(32)
        self.sql(f"CREATE DATABASE `{db}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; "
                 f"CREATE USER '{db}'@'%' IDENTIFIED BY '{password}'; GRANT ALL ON `{db}`.* TO '{db}'@'%';")
        docker(["exec", self.name + "-db", "bash", "-o", "pipefail", "-c",
                f'gunzip -c /run/private/source.sql.gz | mariadb --defaults-extra-file=/run/private/root.cnf {db}'])
        directory = self.sites / site
        directory.mkdir()
        for subdirectory in ("logs", "private/backups", "private/files", "public/files"):
            (directory / subdirectory).mkdir(parents=True, exist_ok=True)
        crypto = json.loads((self.root / "site-crypto.json").read_text())
        if set(crypto) - {"encryption_key"}:
            raise ValueError("Unexpected source configuration")
        write_json(directory / "site_config.json", crypto | {
            "clubunio_finance_pool": POOL, "db_type": "mariadb", "db_host": "db", "db_name": db,
            "db_user": db, "db_password": password, "mute_emails": True, "pause_scheduler": True,
            "host_name": f"https://{site}", "user_limit": 0,
        })
        return site

    def initialize(self):
        os.link(self.root / "database.sql.gz", self.run_dir / "source.sql.gz")
        write_json(self.sites / "common_site_config.json", {
            "clubunio_finance_pool": POOL, "db_host": "db", "db_port": 3306,
            "redis_cache": "redis://redis:6379/0", "redis_queue": "redis://redis:6379/1",
            "redis_socketio": "redis://redis:6379/2", "mute_emails": True, "pause_scheduler": True,
        })

    def phase(self, image, phase, *sites):
        apps = ["frappe", "erpnext"] + (
            ["erpnextswiss"] if image == SOURCE_IMAGE else ["swiss_accounting_software", "clubunio_accounting"]
        )
        (self.sites / "apps.txt").write_text("\n".join(apps) + "\n")
        with (self.run_dir / f"{phase}.log").open("xb") as output:
            completed = subprocess.run([
                "docker", "run", "--rm", "--network", self.name, "--user", f"{os.getuid()}:{os.getgid()}",
                "--memory", "1700m", "--env", "PYTHONDONTWRITEBYTECODE=1", "--env", "CLUBUNIO_ERP_POOL=" + POOL,
                "--env", "PYTHONPATH=/opt/clubunio/frappe-app",
                "--mount", f"type=bind,source={self.sites},target={BENCH}/sites",
                "--mount", f"type=bind,source={self.root},target=/rehearsal,readonly",
                "--mount", f"type=bind,source={self.run_dir},target=/work",
                "--mount", f"type=bind,source={SCRIPTS},target=/opt/clubunio,readonly",
                "--workdir", f"{BENCH}/sites", "--entrypoint", f"{BENCH}/env/bin/python",
                image, "/opt/clubunio/pi_rehearsal_phases.py", phase, *sites,
            ], stdout=output, stderr=subprocess.STDOUT)
        if completed.returncode:
            raise ValueError(f"Native {phase} phase failed; inspect the protected {phase}.log")

    def close(self):
        for name in reversed(self.containers):
            docker(["rm", "-f", name])
        if self.network_created:
            docker(["network", "rm", self.name])


def main():
    os.umask(0o077)
    root = Path(sys.argv[1])
    validate_snapshot(root)
    run = Rehearsal(root)
    try:
        run.initialize()
        run.start()
        forward = run.restore("forward")
        rollback = run.restore("rollback")
        run.phase(SOURCE_IMAGE, "before", forward, rollback)
        run.phase(TARGET_IMAGE, "after", forward)
        if docker(["inspect", "--format", "{{.Image}}", "clubunio-erp-dev-backend-1"]).decode().strip() != SOURCE_IMAGE:
            raise ValueError("Shared backend changed during rehearsal")
        print(json.dumps(json.loads(private_file(run.run_dir / "evidence.json").read_text())))
    finally:
        run.close()


if __name__ == "__main__":
    main()
