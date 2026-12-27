"""Site-bound Keycloak login and fresh ClubUnio member authorization."""

import base64
import hashlib
import hmac
import json
import os
import re
import secrets
from pathlib import Path
from urllib.parse import urlencode

import frappe
import jwt
import requests
from clubunio_accounting import stage_policy as policy
from werkzeug.utils import redirect


POOL = "clubunio-erp-stage-264"
PUBLIC_HOST = "erp-264-stage.clubunio.com"
STAGE_SITE = "club-6cb48bac5be54fec9156b7161920c40f.erp-stage.internal"
ISSUER = "https://auth.clubunio.com/realms/clubunio"
OIDC = ISSUER + "/protocol/openid-connect"
AUTHORIZATION_URL = "https://stage.clubunio.com/api/clubunio/stage/erp-sites/264/authorize"
CALLBACK = "/api/method/clubunio_accounting.sso.callback"
START = "/api/method/clubunio_accounting.sso.start"
COOKIE = "__Host-clubunio-erp-oidc-state"
ROLES = {"bookkeeper": "Accounts User", "admin": "Accounts Manager", "office": "ClubUnio Finance Office"}
STATE_LIFETIME = 300
SESSION_LIFETIME = 8 * 60 * 60
MFA_ACR = "clubunio-mobile-mfa"


class AccessDenied(Exception):
    pass


class IdentityUnavailable(Exception):
    pass


def site_context():
    site = frappe.local.site
    expected = frappe.conf.get("clubunio_finance_site_uuid", "")
    if (
        frappe.conf.get("clubunio_finance_pool") != POOL
        or not re.fullmatch(r"[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}", expected)
        or frappe.conf.get("clubunio_stage_tenant") != 264
        or site != STAGE_SITE
        or frappe.request.host != PUBLIC_HOST
        or frappe.request.scheme != "https"
    ):
        raise AccessDenied
    return PUBLIC_HOST, expected


def site_credentials(site, site_uuid):
    path = Path("/run/clubunio-finance-sso") / f"{STAGE_SITE}.json"
    try:
        with path.open(encoding="utf-8") as handle:
            value = json.load(handle)
        if (
            set(value) != {"client_id", "client_secret", "authorization_bearer"}
            or value["client_id"] != "clubunio-erp-stage-264"
            or not 24 <= len(value["client_secret"]) <= 512
            or not re.fullmatch(r"[0-9a-f]{64}", value["authorization_bearer"])
        ):
            raise ValueError
        return value
    except (OSError, TypeError, ValueError, KeyError) as error:
        raise IdentityUnavailable from error


def private_json(method, url, **kwargs):
    try:
        with requests.Session() as session:
            session.trust_env = False
            response = session.request(method, url, timeout=(3, 5), allow_redirects=False, **kwargs)
        if response.status_code in (400, 401, 403, 404):
            raise AccessDenied
        if response.status_code != 200 or len(response.content) > 65536:
            raise IdentityUnavailable
        result = response.json()
        if not isinstance(result, dict):
            raise IdentityUnavailable
        return result
    except (requests.RequestException, ValueError) as error:
        raise IdentityUnavailable from error


def authorize_identity(site_uuid, credentials, subject):
    data = private_json(
        "POST", AUTHORIZATION_URL,
        headers={"Authorization": "Bearer " + credentials["authorization_bearer"], "Accept": "application/json"},
        json={"site": site_uuid, "issuer": ISSUER, "subject": subject, "versioned": True},
    )
    if (
        data.get("role") not in ROLES
        or type(data.get("account_id")) is not int
        or data["account_id"] < 1 or type(data.get("version")) is not int or data["version"]<1
    ):
        raise AccessDenied
    data["roles"] = policy.selected(data)
    return data


def exchange_claims(site, credentials, transaction, code):
    response = private_json("POST", OIDC + "/token", data={
        "client_id": credentials["client_id"],
        "client_secret": credentials["client_secret"],
        "redirect_uri": "https://" + site + CALLBACK,
        "grant_type": "authorization_code", "code": code, "code_verifier": transaction["verifier"],
    })
    token = response.get("id_token")
    try:
        if not isinstance(token, str) or len(token) > 32768:
            raise AccessDenied
        header = jwt.get_unverified_header(token)
        kid = header.get("kid")
        if header.get("alg") != "RS256" or not isinstance(kid, str) or len(kid) > 255:
            raise AccessDenied
        jwks = private_json("GET", OIDC + "/certs")
        keys = [
            key for key in jwks.get("keys", [])
            if isinstance(key, dict) and key.get("kid") == kid and key.get("kty") == "RSA"
        ]
        if len(keys) != 1:
            raise AccessDenied
        claims = jwt.decode(
            token, jwt.PyJWK.from_dict(keys[0], algorithm="RS256").key,
            algorithms=["RS256"], issuer=ISSUER, audience=credentials["client_id"], leeway=15,
            options={"require": ["iss", "aud", "sub", "exp", "iat", "nonce"]},
        )
        subject = claims["sub"]
        aud = claims["aud"]
        if (
            not isinstance(subject, str) or not 1 <= len(subject) <= 255
            or not isinstance(claims["nonce"], str)
            or not hmac.compare_digest(transaction["nonce"], claims["nonce"])
            or claims.get("azp", credentials["client_id"]) != credentials["client_id"]
            or (isinstance(aud, list) and len(aud) > 1 and claims.get("azp") != credentials["client_id"])
            or claims.get("acr") != MFA_ACR
        ):
            raise AccessDenied
        return claims
    except (ValueError, TypeError, jwt.PyJWTError) as error:
        raise AccessDenied from error


def state_key(state):
    return frappe.cache.make_key("clubunio:erp-oidc:state:" + state)


def session_key(sid):
    return frappe.cache.make_key("clubunio:erp-oidc:session:" + hashlib.sha256(sid.encode()).hexdigest())


def local_user(site, subject):
    identity = hashlib.sha256((ISSUER + "\0" + subject).encode()).hexdigest()[:40]
    return "clubunio-oidc-" + identity + "@" + site


def no_referrer_redirect(url):
    response = redirect(url, 303)
    response.headers["Cache-Control"] = "no-store"
    response.headers["Referrer-Policy"] = "no-referrer"
    return response


def deny():
    frappe.throw(frappe._("You do not have permission to access this club's ERPNext site."), frappe.PermissionError)


def unavailable():
    frappe.throw(frappe._("ClubUnio sign-in is temporarily unavailable."), frappe.AuthenticationError)


def desk_destination(value):
    if value in (None, "", "/desk/setup/home"):
        return "/desk/setup/home"
    if value == "/desk":
        return value
    if isinstance(value, str) and re.fullmatch(r"/desk/(sales|purchase)-invoice/[A-Za-z0-9._-]{1,140}", value):
        return value
    raise AccessDenied


@frappe.whitelist(methods=["GET"])
def health():
    try:
        site, site_uuid = site_context()
        if frappe.session.user != "clubunio-connector@" + site:
            raise AccessDenied
        companies = frappe.get_all("Company", pluck="name", limit_page_length=2)
        if len(companies) != 1:
            raise IdentityUnavailable
        return {
            "environment": "stage", "site_uuid": site_uuid, "site": site,
            "company": companies[0],
            "reference_field": frappe.get_meta("Sales Invoice").has_field("esr_reference_code"),
            "sso": bool(site_credentials(site, site_uuid)),
        }
    except AccessDenied:
        deny()
    except IdentityUnavailable:
        unavailable()


@frappe.whitelist(allow_guest=True, methods=["GET"])
def start(destination=None):
    try:
        site, site_uuid = site_context()
        credentials = site_credentials(site, site_uuid)
        state, nonce, verifier = (secrets.token_urlsafe(32), secrets.token_urlsafe(32), secrets.token_urlsafe(48))
        transaction = {"nonce": nonce, "verifier": verifier, "destination": desk_destination(destination)}
        if not frappe.cache.set(state_key(state), json.dumps(transaction), ex=STATE_LIFETIME, nx=True):
            raise IdentityUnavailable
        challenge = base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).rstrip(b"=").decode()
        params = {
            "client_id": credentials["client_id"], "response_type": "code",
            "redirect_uri": "https://" + site + CALLBACK,
            "scope": "openid", "state": state, "nonce": nonce,
            "code_challenge": challenge, "code_challenge_method": "S256",
            "claims": json.dumps({"id_token": {"acr": {"essential": True, "values": [MFA_ACR]}}}),
        }
        response = no_referrer_redirect(OIDC + "/auth?" + urlencode(params))
        response.set_cookie(COOKIE, state, max_age=STATE_LIFETIME, secure=True, httponly=True, samesite="Lax", path="/")
        return response
    except AccessDenied:
        deny()
    except IdentityUnavailable:
        unavailable()


def provision_person(site, subject, authority):
    user = local_user(site, subject)
    policy.verify_company()
    roles = policy.expected(authority)
    with frappe.cache.lock("clubunio-oidc-user:" + user, timeout=30, blocking_timeout=3):
        if not frappe.db.exists("User", user):
            frappe.get_doc({
                "doctype": "User", "email": user, "first_name": "ClubUnio",
                "last_name": str(authority["account_id"]),
                "user_type": "System User", "enabled": 1, "send_welcome_email": 0,
                "new_password": secrets.token_urlsafe(48), "roles": [{"role": r} for r in sorted(roles)],
            }).insert(ignore_permissions=True)
        account = frappe.get_doc("User", user)
        if account.api_key or {row.role for row in account.roles} - policy.MANAGED:
            raise AccessDenied
        if not account.enabled or {row.role for row in account.roles} != roles:
            account.enabled = 1
            account.set("roles", [{"role": r} for r in sorted(roles)])
            account.save(ignore_permissions=True)
        # Make the result visible before releasing the cross-worker identity lock.
        frappe.db.commit()
    return user


@frappe.whitelist(allow_guest=True, methods=["GET"])
def callback(code=None, state=None, error=None):
    try:
        site, site_uuid = site_context()
        credentials = site_credentials(site, site_uuid)
        cookie = frappe.request.cookies.get(COOKIE, "")
        if (
            error or not isinstance(code, str) or not 1 <= len(code) <= 4096
            or not isinstance(state, str) or not re.fullmatch(r"[A-Za-z0-9_-]{43}", state)
            or not hmac.compare_digest(state, cookie)
        ):
            raise AccessDenied
        raw = frappe.cache.getdel(state_key(state))
        if not raw:
            raise AccessDenied
        transaction = json.loads(raw)
        claims = exchange_claims(site, credentials, transaction, code)
        authority = authorize_identity(site_uuid, credentials, claims["sub"])
        frappe.set_user("Administrator")
        user = provision_person(site, claims["sub"], authority)
        frappe.local.login_manager.login_as(user)
        if not frappe.cache.set(
            session_key(frappe.session.sid),
            json.dumps({"subject": claims["sub"], "account_id": authority["account_id"], "role": authority["role"], "roles": policy.selected(authority), "version": authority["version"]}),
            ex=SESSION_LIFETIME,
        ):
            raise IdentityUnavailable
        # An expired incoming Frappe session can queue deletion of a newly replaced cookie.
        cookies = frappe.local.cookie_manager
        cookies.to_delete = [name for name in cookies.to_delete if name not in cookies.cookies]
        frappe.local.flags.commit = True
        target = desk_destination(transaction["destination"])
        if target == "/desk/setup/home":
            target = policy.landing(authority)
        response = no_referrer_redirect(target)
        response.delete_cookie(COOKIE, path="/", secure=True, httponly=True, samesite="Lax")
        return response
    except AccessDenied:
        deny()
    except IdentityUnavailable:
        unavailable()


def revoke_person(user, disable):
    from frappe.sessions import clear_sessions

    clear_sessions(user=user, keep_current=False, force=True)
    if disable:
        frappe.db.set_value("User", user, "enabled", 0)
        frappe.clear_cache(user=user)
    frappe.local.login_manager.clear_cookies()
    frappe.db.commit()


def authorize_erp_request():
    """Run after Frappe authenticates API keys and sessions."""
    if frappe.conf.get("clubunio_finance_pool") != POOL:
        deny()
    user = frappe.session.user
    if user in ("Guest", ""):
        return
    path = frappe.request.path
    if path in (START, CALLBACK, "/api/method/logout"):
        return
    try:
        site, site_uuid = site_context()
        policy.verify_company()
        if (user=="clubunio-connector@"+STAGE_SITE and path.startswith("/api/resource/")
                and frappe.request.headers.get("Authorization","").startswith("token ")):
            return
        if not user.startswith("clubunio-oidc-") or not user.endswith("@" + site):
            raise AccessDenied
        raw = frappe.cache.get(session_key(frappe.session.sid))
        if not raw:
            # An expired tab cannot revoke unrelated current sessions.
            from frappe.sessions import delete_session

            delete_session(sid=frappe.session.sid, user=user, reason="Session Expired")
            frappe.local.login_manager.clear_cookies()
            frappe.local.response["session_expired"] = 1
            deny()
        session = json.loads(raw)
        if user != local_user(site, session["subject"]):
            revoke_person(user, disable=False)
            deny()
        try:
            authority = authorize_identity(site_uuid, site_credentials(site, site_uuid), session["subject"])
        except AccessDenied:
            revoke_person(user, disable=True)
            deny()
        from frappe.permissions import get_roles
        keys = policy.selected(authority)
        if (authority != {"role":session["role"], "roles":session.get("roles",[session["role"]]),
                           "account_id":session["account_id"], "version":session.get("version",1)}
                or set(get_roles(user, with_standard=False)) != policy.expected(authority)):
            revoke_person(user, disable=False)
            deny()
        frappe.local.cu264_roles = keys
        if "erp_admin" not in keys and (path == "/desk/setup" or path.startswith("/desk/setup/")):
            deny()
    except AccessDenied:
        deny()
    except IdentityUnavailable:
        unavailable()
