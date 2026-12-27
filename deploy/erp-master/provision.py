"""Private command that prepares a site inside the isolated ClubUnio isolated pool."""

import contextlib
import fcntl
import json
import os
import secrets
import sys
import traceback
from pathlib import Path

from contract import POOL, TEMPLATE, authenticated_request, request_hash, technical_site
from permissions import create_connector, ensure_roles, new_credentials
from template import apply_template


SECRET_ROOT = Path("/run/clubunio-finance-secrets")
SITES = Path("/home/frappe/frappe-bench/sites")
APPS = ("frappe", "erpnext", "swiss_accounting_software", "clubunio_accounting")
POLICY = Path("/home/frappe/frappe-bench/apps/swiss_accounting_software/CLUBUNIO-POLICY.json")
ONFUSE_COMMIT = "48b8a0864179c6a47b76390cc098633209f56a9f"


def atomic_json(path, body):
    temp = path.with_name(f".{path.name}.{secrets.token_hex(8)}")
    try:
        with temp.open("x", encoding="utf-8") as handle:
            json.dump(body, handle, ensure_ascii=False)
            handle.flush()
            os.fsync(handle.fileno())
        os.replace(temp, path)
    finally:
        temp.unlink(missing_ok=True)


def ensure_pool():
    config = json.loads((SITES / "common_site_config.json").read_text())
    policy = json.loads(POLICY.read_text())
    if (
        os.environ.get("CLUBUNIO_ERP_POOL") != POOL
        or config.get("clubunio_finance_pool") != POOL
        or config.get("db_host") != "db"
        or config.get("install_apps")
        or set((SITES / "apps.txt").read_text().splitlines()) != set(APPS)
        or policy.get("upstream_commit") != ONFUSE_COMMIT
        or policy.get("payment_automation") is not False
        or policy.get("document_event_hooks") is not False
        or policy.get("scheduled_jobs") is not False
    ):
        raise ValueError("Expected the isolated isolated pool and pinned ONFUSE policy")


def install_site(frappe, site, record):
    from frappe.installer import _new_site

    # Python API keeps credentials out of child process arguments and stdout.
    frappe.init(site, new_site=True)
    _new_site(
        None, site,
        db_root_username="root",
        db_root_password=(SECRET_ROOT / "database-password").read_text().strip(),
        admin_password=record["administrator_password"],
        install_apps=APPS[1:], db_type="mariadb", db_host="db", force=False,
        # Operator and backend containers have different IPs on the private, internal-only network.
        mariadb_user_host_login_scope="%",
    )
    frappe.destroy()


def provision(frappe, data):
    site = technical_site(data)
    site_dir = SITES / site
    if site_dir.is_symlink():
        raise ValueError("Unexpected symlink for site")
    records = SECRET_ROOT / "sites"
    records.mkdir(mode=0o700, exist_ok=True)
    state = records / f"{site}.json"
    desired_hash = request_hash(data)
    record = json.loads(state.read_text()) if state.is_file() else None
    if record and record["request_hash"] != desired_hash:
        raise ValueError("The requested site already belongs to a different provisioning request")
    if site_dir.exists() and not record:
        raise ValueError("Refusing to adopt an unmanaged site")
    if record and record.get("result") and not site_dir.is_dir():
        raise ValueError("The recorded site is missing")
    if record is None:
        record = {
            "request_hash": desired_hash,
            "administrator_password": secrets.token_urlsafe(32),
            "connector": new_credentials(),
        }
        atomic_json(state, record)
    if not site_dir.exists():
        install_site(frappe, site, record)
    config_path = site_dir / "site_config.json"
    config = json.loads(config_path.read_text())
    if config.get("db_host") != "db" or config.get("clubunio_finance_site_uuid") not in (None, data["site_uuid"]):
        raise ValueError("Unexpected existing site binding")
    config.update(
        clubunio_tenant=int(POOL.split("-")[-1]), clubunio_company=data["legal_name"],
        clubunio_finance_pool=POOL, clubunio_finance_site_uuid=data["site_uuid"],
        host_name=f"https://{site}", mute_emails=True, pause_scheduler=True,
        disable_website_cache=1, disable_password_login=1, allow_error_traceback=0,
    )
    if json.loads(config_path.read_text()) != config:
        atomic_json(config_path, config)
    frappe.init(site)
    frappe.connect()
    frappe.set_user("Administrator")
    try:
        if set(frappe.get_installed_apps()) != set(APPS):
            raise ValueError("Unexpected installed site apps; inspect the interrupted installation")
        connection = apply_template(frappe, data)
        ensure_roles(frappe)
        connection["service_user"] = create_connector(frappe, site, data["legal_name"], record["connector"])
        frappe.db.commit()
    except BaseException:
        frappe.db.rollback()
        raise
    finally:
        frappe.destroy()
    result = {
        "environment": data["environment"], "site_uuid": data["site_uuid"], "site": site,
        "origin": f"https://{site}", "company": data["legal_name"],
        "template_version": TEMPLATE, "state": "awaiting_review", "connection": connection,
    }
    if record.get("result") != result:
        record["result"] = result
        atomic_json(state, record)
    return result


def main():
    os.umask(0o077)
    import frappe

    ensure_pool()
    os.chdir(SITES)
    data = authenticated_request(sys.stdin.buffer.read(8193), (SECRET_ROOT / "request-key").read_bytes())
    # The isolated pool and the external worker both serialize provisioning.
    with (SECRET_ROOT / "pool.lock").open("a") as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        with (SECRET_ROOT / "operator-native.log").open("a", encoding="utf-8") as log:
            with contextlib.redirect_stdout(log), contextlib.redirect_stderr(log):
                result = provision(frappe, data)
    print(json.dumps(result, ensure_ascii=False))


if __name__ == "__main__":
    try:
        main()
    except Exception as error:
        # Frappe errors may include a database credential or company/person data.
        if os.environ.get("CLUBUNIO_ERP_POOL") == POOL and SECRET_ROOT.is_dir():
            with (SECRET_ROOT / "operator-errors.log").open("a", encoding="utf-8") as log:
                traceback.print_exc(file=log)
        print(f"isolated site provisioning failed ({type(error).__name__}); inspect the private probe", file=sys.stderr)
        raise SystemExit(1) from None
