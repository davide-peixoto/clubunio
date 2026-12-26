"""Controlled change of the single, shared Pi operator bench. Never used on club sites."""
import hashlib
import http.client
import json
import os
from pathlib import Path
import sys
import time

from probe import BASE, HOME, IMAGE, ORIGINAL, SITE, check, docker, guard, image_id

STACK = Path("/home/admin/erp-dev-clubunio")
PROJECT = "clubunio-erp-dev"
SERVICES = ("backend", "queue-short", "queue-long", "scheduler")
OVERLAY = "".join(f"  {s}:\n    image: {IMAGE}\n" for s in (*SERVICES, "configurator")).encode()
VOLUME = PROJECT + "_sites"
COMPOSE = ["compose", "--project-name", PROJECT, "--env-file", str(STACK / "stack.env")]
for config in ("upstream/compose.yaml", "upstream/overrides/compose.mariadb.yaml",
               "upstream/overrides/compose.redis.yaml", "local.yaml"):
    COMPOSE.extend(["-f", str(STACK / config)])


def inspect(service):
    return json.loads(docker("inspect", PROJECT + "-" + service + "-1"))[0]


def atomic(path, content):
    current = path.stat()
    tmp = path.with_name("." + path.name + ".cu-owner-issue")
    with tmp.open("xb") as stream:
        stream.write(content)
        os.fchown(stream.fileno(), current.st_uid, current.st_gid)
        os.fchmod(stream.fileno(), current.st_mode & 0o777)
        stream.flush()
        os.fsync(stream.fileno())
    tmp.replace(path)


def health():
    for _ in range(40):
        conn = http.client.HTTPConnection("127.0.0.1", 18080, timeout=3)
        try:
            conn.request("GET", "/api/method/ping", headers={"Host": SITE})
            response = conn.getresponse()
            if response.status == 200 and json.loads(response.read())["message"] == "pong":
                return
        except (OSError, ValueError, http.client.HTTPException):
            pass
        finally:
            conn.close()
        time.sleep(1)
    raise RuntimeError("Pi owner ping failed")


def verify_stack(image):
    hashes = dict(line.split() for line in docker(*COMPOSE, "config", "--hash=*").decode().splitlines())
    for service in SERVICES:
        container = inspect(service)
        check(container["State"]["Running"] and container["Image"] == image
              and container["Config"]["Labels"]["com.docker.compose.config-hash"] == hashes[service])
    health()


def protected_containers():
    return [inspect(s)["Id"] for s in ("db", "redis-cache", "redis-queue", "frontend", "websocket")]


def address(service):
    return inspect(service)["NetworkSettings"]["Networks"][PROJECT + "_default"]["IPAddress"]


def switch(image, addresses):
    # Preserve the existing address binding without changing any database grants.
    for service in SERVICES:
        running = inspect(service)
        if running["State"]["Running"] and running["Image"] == image and address(service) == addresses[service]:
            continue
        docker(*COMPOSE, "stop", "-t", "15", service)
        docker(*COMPOSE, "up", "-d", "--no-deps", "--no-build", "--pull", "never", service, timeout=120)
        check(address(service) == addresses[service])
        if service == "backend":
            health()


def operation(mode):
    return json.loads(docker("exec", PROJECT + "-backend-1", "env/bin/python", "-c",
        (HOME / "site.py").read_text(), mode, timeout=180).decode().split("CU_CHECK=")[-1])


def main():
    guard()
    check(sys.argv[1:] in (["check"], ["apply"], ["verify"], ["rollback"]))
    mode = sys.argv[1]
    proof = json.loads((HOME / "app-proof.json").read_text())
    backup = HOME / "backup"
    meta = json.loads((backup / "latest.json").read_text())
    check(proof["image"] == image_id(IMAGE) and proof["base"] == image_id(ORIGINAL)
          and proof["site"] == meta["site"] == SITE and proof["native_rest_namespaces"] == 2
          and proof["isolated_restore"] and proof["negative_checks"] and proof["rollback_verified"]
          and proof["backup_sha256"] == hashlib.sha256((backup / meta["file"]).read_bytes()).hexdigest())
    mount = next(m for m in inspect("backend")["Mounts"] if m["Destination"] == BASE + "/sites")
    check(mount.get("Name") == VOLUME)
    sites = Path(mount["Source"])
    check([p.parent.name for p in sites.glob("*/site_config.json")] == [SITE])
    files = {"local.yaml": STACK / "local.yaml", "apps.txt": sites / "apps.txt",
             "apps.json": sites / "apps.json", "site_config.json": sites / SITE / "site_config.json"}
    old = HOME / "before"
    if mode in ("check", "apply"):
        verify_stack(proof["base"])
        before = operation("baseline")
        contents = {k: p.read_bytes() for k, p in files.items()}
        check(contents["local.yaml"].strip() == b'services:\n  frontend:\n    ports:\n      - "127.0.0.1:18080:8080"')
        check(address("backend") == "172.19.0.8")
        check(set(contents["apps.txt"].decode().splitlines()) == {"frappe", "erpnext", "erpnextswiss"}
              and "cu_owner_issue" not in json.loads(contents["apps.json"]))
        if mode == "check":
            print("Stack, health, backup, image and baseline OK")
            return
        old.mkdir(mode=0o700)
        for k, data in contents.items():
            (old / k).write_bytes(data)
        (old / "counts.json").write_text(json.dumps(before))
        (old / "services.json").write_text(json.dumps(protected_containers()))
        (old / "addresses.json").write_text(json.dumps({s: address(s) for s in SERVICES}))
    contents = {k: (old / k).read_bytes() for k in files}
    baseline = json.loads((old / "counts.json").read_text())
    unchanged = json.loads((old / "services.json").read_text())
    addresses = json.loads((old / "addresses.json").read_text())
    target = contents["local.yaml"].rstrip() + b"\n" + OVERLAY

    def rollback():
        check(files["local.yaml"].read_bytes() in (contents["local.yaml"], target))
        if b"cu_owner_issue" in files["apps.txt"].read_bytes():
            operation("remove")
        for name, path in files.items():
            if path.read_bytes() != contents[name]:
                atomic(path, contents[name])
        switch(proof["base"], addresses)
        verify_stack(proof["base"])
        check(protected_containers() == unchanged and operation("baseline") == baseline)
        print("Rollback verified", flush=True)

    if mode == "rollback":
        rollback()
        return
    if mode == "apply":
        check(all(p.read_bytes() == contents[k] for k, p in files.items()))
        try:
            atomic(files["local.yaml"], target)
            start = time.monotonic()
            switch(proof["image"], addresses)
            verify_stack(proof["image"])
            elapsed = round(time.monotonic() - start, 2)
            atomic(files["apps.txt"], contents["apps.txt"].rstrip() + b"\ncu_owner_issue\n")
            info = json.loads(contents["apps.json"])
            info["cu_owner_issue"] = {"idx": 4, "required": [], "version": "1.0.0",
                                      "resolution": {"branch": None, "commit_hash": None}}
            atomic(files["apps.json"], json.dumps(info, indent=4).encode())
            check(operation("install") == baseline)
            check(operation("verify") == baseline and protected_containers() == unchanged)
            verify_stack(proof["image"])
            print("Sequential service switches and pings in", elapsed, "seconds", flush=True)
        except BaseException:
            rollback()
            raise
    verify_stack(proof["image"])
    check(protected_containers() == unchanged and operation("verify") == baseline)
    print("cu_owner_issue 1.0.0 verified, data and API rights preserved")


if __name__ == "__main__":
    main()
