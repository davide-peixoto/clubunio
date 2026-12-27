"""Initializes only the dedicated isolated bench configuration."""

import json
import os

from contract import POOL
from provision import APPS, SITES, atomic_json


def main():
    if os.environ.get("CLUBUNIO_ERP_POOL") != POOL:
        raise SystemExit("Unexpected pool")
    os.umask(0o077)
    common = SITES / "common_site_config.json"
    source = {
        "clubunio_finance_pool": POOL, "db_host": "db", "db_port": 3306,
        "redis_cache": "redis://redis:6379/0", "redis_queue": "redis://redis:6379/1",
        "redis_socketio": "redis://redis:6379/2", "developer_mode": 0,
        "mute_emails": True, "pause_scheduler": True, "allow_tests": 0,
    }
    if common.exists() and json.loads(common.read_text()) not in ({}, source):
        raise SystemExit("Unexpected existing bench configuration")
    atomic_json(common, source)
    apps = SITES / "apps.txt"
    present = set(apps.read_text().splitlines()) if apps.is_file() else set()
    pristine_apps = set(APPS) - {"clubunio_accounting"}
    if present != set(APPS) and (
        present not in (set(), pristine_apps) or any(SITES.glob("*/site_config.json"))
    ):
        raise SystemExit("Unexpected bench apps list")
    if present != set(APPS):
        apps.write_text("\n".join(APPS) + "\n")
    print(json.dumps({"pool": POOL, "configured": True}))


if __name__ == "__main__":
    main()
