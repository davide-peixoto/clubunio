"""Provision from the previously recorded nomination. Pass confirmed email on stdin only."""
import json
from pathlib import Path
import subprocess
import sys

PI = "admin@svs-pi-server"
VPS = "root@vps.clubunio.com"
SCRIPT = Path(__file__).with_name("binding.php")


def ssh(host, command, data=b""):
    return subprocess.run(["ssh", "-o", "BatchMode=yes", "-o", "StrictHostKeyChecking=yes", host, command],
                          input=data, capture_output=True, timeout=90)


env, action = sys.argv[1:]
if env not in ("dev", "stage") or action not in ("check", "apply", "verify", "rollback"):
    raise ValueError("Expected pilot target and action")
address = sys.stdin.readline().strip()
reserved = ssh(PI, "sudo -n bash -c 'cd /root/clubunio-releases/owner-rights-20261226 && python3 rights_reservation.py verify'",
               (address + "\n").encode())
if reserved.returncode or json.loads(reserved.stdout).get("pending_namespaces") != 2:
    raise RuntimeError("Nomination not confirmed")

command = ("cd /var/www/svs-laravel/current && sudo -n -u www-data /usr/bin/php" if env == "dev" else
           "cd /home/runcloud/webapps/ClubUnioStage && runuser -u clubunio-stage -- /RunCloud/Packages/php83rc/bin/php")
# No username in command line, local files, logs or CLI argument lists.
payload = SCRIPT.read_bytes().replace(b"__NOMINATION_HEX__", address.encode().hex().encode())
result = ssh(PI if env == "dev" else VPS, command + " -- " + env + " " + action, payload)
if result.returncode:
    import re
    error = re.search(rb"CU_CHECK_FAILED: ([\w.]+:\d+)", result.stderr)
    raise RuntimeError("Application probe failed " + (error[1].decode() if error else ""))
proof = json.loads(result.stdout)
print(json.dumps({k: v for k, v in proof.items() if k in ["env", "action", "open", "bound", "rollback_test"]}))
