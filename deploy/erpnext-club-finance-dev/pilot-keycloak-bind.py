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
from urllib.parse import urlencode
from urllib.request import HTTPRedirectHandler, Request, build_opener
from uuid import UUID


ISSUER = "https://auth.clubunio.com/realms/clubunio"
ADMIN = "https://auth.clubunio.com/admin/realms/clubunio"
REFERENCE_CLIENT = "clubunio-verein-dev"
ACR = "clubunio-mobile-mfa"
ROOT = Path("/opt/clubunio-erp-pilot-dev")
SITES = ROOT / "sso"
CALLBACK = "/api/method/clubunio_accounting.sso.callback"


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


def exchange(url, *, body=None, access_token=None):
    headers = {"Accept": "application/json"}
    if access_token:
        headers["Authorization"] = "Bearer " + access_token
    if body is not None:
        if access_token:
            headers["Content-Type"] = "application/json"
            body = json.dumps(body).encode()
        else:
            headers["Content-Type"] = "application/x-www-form-urlencoded"
            body = urlencode(body).encode()
    with build_opener(NoRedirect()).open(Request(url, data=body, headers=headers), timeout=10) as response:
        raw = response.read(131073)
        if len(raw) > 131072:
            raise ValueError("Unexpected Keycloak response size")
        return json.loads(raw) if raw else None


def lookup(token, client_id):
    query = urlencode({"clientId": client_id, "exact": "true"})
    results = exchange(ADMIN + "/clients?" + query, access_token=token)
    if not isinstance(results, list) or len(results) > 1 or any(row.get("clientId") != client_id for row in results):
        raise ValueError("Unexpected Keycloak client identity")
    return results[0] if results else None


def enroll(site_id, site):
    token = exchange(ISSUER + "/protocol/openid-connect/token", body={
        "client_id": os.environ["CLUBUNIO_ERP_DEV_KC_CLIENT"],
        "client_secret": os.environ["CLUBUNIO_ERP_DEV_KC_SECRET"],
        "grant_type": "client_credentials",
    })["access_token"]
    reference = lookup(token, REFERENCE_CLIENT)
    browser = (reference or {}).get("authenticationFlowBindingOverrides", {}).get("browser")
    if not isinstance(browser, str) or str(UUID(browser)) != browser:
        raise ValueError("Verified DEV browser flow is required")
    origin = "https://" + site
    client_id = "clubunio-erp-dev-" + site_id
    expected = {
        "clientId": client_id, "name": "ClubUnio ERPNext DEV " + site_id,
        "rootUrl": origin, "baseUrl": origin + "/desk", "redirectUris": [origin + CALLBACK],
        "webOrigins": [], "enabled": True, "publicClient": False, "protocol": "openid-connect",
        "clientAuthenticatorType": "client-secret", "standardFlowEnabled": True,
        "directAccessGrantsEnabled": False, "implicitFlowEnabled": False, "serviceAccountsEnabled": False,
        "authenticationFlowBindingOverrides": {"browser": browser},
    }
    attributes = {
        "pkce.code.challenge.method": "S256",
        "acr.loa.map": json.dumps({ACR: "2"}, separators=(",", ":")),
        "default.acr.values": ACR,
        "minimum.acr.value": ACR,
    }
    configured = lookup(token, client_id)
    if configured is None:
        exchange(ADMIN + "/clients", access_token=token, body=expected | {
            "attributes": attributes, "defaultClientScopes": ["basic", "acr"], "optionalClientScopes": [],
        })
        configured = lookup(token, client_id)
    if not configured or any(configured.get(key) != value for key, value in expected.items()):
        raise ValueError("Existing DEV Keycloak client differs from the expected binding")
    for key, value in attributes.items():
        if configured.get("attributes", {}).get(key) != value:
            raise ValueError("Existing DEV Keycloak client has unexpected assurance settings")
    internal_id = configured["id"]
    if str(UUID(internal_id)) != internal_id:
        raise ValueError("Unexpected Keycloak client identifier")
    secret = exchange(ADMIN + "/clients/" + internal_id + "/client-secret", access_token=token)["value"]
    if not isinstance(secret, str) or not 24 <= len(secret) <= 512:
        raise ValueError("Keycloak did not provide a usable client secret")
    return client_id, secret


def main():
    import fcntl

    os.umask(0o077)
    request = json.loads(sys.stdin.buffer.read(2049))
    identifier = request["site_uuid"]
    if not isinstance(identifier, str) or not re.fullmatch(r"[0-9a-f-]{36}", identifier):
        raise ValueError("Invalid DEV site identifier")
    identity = UUID(identifier)
    site = "club-" + identity.hex + ".clubs.erp-dev.clubunio.com"
    if set(request) != {"site_uuid", "site"} or str(identity) != identifier or identity.version != 4 or request["site"] != site:
        raise ValueError("Invalid DEV binding request")
    if SITES.is_symlink() or not SITES.is_dir() or stat.S_IMODE(SITES.stat().st_mode) != 0o700 or SITES.stat().st_uid != os.getuid():
        raise ValueError("Invalid private DEV SSO directory")
    with (SITES / ".binder.lock").open("a") as lock:
        fcntl.flock(lock, fcntl.LOCK_EX)
        target = SITES / (site + ".json")
        if target.is_symlink() or (target.exists() and (
            stat.S_IMODE(target.stat().st_mode) != 0o600 or target.stat().st_uid != os.getuid()
        )):
            raise ValueError("Invalid private DEV SSO binding")
        client_id, secret = enroll(identifier, site)
        if target.exists():
            binding = json.loads(target.read_text(encoding="utf-8"))
            if binding.get("client_id") != client_id or not hmac.compare_digest(binding.get("client_secret", ""), secret):
                raise ValueError("Keycloak client secret differs from the stored binding")
        else:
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
