"""Separate systemd schedule. Does not unpause the Frappe scheduler."""
import hashlib
import json
import os
from pathlib import Path
import socket
import subprocess
import sys

HOME = Path("/root/clubunio-releases/owner-jobs89-20261226")
SITE = "erp-dev.clubunio.com"
CONTAINER = "clubunio-erp-dev-backend-1"
IMAGE = "sha256:768bac87428c5c54b290afde087fee889b1da432c34f3440febe72fe32a9f045"
SCHEDULE = {"counts":"*-*-* 05:41:00 Europe/Zurich", "preferences":"*-*-* *:17:00 Europe/Zurich"}
UNITS = Path("/etc/systemd/system")
BASE = "clubunio-owner-safe-"


def check(ok):
    if not ok:
        raise RuntimeError("Check owner pilot and approved source")


def guard():
    check(os.geteuid() == 0 and socket.gethostname() == "svs-pi-server" and Path.cwd() == HOME)
    proof = json.loads((HOME/"proof.json").read_text())
    code = (HOME/"execute.py").read_bytes()
    check(proof["image"] == IMAGE and proof["site"] == SITE and proof["execute"] == hashlib.sha256(code).hexdigest())
    container = json.loads(subprocess.check_output(["docker","inspect",CONTAINER]))[0]
    check(container["Image"] == IMAGE and container["State"]["Running"]
          and container["Config"]["Labels"]["com.docker.compose.project"] == "clubunio-erp-dev"
          and container["NetworkSettings"]["Networks"]["clubunio-erp-dev_default"]["IPAddress"] == "172.19.0.8"
          and any(m.get("Name") == "clubunio-erp-dev_sites" and m["Destination"] == "/home/frappe/frappe-bench/sites"
                  for m in container["Mounts"]))
    return code


def units():
    result = {}
    for task, calendar in SCHEDULE.items():
        result[BASE + task + ".service"] = f"""[Unit]
Description=ClubUnio operator pilot {task}
After=docker.service

[Service]
Type=oneshot
WorkingDirectory={HOME}
ExecStart=/usr/bin/python3 -B {HOME}/timer.py run {task}
TimeoutStartSec=90
ProtectSystem=strict
PrivateTmp=yes
NoNewPrivileges=yes
UMask=0077
"""
        result[BASE + task + ".timer"] = f"""[Unit]
Description=ClubUnio operator pilot {task}

[Timer]
OnCalendar={calendar}
Persistent=false

[Install]
WantedBy=timers.target
"""
    return result


def system(*args):
    subprocess.run(["systemctl", *args], check=True, timeout=110)


def main():
    check(os.geteuid() == 0 and socket.gethostname() == "svs-pi-server" and Path.cwd() == HOME)
    if len(sys.argv) == 3 and sys.argv[1] == "run":
        task = sys.argv[2]
        check(task in SCHEDULE)
        job = subprocess.run(["docker", "exec", "-i", CONTAINER, "env/bin/python", "-", task],
                             input=guard(), timeout=70, capture_output=True)
        check(job.returncode == 0 and json.loads(job.stdout) == {"job":task, "ok":True})
        print(task, "OK")
        return
    action, = sys.argv[1:]
    check(action in ("install","verify","remove"))
    spec = units()
    timers = [name for name in spec if name.endswith(".timer")]
    if action != "remove":
        guard()
    if action == "install":
        for name in spec:
            check(all(not (p/name).exists() for p in map(Path, (UNITS, "/usr/lib/systemd/system", "/run/systemd/system"))))
        created = []
        try:
            for name, content in spec.items():
                with (UNITS/name).open("x") as stream:
                    created.append(name)
                    stream.write(content)
            subprocess.run(["systemd-analyze","verify",*[str(UNITS/n) for n in spec]], check=True)
            system("daemon-reload")
            for task in SCHEDULE:
                system("start", BASE + task + ".service")
            system("enable","--now",*timers)
        except BaseException:
            subprocess.run(["systemctl","disable","--now",*timers])
            for name in created:
                if (UNITS/name).read_text() == spec[name]:
                    (UNITS/name).unlink()
            system("daemon-reload")
            raise
    check(all((UNITS/n).read_text() == content for n, content in spec.items()))
    if action == "remove":
        system("disable","--now",*timers)
        for name in spec:
            (UNITS/name).unlink()
        system("daemon-reload")
        return
    for name in timers:
        system("is-enabled",name)
        system("is-active",name)
        system("show",name,"-p","NextElapseUSecRealtime")
        service = name.removesuffix(".timer") + ".service"
        system("show",service,"-p","Result","-p","ExecMainStatus","-p","ExecMainExitTimestamp")


if __name__ == "__main__":
    main()
