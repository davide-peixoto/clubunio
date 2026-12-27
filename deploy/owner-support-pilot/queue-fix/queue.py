"""Run only on the shared ClubUnio ERP test Pi. No DDL or global permissions for workers."""
import hashlib
import json
import os
from pathlib import Path
import re
import socket
import subprocess
import sys
import time

ROOT = Path("/root/clubunio-releases/owner-queue-20261226")
SITE = "erp-dev.clubunio.com"
PROJECT = "clubunio-erp-dev"
ADDRESSES = {"backend": "172.19.0.8", "queue-short": "172.19.0.5", "queue-long": "172.19.0.7", "scheduler": "172.19.0.6"}
GRANTS = {"queue-short": "SELECT, INSERT, UPDATE, DELETE", "queue-long": "SELECT, INSERT, UPDATE, DELETE", "scheduler": "SELECT"}


def check(ok, reason):
    if not ok:
        raise RuntimeError(reason)


def docker(*args, data=None):
    run = subprocess.run(["docker", *args], input=data, capture_output=True, timeout=100)
    if run.returncode:
        (ROOT/"error.private").write_bytes(run.stderr + run.stdout)
        raise RuntimeError("Container check failed, inspect the private error file")
    return run.stdout.decode().strip()


def name(service):
    return PROJECT + "-" + service + "-1"


def sql(statement):
    return docker("exec", "-i", name("db"), "sh", "-c",
                  'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mariadb -uroot -N -B --raw',
                  data=(statement + ";\n").encode())


def sha(content):
    return hashlib.sha256(content).hexdigest()


def replace(config, old, new):
    check(config.read_bytes() == old, "Configuration changed")
    attrs = config.stat()
    temp = config.with_suffix(".cu-queue-new")
    with temp.open("xb") as out:
        os.fchown(out.fileno(), attrs.st_uid, attrs.st_gid)
        os.fchmod(out.fileno(), attrs.st_mode & 0o777)
        out.write(new)
        out.flush()
        os.fsync(out.fileno())
    os.replace(temp, config)


def guard():
    check(socket.gethostname() == "svs-pi-server" and os.geteuid() == 0 and Path.cwd() == ROOT, "Unexpected host")
    os.umask(0o077)
    expected = PROJECT + "_default"
    for service in [*ADDRESSES, "db", "redis-queue"]:
        info = json.loads(docker("inspect", name(service)))[0]
        networks = info["NetworkSettings"]["Networks"]
        check(info["State"]["Running"] and info["Config"]["Labels"]["com.docker.compose.project"] == PROJECT
              and list(networks) == [expected], "Wrong running stack")
        if service in ADDRESSES:
            check(networks[expected]["IPAddress"] == ADDRESSES[service]
                  and info["Config"]["Image"] == PROJECT + ":issue-1.0.0", "Service changed")
            mount = next(m for m in info["Mounts"] if m.get("Name") == PROJECT + "_sites")
            sites = Path(mount["Source"])
    path = sites/SITE/"site_config.json"
    check(list(sites.glob("*/site_config.json")) == [path] and not path.is_symlink(), "Unexpected sites")
    config = json.loads(path.read_bytes())
    db = config["db_name"]
    check(config["db_type"] == "mariadb" and re.fullmatch("_[a-f0-9]{16}", db)
          and config.get("db_user", db) == db and config.get("db_host", "db") == "db"
          and json.loads((sites/"common_site_config.json").read_text())["db_host"] == "db", "Wrong DB")
    check(sql(f"SELECT COUNT(*) FROM `{db}`.`tabEmail Account` WHERE enable_outgoing=1") == "0", "Mail enabled")
    check(sql("SELECT @@general_log,@@log_bin") == "0\t0", "Unexpected statement logging")
    return path, db


def identity(db, service):
    return f"'{db}'@'{ADDRESSES[service]}'"


def original(db):
    return sql("SHOW GRANTS FOR " + identity(db, "backend"))


def pending():
    for pattern in ("rq:queue:*", "rq:wip:*", "rq:scheduled:*", "rq:deferred:*"):
        check(not docker("exec", name("redis-queue"), "redis-cli", "--scan", "--pattern", pattern), "Pending work")


def probe(service, expect_denied=False):
    script = """
import os, frappe
os.chdir("sites")
frappe.init(site="erp-dev.clubunio.com", sites_path=".")
try:
    frappe.connect()
    print("DB_OK", int(bool(frappe.conf.pause_scheduler)), int(frappe.db.sql("SELECT 1")[0][0]))
except Exception as e:
    if e.args[0] != 1045: raise
    print("DENIED")
finally:
    frappe.destroy()
"""
    result = docker("exec", name(service), "env/bin/python", "-c", script)
    check(result == ("DENIED" if expect_denied else "DB_OK 1 1"), service + " DB check")
    print(service, result, flush=True)


def job(queue):
    script = """
import os, time, frappe
os.chdir("sites")
frappe.init(site="erp-dev.clubunio.com", sites_path=".")
frappe.connect()
job = frappe.enqueue("frappe.client.get_list", queue=QUEUE, doctype="Issue Priority",
                     filters={"name":"CU-P1"}, fields=["name"], is_async=True)
for _ in range(60):
    if job.is_finished or job.is_failed:
        break
    time.sleep(0.5)
if not job.is_finished or job.return_value() != [{"name":"CU-P1"}]:
    raise RuntimeError("Expected successful RQ result")
print("JOB_OK")
frappe.destroy()
"""
    result = docker("exec", name("backend"), "env/bin/python", "-c", script.replace("QUEUE", repr(queue)))
    check(result.endswith("JOB_OK"), "RQ job failure")
    print(queue, "read-only job OK", flush=True)


def main(mode):
    check(mode in ("check", "apply", "verify", "rollback"), "Unknown mode")
    config, db = guard()
    previous = ROOT/"site.before"
    metadata = ROOT/"record.json"
    schema = db.replace("_", "\\_")
    backend = original(db)
    hosts = sql(f"SELECT Host FROM mysql.user WHERE User='{db}' ORDER BY Host").splitlines()
    if mode in ("check", "apply"):
        check(not previous.exists() and not metadata.exists() and hosts == [ADDRESSES["backend"]], "Accounts changed")
        pending()
        before = config.read_bytes()
        check("pause_scheduler" not in json.loads(before), "Scheduler config changed")
        for service in GRANTS:
            probe(service, True)
        auth = sql(f"SELECT authentication_string FROM mysql.user WHERE User='{db}' AND Host='{hosts[0]}' AND plugin='mysql_native_password'")
        check(re.fullmatch(r"\*[0-9A-F]{40}", auth), "Unexpected account")
        if mode == "check":
            return
        after = json.dumps(dict(json.loads(before), pause_scheduler=True), indent=2).encode() + b"\n"
        previous.write_bytes(before)
        (ROOT/"backend.before").write_text(backend)
        record = {"before": sha(before), "after": sha(after), "users": {}}
        metadata.write_text(json.dumps(record))
        replace(config, before, after)
        pending()
        for service, permissions in GRANTS.items():
            user = identity(db, service)
            sql(f"CREATE USER {user} IDENTIFIED BY PASSWORD '{auth}'")
            sql(f"GRANT {permissions} ON `{schema}`.* TO {user}")
            record["users"][service] = sha(sql("SHOW GRANTS FOR " + user).encode())
            metadata.write_text(json.dumps(record))
    record = json.loads(metadata.read_text())
    check(sha(config.read_bytes()) == record["after"] and sha(previous.read_bytes()) == record["before"]
          and (ROOT/"backend.before").read_text() == original(db), "Unexpected drift")
    for service, digest in record["users"].items():
        check(sha(sql("SHOW GRANTS FOR " + identity(db, service)).encode()) == digest, "Grant changed")
    if mode == "rollback":
        pending()
        check(set(record["users"]) == set(GRANTS), "Partial change, inspect grants manually")
        for service in reversed(GRANTS):
            sql("DROP USER " + identity(db, service))
        replace(config, config.read_bytes(), previous.read_bytes())
        return
    check(set(record["users"]) == set(GRANTS), "Incomplete accounts")
    for service in ADDRESSES:
        probe(service)
    for queue in ("short", "long"):
        job(queue)
    print("ERP test workers verified, automatic scheduler paused")


if __name__ == "__main__":
    main(sys.argv[1])
