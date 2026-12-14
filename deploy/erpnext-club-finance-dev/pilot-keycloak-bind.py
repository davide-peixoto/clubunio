#!/usr/bin/env python3
"""Bind exactly one generated DEV ERPNext site to the existing ClubUnio login."""

import hmac
import json
import os
import re
import secrets
import stat
import sys
from pathlib import Path
from urllib.error import HTTPError
from urllib.request import HTTPRedirectHandler, Request, build_opener
from uuid import UUID


ISSUER = "https://auth.clubunio.com/realms/clubunio"
# The pinned Keycloak 26.8 DEV browser flow used by clubunio-verein-dev.
DEV_BROWSER_FLOW = "b22f51e8-819d-4735-b3f1-13f3577d9fa5"
TOKEN_ENV = "CLUBUNIO_ERP_DEV_KC_INITIAL_ACCESS_TOKEN"
ACR = "clubunio-mobile-mfa"
ROOT = Path("/opt/clubunio-erp-pilot-dev")
SITES = ROOT / "sso"
CALLBACK = "/api/method/clubunio_accounting.sso.callback"


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


def register(body, token):
    headers = {"Accept": "application/json", "Content-Type": "application/json", "Authorization": "Bearer " + token}
    request = Request(ISSUER + "/clients-registrations/default", data=json.dumps(body).encode(), headers=headers)
    with build_opener(NoRedirect()).open(request, timeout=10) as response:
        raw = response.read(131073)
        if response.status != 201 or not 0 < len(raw) <= 131072:
            raise ValueError("Unexpected Keycloak registration response")
        return json.loads(raw)


def enroll(site_id, site):
    token = os.environ[TOKEN_ENV]
    if not re.fullmatch(r"[A-Za-z0-9_.-]{40,4096}", token):
        raise ValueError("Invalid DEV initial client registration token")
    origin = "https://" + site
    client_id = "clubunio-erp-dev-" + site_id
    expected = {
        "clientId": client_id, "name": "ClubUnio ERPNext DEV " + site_id,
        "rootUrl": origin, "baseUrl": origin + "/desk", "redirectUris": [origin + CALLBACK],
        "webOrigins": [], "enabled": True, "publicClient": False, "protocol": "openid-connect", "fullScopeAllowed": False,
        "clientAuthenticatorType": "client-secret", "standardFlowEnabled": True,
        "directAccessGrantsEnabled": False, "implicitFlowEnabled": False, "serviceAccountsEnabled": False,
        "authenticationFlowBindingOverrides": {"browser": DEV_BROWSER_FLOW},
    }
    attributes = {
        "pkce.code.challenge.method": "S256",
        "acr.loa.map": json.dumps({ACR: "2"}, separators=(",", ":")),
        "default.acr.values": ACR,
        "minimum.acr.value": ACR,
    }
    secret = secrets.token_hex(32)
    configured = register(expected | {
        "secret": secret, "attributes": attributes, "defaultClientScopes": ["basic", "acr"], "optionalClientScopes": [],
    }, token)
    if (
        not isinstance(configured, dict)
        or any(configured.get(key) != value for key, value in expected.items())
        or sorted(configured.get("defaultClientScopes", [])) != ["acr", "basic"]
        or configured.get("optionalClientScopes") != []
        or not isinstance(configured.get("secret"), str)
        or not hmac.compare_digest(configured["secret"], secret)
    ):
        raise ValueError("DEV registration differs from the expected client configuration")
    for key, value in attributes.items():
        if configured.get("attributes", {}).get(key) != value:
            raise ValueError("DEV registration has unexpected assurance settings")
    return client_id, secret


def site_request():
    request = json.loads(sys.stdin.buffer.read(2049))
    identifier = request["site_uuid"]
    if not isinstance(identifier, str) or not re.fullmatch(r"[0-9a-f-]{36}", identifier):
        raise ValueError("Invalid DEV site identifier")
    identity = UUID(identifier)
    site = "club-" + identity.hex + ".clubs.erp-dev.clubunio.com"
    if set(request) != {"site_uuid", "site"} or str(identity) != identifier or identity.version != 4 or request["site"] != site:
        raise ValueError("Invalid DEV binding request")
    return identifier, site


def main():
    import fcntl

    os.umask(0o077)
    identifier, site = site_request()
    if SITES.is_symlink() or not SITES.is_dir() or stat.S_IMODE(SITES.stat().st_mode) != 0o700 or SITES.stat().st_uid != os.getuid():
        raise ValueError("Invalid private DEV SSO directory")
    with (SITES / ".binder.lock").open("a") as lock:
        fcntl.flock(lock, fcntl.LOCK_EX)
        target = SITES / (site + ".json")
        if target.is_symlink() or (target.exists() and (
            stat.S_IMODE(target.stat().st_mode) != 0o600 or target.stat().st_uid != os.getuid()
        )):
            raise ValueError("Invalid private DEV SSO binding")
        if target.exists():
            binding = json.loads(target.read_text(encoding="utf-8"))
            if set(binding) != {"client_id", "client_secret", "authorization_bearer"} or (
                binding.get("client_id") != "clubunio-erp-dev-" + identifier
                or not isinstance(binding.get("client_secret"), str)
                or not 24 <= len(binding["client_secret"]) <= 512
            ):
                raise ValueError("Unexpected existing private DEV SSO binding")
        else:
            client_id, secret = enroll(identifier, site)
            binding = {"client_id": client_id, "client_secret": secret, "authorization_bearer": secrets.token_hex(32)}
            pending = target.with_suffix("." + secrets.token_hex(12) + ".pending")
            try:
                with pending.open("x", encoding="utf-8") as handle:
                    json.dump(binding, handle)
                    handle.flush()
                    os.fsync(handle.fileno())
                os.replace(pending, target)
            finally:
                pending.unlink(missing_ok=True)
        bearer = binding.get("authorization_bearer", "")
        if not isinstance(bearer, str) or not re.fullmatch("[0-9a-f]{64}", bearer):
            raise ValueError("Invalid DEV authorization binding")
        print(json.dumps({"authorization_bearer": bearer}))


if __name__ == "__main__":
    try:
        main()
    except HTTPError as error:
        sys.exit(f"DEV Keycloak client binding refused (HTTP {error.code})")
    except (ValueError, OSError, KeyError, TypeError):
        sys.exit("DEV Keycloak client binding could not be verified")
