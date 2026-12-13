"""Exercise native Frappe SSO against real, isolated DEV Keycloak over HTTP."""

import base64
import hashlib
from html.parser import HTMLParser
from http.cookiejar import CookieJar, DefaultCookiePolicy
import json
import os
import re
import secrets
import sys
from urllib.error import HTTPError
from urllib.parse import parse_qs, urlencode, urlsplit
from urllib.request import HTTPRedirectHandler, HTTPCookieProcessor, Request, build_opener
from unittest.mock import patch

from werkzeug.test import Client
from werkzeug.wrappers import Response

from clubunio_accounting import sso
from provision import SITES

BASE = "http://finance-keycloak.test:8080"
ISSUER = BASE + "/realms/clubunio-finance-dev"
OIDC = ISSUER + "/protocol/openid-connect"
ADMIN = BASE + "/admin/realms/clubunio-finance-dev"
SERVICE = "clubunio-finance-dev-automation"
BROWSER = "finance-dev-qa@example.invalid"
FRONTEND = "clubunio-finance-dev-integrated-app"
FRONTEND_CALLBACK = "http://127.0.0.1:18792/callback"
# The basic fixture realm reports the browser cookie as ACR 0 on the second client.
FIXTURE_COOKIE_ACR = "0"


class DevRedirect(HTTPRedirectHandler):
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


def form(url, fields):
    return Request(url, data=urlencode(fields).encode())


def read_json(client, request):
    with client.open(request, timeout=12) as response:
        return json.load(response)


def request_client(client, token, client_id, callback, secret=None):
    headers = {"Authorization": "Bearer " + token, "Accept": "application/json"}
    params = urlencode({"clientId": client_id, "exact": "true"})
    current = read_json(client, Request(ADMIN + "/clients?" + params, headers=headers))
    attributes = {"pkce.code.challenge.method": "S256"}
    expected = {
        "clientId": client_id, "protocol": "openid-connect", "publicClient": secret is None,
        "standardFlowEnabled": True, "directAccessGrantsEnabled": False,
        "serviceAccountsEnabled": False, "redirectUris": [callback], "attributes": attributes,
    }
    if current:
        if len(current) != 1 or any(current[0].get(key) != value for key, value in expected.items() if key != "attributes"):
            raise RuntimeError("Unexpected configuration on the isolated SSO test client")
        if current[0]["attributes"].get("pkce.code.challenge.method") != "S256":
            raise RuntimeError("Expected isolated SSO client to require PKCE")
        if secret is not None:
            return read_json(client, Request(ADMIN + "/clients/" + current[0]["id"] + "/client-secret",
                                             headers=headers))["value"]
        return None
    if secret is not None:
        expected["secret"] = secret
    with client.open(Request(ADMIN + "/clients", headers=headers | {"Content-Type": "application/json"},
                             data=json.dumps(expected).encode()), timeout=12) as response:
        if response.status != 201:
            raise RuntimeError("Could not create isolated SSO test client")
    return secret


def follow(browser, request, callback):
    try:
        with browser.open(request, timeout=12) as response:
            return None, response.read(256_000).decode()
    except HTTPError as error:
        location = error.headers.get("Location", "")
        if 300 <= error.code < 400 and location.startswith(callback + "?"):
            return parse_qs(urlsplit(location).query), None
        raise RuntimeError(f"Isolated Keycloak returned HTTP {error.code}") from None


def authorize_frontend(browser, password):
    verifier = secrets.token_urlsafe(48)
    state = secrets.token_urlsafe(24)
    challenge = base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).decode().rstrip("=")
    query = {
        "client_id": FRONTEND, "redirect_uri": FRONTEND_CALLBACK, "scope": "openid", "response_type": "code",
        "state": state, "code_challenge": challenge, "code_challenge_method": "S256",
    }
    _, page = follow(browser, OIDC + "/auth?" + urlencode(query), FRONTEND_CALLBACK)
    html = LoginForm()
    html.feed(page or "")
    if not isinstance(html.action, str) or not html.action.startswith(ISSUER + "/login-actions/"):
        raise RuntimeError("Unexpected isolated Keycloak login form")
    result, _ = follow(browser, form(html.action, {"username": BROWSER, "password": password}), FRONTEND_CALLBACK)
    if not result or result.get("state") != [state] or len(result.get("code", [])) != 1:
        raise RuntimeError("Login did not return a callback code for the initiating client")
    token = read_json(browser, form(OIDC + "/token", {
        "client_id": FRONTEND, "redirect_uri": FRONTEND_CALLBACK, "grant_type": "authorization_code",
        "code": result["code"][0], "code_verifier": verifier,
    }))["access_token"]
    identity = read_json(browser, Request(OIDC + "/userinfo", headers={"Authorization": "Bearer " + token}))
    return identity["sub"]


def main():
    from frappe.app import application

    os.chdir(SITES)
    if os.environ.get("CLUBUNIO_ERP_POOL") != sso.POOL:
        raise RuntimeError("Only the isolated finance test pool is supported")
    site_uuid = sys.argv[1]
    if not re.fullmatch(r"[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}", site_uuid):
        raise RuntimeError("Invalid isolated site identity")
    site = "club-" + site_uuid.replace("-", "") + ".clubs.erp-dev.clubunio.com"
    base = "https://" + site
    callback = base + sso.CALLBACK
    secrets_input = json.loads(sys.stdin.buffer.read(2048))
    secret, password = (secrets_input[key] for key in ("service_secret", "browser_password"))
    if not all(re.fullmatch("[0-9a-f]{64}", value) for value in (secret, password)):
        raise RuntimeError("Expected credentials for the isolated identity fixture")

    operator = build_opener(DevRedirect())
    token = read_json(operator, form(OIDC + "/token", {
        "grant_type": "client_credentials", "client_id": SERVICE, "client_secret": secret,
    }))["access_token"]
    credentials = {
        "client_id": "clubunio-erp-dev-" + site_uuid,
        "client_secret": request_client(operator, token, "clubunio-erp-dev-" + site_uuid, callback, secrets.token_hex(32)),
        "authorization_bearer": secrets.token_hex(32),
    }
    request_client(operator, token, FRONTEND, FRONTEND_CALLBACK)
    jar = CookieJar(policy=DefaultCookiePolicy(secure_protocols=("http", "https")))
    browser = build_opener(DevRedirect(), HTTPCookieProcessor(jar))
    subject = authorize_frontend(browser, password)
    client = Client(application, Response)
    authority = {"role": "office", "account_id": 1234}
    actual_json = sso.private_json

    def private_json(method, url, **kwargs):
        if url.startswith(OIDC + "/"):
            return actual_json(method, url, **kwargs)
        if method == "POST" and url == sso.AUTHORIZATION_ROOT + site_uuid + "/authorize":
            if kwargs["json"] != {"issuer": ISSUER, "subject": subject} or not authority:
                raise sso.AccessDenied
            return authority.copy()
        raise RuntimeError("Unexpected identity destination")

    with patch.multiple(sso, ISSUER=ISSUER, OIDC=OIDC, MFA_ACR=FIXTURE_COOKIE_ACR,
                        site_credentials=lambda *_: credentials, private_json=private_json):
        def enter(expected_status=303):
            start = client.get(sso.START, base_url=base, headers={"Accept": "application/json"})
            if start.status_code != 303:
                kind = (start.json or {}).get("exc_type", "unexpected response") if start.is_json else "unexpected response"
                raise RuntimeError(f"ERP kickoff returned {start.status_code}: {kind}")
            params = parse_qs(urlsplit(start.location).query)
            claim = json.loads(params.pop("claims")[0])["id_token"]["acr"]
            if claim != {"essential": True, "values": [FIXTURE_COOKIE_ACR]}:
                raise RuntimeError("Expected isolated Keycloak cookie-assurance context")
            # The fixture realm has no ClubUnio step-up flow. Request its normal
            # cookie exchange and still validate the ACR on the resulting token.
            auth_request = Request(OIDC + "/auth?" + urlencode(params | {"prompt": ["none"]}, doseq=True))
            jar.add_cookie_header(auth_request)
            sent = [entry.split("=", 1)[0].strip() for entry in (auth_request.get_header("Cookie") or "").split(";")]
            result, login_page = follow(browser, auth_request, callback)
            if login_page or not result or len(result.get("code", [])) != 1:
                errors = (result or {}).get("error", [])
                raise RuntimeError(f"ERP authorization did not reuse Keycloak session: {errors}, sent cookies {sent}")
            response = client.get(sso.CALLBACK, base_url=base,
                                  query_string={key: result[key][0] for key in ("code", "state")},
                                  headers={"Accept": "application/json"})
            if response.status_code != expected_status:
                raise RuntimeError(f"ERP callback returned {response.status_code}")
            return result

        result = enter()
        expected = sso.local_user(site, subject)
        user_path = "/api/method/frappe.auth.get_logged_user"
        assert client.get(user_path, base_url=base).json["message"] == expected
        replay = client.get(sso.CALLBACK, base_url=base,
                            query_string={key: result[key][0] for key in ("code", "state")})
        assert replay.status_code == 403
        enter()
        assert client.get(user_path, base_url=base).json["message"] == expected
        authority.clear()
        assert client.get(user_path, base_url=base).status_code == 403
        enter(expected_status=403)

    print(json.dumps({
        "real_keycloak_code_pkce_jwk": True, "browser_session_reused": True, "native_frappe_session": True,
        "jit_user_reused": True, "replay_denied": True, "revocation_denied": True,
        "fixture_acr": FIXTURE_COOKIE_ACR, "clubunio_role_transport": "fixture",
    }))


if __name__ == "__main__":
    main()
