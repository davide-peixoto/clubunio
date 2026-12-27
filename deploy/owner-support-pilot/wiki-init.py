"""Pi only. Provision isolated wiki sites with no published ports or mail."""
import argparse
import json
import os
from pathlib import Path
import secrets
import socket
import subprocess

os.umask(0o077)
ROOT = Path("/root/clubunio-releases/owner-kb-20261226")
CONTAINER = "clubunio-kb-pilot-wiki-1"
NETWORK = "clubunio-kb-pilot_default"

INIT = """
import json, os, sys, frappe
from pathlib import Path
from frappe.installer import _new_site
p = json.load(sys.stdin)
os.chdir('/home/frappe/frappe-bench/sites')
config = Path('common_site_config.json')
settings = dict(db_host='db', redis_cache='redis://cache:6379', redis_queue='redis://cache:6379',
    mute_emails=True, pause_scheduler=True, disable_telemetry=True)
if json.loads(config.read_text()) not in ({}, settings):
    raise RuntimeError('Foreign bench')
config.write_text(json.dumps(settings))
Path('apps.txt').write_text('frappe\\nwiki\\n')
site = p['site']
if not Path(site).exists():
    frappe.init(site, new_site=True)
    _new_site(db_name=p['database'], site=site, db_root_username='root',
              db_root_password=p['root'], admin_password=p['admin'],
              db_type='mariadb', db_host='db', mariadb_user_host_login_scope='%',
              install_apps=['wiki'])
    frappe.destroy()
frappe.init(site=site, sites_path='.')
frappe.connect()
if (frappe.conf.db_name != p['database'] or set(frappe.get_installed_apps()) != {'frappe','wiki'}
    or not frappe.conf.mute_emails or not frappe.conf.pause_scheduler):
    raise RuntimeError('Unexpected site state')
frappe.destroy()
print('KB_SITE_OK')
"""


def inspect(kind, name):
    return json.loads(subprocess.check_output(["docker", kind, "inspect", name]))[0]


def execute(code, data, env):
    proc = subprocess.run(["docker", "exec", "-i", CONTAINER, "env/bin/python", "-c", code],
                          input=json.dumps(data).encode(), capture_output=True, timeout=1200)
    (ROOT / f"wiki-{env}.log").write_bytes(proc.stdout + proc.stderr)
    if proc.returncode or b"KB_SITE_OK" not in proc.stdout:
        raise RuntimeError(f"Check private wiki-{env}.log")


def main():
    cli = argparse.ArgumentParser()
    cli.add_argument("mode", choices=["init", "seed", "verify", "verify-readers"])
    cli.add_argument("--only", choices=["dev", "stage"])
    args = cli.parse_args()
    if os.geteuid() or socket.gethostname() != "svs-pi-server" or Path.cwd() != ROOT:
        raise RuntimeError("Unexpected pilot host or directory")
    container = inspect("container", CONTAINER)
    if (not inspect("network", NETWORK)["Internal"]
            or list(container["NetworkSettings"]["Networks"]) != [NETWORK]
            or container["HostConfig"]["PortBindings"]
            or container["Config"]["Image"] != "clubunio-kb-pilot:4ddc7dc"
            or not any(m.get("Name") == "clubunio-kb-pilot_sites" and
                       m["Destination"] == "/home/frappe/frappe-bench/sites" for m in container["Mounts"])):
        raise RuntimeError("Unreviewed target")
    for env in ([args.only] if args.only else ["dev", "stage"]):
        data = {"site": f"kb-{env}.clubunio.invalid", "database": "cu_kb_" + env}
        if args.mode == "init":
            key = ROOT / f"admin-{env}.key"
            if not key.exists():
                key.write_text(secrets.token_hex(32))
            execute(INIT, dict(data, root=(ROOT / "db.key").read_text().strip(), admin=key.read_text()), env)
        else:
            data.update(mode=args.mode, articles=json.loads((ROOT / "articles.json").read_text()))
            execute((ROOT / "wiki-content.py").read_text(), data, env)
        print(env, args.mode, "OK", flush=True)


if __name__ == "__main__":
    main()
