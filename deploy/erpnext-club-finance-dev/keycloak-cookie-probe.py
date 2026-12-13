#!/usr/bin/env python3
"""Check reuse of the browser SSO cookie across two clients in the isolated realm."""

import base64
import hashlib
from html.parser import HTMLParser
from http.cookiejar import CookieJar, DefaultCookiePolicy
import json
from pathlib import Path
import re
import secrets
from urllib.error import HTTPError
from urllib.parse import parse_qs, urlencode, urlsplit
from urllib.request import HTTPRedirectHandler, HTTPCookieProcessor, Request, build_opener

BASE = "http://127.0.0.1:18791"
REALM = "clubunio-finance-dev"
OIDC = f"{BASE}/realms/{REALM}/protocol/openid-connect"
ADMIN = f"{BASE}/admin/realms/{REALM}"
CALLBACK = "http://127.0.0.1:18792/callback"
CLIENTS = ("clubunio-finance-dev-cookie-app", "clubunio-finance-dev-cookie-erp")
SERVICE = "clubunio-finance-dev-automation"
USER = "finance-dev-qa@example.invalid"


class LocalRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        if newurl.startswith(BASE + "/"):
            return super().redirect_request(req, fp, code, msg, headers, newurl)
        return None


class LoginForm(HTMLParser):
    action = None

    def handle_starttag(self, tag, attrs):
        fields = dict(attrs)
        if tag == "form" and fields.get("id") == "kc-form-login":
            self.action = fields.get("action")


def post(path, values):
    return Request(path, data=urlencode(values).encode())


def read_json(browser, request):
    with browser.open(request, timeout=10) as response:
        return json.load(response)


def ensure_clients(browser, token):
    headers = {"Authorization": "Bearer " + token, "Accept": "application/json"}
    for client in CLIENTS:
        request = Request(ADMIN + "/clients?" + urlencode({"clientId": client, "exact": "true"}), headers=headers)
        found = read_json(browser, request)
        if found:
            existing = found[0]
            if len(found) != 1 or existing["redirectUris"] != [CALLBACK] or not existing["publicClient"]:
                raise RuntimeError("Unexpected existing cookie probe client")
            continue
        body = {
            "clientId": client, "protocol": "openid-connect", "publicClient": True,
            "standardFlowEnabled": True, "directAccessGrantsEnabled": False,
            "redirectUris": [CALLBACK], "attributes": {"pkce.code.challenge.method": "S256"},
        }
        request = Request(ADMIN + "/clients", headers=headers | {"Content-Type": "application/json"},
                          data=json.dumps(body).encode())
        with browser.open(request, timeout=10) as response:
            if response.status != 201:
                raise RuntimeError("Could not create cookie probe client")


def follow(browser, request):
    try:
        with browser.open(request, timeout=10) as response:
            return None, response.read(256_000).decode()
    except HTTPError as error:
        location = error.headers.get("Location", "")
        if 300 <= error.code < 400 and location.startswith(CALLBACK + "?"):
            return parse_qs(urlsplit(location).query), None
        raise


def identity(browser, client, password=None):
    state = secrets.token_urlsafe(24)
    verifier = secrets.token_urlsafe(48)
    challenge = base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).decode().rstrip("=")
    query = {
        "client_id": client, "redirect_uri": CALLBACK, "scope": "openid", "response_type": "code",
        "state": state, "code_challenge": challenge, "code_challenge_method": "S256",
    }
    if password is None:
        query["prompt"] = "none"
    result, page = follow(browser, OIDC + "/auth?" + urlencode(query))
    if password is not None:
        if not page:
            raise RuntimeError("A fresh cookie jar should require authentication")
        form = LoginForm()
        form.feed(page)
        if not isinstance(form.action, str) or not form.action.startswith(BASE + f"/realms/{REALM}/login-actions/"):
            raise RuntimeError("Unexpected Keycloak login form")
        result, _ = follow(browser, post(form.action, {"username": USER, "password": password}))
    if not result or result.get("state") != [state] or len(result.get("code", [])) != 1:
        raise RuntimeError("Keycloak did not return a code for the expected flow")

    token = read_json(browser, post(OIDC + "/token", {
        "client_id": client, "redirect_uri": CALLBACK, "grant_type": "authorization_code",
        "code": result["code"][0], "code_verifier": verifier,
    }))["access_token"]
    user = read_json(browser, Request(OIDC + "/userinfo", headers={"Authorization": "Bearer " + token}))
    return user["sub"]


def main():
    path = Path.home() / ".clubunio-finance-dev" / "identity.env"
    if path.is_symlink() or path.stat().st_mode & 0o077:
        raise RuntimeError("Expected private DEV credentials")
    env = dict(line.split("=", 1) for line in path.read_text().splitlines())
    service_secret = env["CLUBUNIO_FINANCE_DEV_KEYCLOAK_CLIENT_SECRET"]
    password = env["CLUBUNIO_FINANCE_DEV_QA_PASSWORD"]
    if not all(re.fullmatch("[0-9a-f]{64}", value) for value in (service_secret, password)):
        raise RuntimeError("Expected synthetic fixture credentials")
    operator = build_opener(LocalRedirect())
    token = read_json(operator, post(OIDC + "/token", {
        "grant_type": "client_credentials", "client_id": SERVICE, "client_secret": service_secret,
    }))["access_token"]
    ensure_clients(operator, token)
    # Browsers treat loopback as a secure context. This cookie jar is only used
    # by the fixed loopback issuer and refuses every non-loopback redirect.
    browser = build_opener(LocalRedirect(), HTTPCookieProcessor(CookieJar(
        policy=DefaultCookiePolicy(secure_protocols=("http", "https")),
    )))
    original = identity(browser, CLIENTS[0], password)
    if identity(browser, CLIENTS[1]) != original:
        raise RuntimeError("Expected the same SSO subject on the second client")
    print("DEV Keycloak SSO cookie verified across two clients with one interactive authentication.")


if __name__ == "__main__":
    main()
