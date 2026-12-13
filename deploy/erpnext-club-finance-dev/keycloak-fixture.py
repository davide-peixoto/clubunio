#!/usr/bin/env python3
"""Retain a loopback-only DEV identity fixture and verify its service account."""

import json
import os
from pathlib import Path
import re
import secrets
import stat
import subprocess
import time
from urllib.error import HTTPError, URLError
from urllib.parse import urlencode
from urllib.request import HTTPRedirectHandler, Request, build_opener

IMAGE = "quay.io/keycloak/keycloak@sha256:7ffd007a957c14f968512e36a61ea99d4cda822f9a7a1a187a962b1da6765ad6"
CONTAINER = "clubunio-finance-dev-keycloak"
REALM = "clubunio-finance-dev"
BASE = "http://127.0.0.1:18791"
SERVICE = "clubunio-finance-dev-automation"
BROWSER = "finance-dev-qa@example.invalid"


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


def docker(*args, check=True):
    result = subprocess.run(["docker", *args], capture_output=True, check=False, text=True)
    if check and result.returncode:
        raise RuntimeError(f"Docker {args[0]} failed with exit status {result.returncode}")
    return result


def load_or_create_environment(root: Path):
    path = root / "identity.env"
    names = ("CLUBUNIO_FINANCE_DEV_KEYCLOAK_CLIENT_SECRET", "CLUBUNIO_FINANCE_DEV_QA_PASSWORD")
    if not path.exists():
        with path.open("x", encoding="utf-8") as file:
            for name in names:
                file.write(f"{name}={secrets.token_hex(32)}\n")
    if path.is_symlink() or path.stat().st_uid != os.getuid() or stat.S_IMODE(path.stat().st_mode) != 0o600:
        raise RuntimeError("DEV identity environment must be owned by the operator and mode 0600")
    entries = dict(line.split("=", 1) for line in path.read_text(encoding="utf-8").splitlines())
    if set(entries) != set(names) or any(not re.fullmatch("[0-9a-f]{64}", x) for x in entries.values()):
        raise RuntimeError("Unexpected DEV identity environment format")
    for name in names:
        os.environ[name] = entries[name]
    return entries[names[0]], entries[names[1]]


def start(root, service_secret, browser_password):
    existing = docker("inspect", CONTAINER, check=False)
    if existing.returncode == 0:
        container = json.loads(existing.stdout)[0]
        host = container["HostConfig"]
        if container["Config"]["Image"] != IMAGE or host["PortBindings"] != {
            "8080/tcp": [{"HostIp": "127.0.0.1", "HostPort": "18791"}]
        }:
            raise RuntimeError("Existing container does not match the finance DEV fixture")
        if not container["State"]["Running"]:
            docker("start", CONTAINER)
        return

    realm = {
        "realm": REALM,
        "enabled": True,
        "sslRequired": "none",
        "registrationAllowed": False,
        "resetPasswordAllowed": False,
        "clients": [{
            "clientId": SERVICE,
            "secret": service_secret,
            "protocol": "openid-connect",
            "publicClient": False,
            "serviceAccountsEnabled": True,
            "standardFlowEnabled": False,
            "directAccessGrantsEnabled": False,
            "defaultClientScopes": ["roles", "kc-admin-api"],
        }],
        "users": [
            {
                "username": f"service-account-{SERVICE}",
                "enabled": True,
                "serviceAccountClientId": SERVICE,
                "clientRoles": {"realm-management": ["manage-users", "manage-clients"]},
            },
            {
                "username": BROWSER,
                "email": BROWSER,
                "emailVerified": True,
                "enabled": True,
                "firstName": "Finance",
                "lastName": "DEV QA",
                "credentials": [{"type": "password", "value": browser_password, "temporary": False}],
            },
        ],
    }
    imports = root / "import"
    imports.mkdir(mode=0o700, exist_ok=True)
    if imports.is_symlink() or stat.S_IMODE(imports.stat().st_mode) != 0o700:
        raise RuntimeError("DEV import directory must have mode 0700")
    manifest = imports / f"{REALM}-realm.json"
    if manifest.is_symlink():
        raise RuntimeError("Unexpected realm manifest path")
    with manifest.open("w", encoding="utf-8") as file:
        json.dump(realm, file)
    docker("run", "--detach", "--name", CONTAINER, "--user", f"{os.getuid()}:{os.getgid()}",
           "--publish", "127.0.0.1:18791:8080", "--memory", "1100m", "--cpus", "1.5",
           "--mount", f"type=bind,src={imports},dst=/opt/keycloak/data/import,readonly",
           IMAGE, "start-dev", "--import-realm")


def verify(service_secret):
    browser = build_opener(NoRedirect())
    endpoint = f"{BASE}/realms/{REALM}/protocol/openid-connect/token"
    request = Request(endpoint, data=urlencode({
        "grant_type": "client_credentials",
        "client_id": SERVICE,
        "client_secret": service_secret,
    }).encode())
    for _ in range(150):
        try:
            with browser.open(request, timeout=3) as response:
                token = json.load(response)["access_token"]
            break
        except (HTTPError, URLError, TimeoutError, ConnectionResetError):
            time.sleep(2)
    else:
        raise RuntimeError("DEV service account token was not available")
    with browser.open(Request(f"{BASE}/admin/realms/{REALM}/users?username={BROWSER}&exact=true",
                              headers={"Authorization": "Bearer " + token}), timeout=5) as response:
        users = json.load(response)
    if len(users) != 1 or users[0]["username"] != BROWSER:
        raise RuntimeError("Expected synthetic QA account not found")
    try:
        with browser.open(Request(f"{BASE}/admin/realms/master/users",
                                  headers={"Authorization": "Bearer " + token}), timeout=5):
            raise RuntimeError("DEV token must not have access to the master realm")
    except HTTPError as error:
        if error.code not in (401, 403):
            raise


def main():
    if os.getuid() == 0:
        raise RuntimeError("Run the isolated identity fixture as the non-root DEV operator")
    os.umask(0o077)
    root = Path.home() / ".clubunio-finance-dev"
    root.mkdir(mode=0o700, exist_ok=True)
    if root.is_symlink() or stat.S_IMODE(root.stat().st_mode) != 0o700:
        raise RuntimeError("DEV directory must have mode 0700")
    service_secret, browser_password = load_or_create_environment(root)
    start(root, service_secret, browser_password)
    verify(service_secret)
    (root / "import" / f"{REALM}-realm.json").unlink(missing_ok=True)
    print("DEV identity fixture: service token, synthetic user and master realm denial verified.")


if __name__ == "__main__":
    main()
