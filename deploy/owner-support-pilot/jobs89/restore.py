"""Read encrypted snapshot only into an isolated, disposable bench; no shared mounts."""
import hashlib
import io
import json
import os
from pathlib import Path
import secrets
import socket
import subprocess
import tarfile
import time
from cryptography.hazmat.primitives.ciphers.aead import AESGCM

SITE = "erp-dev.clubunio.com"
HOME = Path("/root/clubunio-releases/owner-jobs89-20261226")
IMAGE = "clubunio-erp-dev:patch-20261230"
PIN = "sha256:634eca3efe63481e02b11e4b360dcd890858bd3b532a3cf8535160ad321193ff"


def check(ok):
    if not ok:
        raise RuntimeError("Unexpected Pi support configuration")


def guard():
    check(os.geteuid() == 0 and socket.gethostname() == "svs-pi-server" and Path.cwd() == HOME)
    os.umask(0o077)


def docker(*args, data=None, timeout=300):
    p = subprocess.run(["docker", *args], input=data, capture_output=True, timeout=timeout)
    if p.returncode:
        (HOME / "failure-private.log").write_bytes(p.stdout + p.stderr)
        raise RuntimeError("Docker command failed; check private log")
    return p.stdout


def image_id(image):
    return docker("image", "inspect", image, "--format", "{{.Id}}").decode().strip()


def main():
    guard()
    check(image_id(IMAGE) == PIN)
    backup = HOME / "backup"
    proof = json.loads((backup / "latest.json").read_text())
    enc = (backup / proof["file"]).read_bytes()
    check(proof["site"] == SITE and hashlib.sha256(enc).hexdigest() == proof["sha256"])
    plain = AESGCM((backup / "backup.key").read_bytes()).decrypt(enc[:12], enc[12:], b"clubunio-erpnext-pi-v1")
    with tarfile.open(fileobj=io.BytesIO(plain), mode="r:gz") as bundle:
        sql = bundle.extractfile("backup/database.sql.gz").read()
        config = json.load(bundle.extractfile("site/site_config.json"))
    name = "cu_owner_app_" + secrets.token_hex(6)
    pwd = secrets.token_hex(32)
    envfile = HOME / (name + ".env")
    envfile.write_text("MARIADB_DATABASE=" + name + "\nMARIADB_USER=" + name + "\nMARIADB_PASSWORD=" + pwd
                       + "\nMARIADB_ROOT_PASSWORD=" + secrets.token_hex(32) + "\n")
    config.update(db_name=name, db_user=name, db_password=pwd, db_host="qa-db", mute_emails=True, pause_scheduler=True)
    db, redis, bench = [name + suffix for suffix in ("-db", "-redis", "-app")]
    try:
        docker("network", "create", "--internal", name)
        docker("run", "--rm", "-d", "--name", db, "--network", name, "--network-alias", "qa-db",
               "--env-file", str(envfile), "--tmpfs", "/var/lib/mysql:rw,size=1073741824", "--memory=1536m",
               "mariadb:11.8", "--innodb-buffer-pool-size=128M", "--skip-log-bin", "--innodb-flush-log-at-trx-commit=2")
        docker("run", "--rm", "-d", "--name", redis, "--network", name, "--network-alias", "qa-redis",
               "--memory=128m", "redis:8.6.10-alpine", "redis-server", "--save", "", "--appendonly", "no")
        for _ in range(90):
            if subprocess.run(["docker", "exec", db, "healthcheck.sh", "--connect", "--innodb_initialized"],
                              capture_output=True).returncode == 0:
                break
            time.sleep(1)
        else:
            raise RuntimeError("No temporary DB")
        docker("exec", "-i", db, "sh", "-c",
               'gzip -dc | MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot "$MARIADB_DATABASE"', data=sql)
        image = image_id(IMAGE)
        output = docker("run", "--rm", "-i", "--name", bench, "--network", name,
                        "--memory=1400m", "--cpus=1.5", image, "env/bin/python", "-c",
                        (HOME / "native.py").read_text(),
                        data=json.dumps([config, (HOME / "execute.py").read_text()]).encode())
        check(b"CU_NATIVE_OK" in output)
        inventory = next(l[10:] for l in output.splitlines() if l.startswith(b"INVENTORY="))
        check(len(json.loads(inventory)) == 91)
        (HOME / "inventory.json").write_bytes(inventory)
        evidence = {"image": image, "backup_sha256": proof["sha256"], "site": SITE,
                    "execute": hashlib.sha256((HOME / "execute.py").read_bytes()).hexdigest()}
        (HOME / "proof.json").write_text(json.dumps(evidence))
        print("Isolated maintenance tests passed")
    finally:
        for c in (bench, redis, db):
            subprocess.run(["docker", "rm", "-f", "-v", c], capture_output=True)
        subprocess.run(["docker", "network", "rm", name], capture_output=True)
        envfile.unlink(missing_ok=True)


if __name__ == "__main__":
    main()
