"""Exercise Frappe's actual HTTP, session and JIT user lifecycle on one synthetic DEV site."""

import json
import os
import time
from urllib.parse import parse_qs, urlsplit
from unittest.mock import patch

import frappe
import jwt
from cryptography.hazmat.primitives.asymmetric import rsa
from werkzeug.test import Client
from werkzeug.wrappers import Response

from clubunio_accounting import sso
from contract import technical_site
from provision import SITES
from test_contract import REQUEST


def main():
    os.chdir(SITES)
    from frappe.app import application

    site = technical_site(REQUEST)
    site_uuid = REQUEST["site_uuid"]
    base = "https://" + site
    subject = "synthetic-clubunio-oidc-probe"
    credentials = {
        "client_id": f"clubunio-erp-dev-{site_uuid}",
        "client_secret": "synthetic-not-a-credential",
        "authorization_bearer": "a" * 64,
    }
    key = rsa.generate_private_key(public_exponent=65537, key_size=2048)
    jwk = json.loads(jwt.algorithms.RSAAlgorithm.to_jwk(key.public_key()))
    jwk["kid"] = "dev-probe"
    nonce = ""
    allowed = True
    role = "office"

    def responses(method, route, **kwargs):
        if method == "POST" and route == sso.OIDC + "/token":
            form = kwargs["data"]
            assert form["code"] == "synthetic-code" and 43 <= len(form["code_verifier"]) <= 128
            epoch = int(time.time())
            return {"id_token": jwt.encode({
                "iss": sso.ISSUER, "aud": credentials["client_id"], "sub": subject,
                "exp": epoch + 60, "iat": epoch, "nonce": nonce, "acr": "clubunio-mobile-mfa",
            }, key, algorithm="RS256", headers={"kid": "dev-probe"})}
        if method == "GET" and route == sso.OIDC + "/certs":
            return {"keys": [jwk]}
        if method == "POST" and route == sso.AUTHORIZATION_ROOT + site_uuid + "/authorize":
            assert kwargs["json"] == {"issuer": sso.ISSUER, "subject": subject}
            if not allowed:
                raise sso.AccessDenied
            return {"role": role, "account_id": 1234}
        raise AssertionError("Unexpected identity destination")

    def login(client, check_replay=False):
        nonlocal nonce
        start = client.get(sso.START, base_url=base)
        assert start.status_code == 303, start.status_code
        q = parse_qs(urlsplit(start.location).query)
        nonce = q["nonce"][0]
        assert q["code_challenge_method"] == ["S256"]
        assert json.loads(q["claims"][0]) == {"id_token": {"acr": {"essential": True, "values": ["clubunio-mobile-mfa"]}}}
        state = q["state"][0]
        received = client.get(
            sso.CALLBACK, base_url=base, query_string={"state": state, "code": "synthetic-code"},
            headers={"Accept": "application/json"},
        )
        assert received.status_code == 303 and received.location == "/desk", received.status_code
        if check_replay:
            response = client.get(
                sso.CALLBACK, base_url=base, query_string={"state": state, "code": "synthetic-code"},
                headers={"Accept": "application/json"},
            )
            assert response.status_code == 403, response.status_code
        return client.get("/api/method/frappe.auth.get_logged_user", base_url=base)

    first = Client(application, Response)
    second = Client(application, Response)
    with patch.object(sso, "private_json", side_effect=responses), patch.object(
        sso, "site_credentials", return_value=credentials,
    ):
        expected = sso.local_user(site, subject)
        assert login(first, check_replay=True).json["message"] == expected
        assert login(second).json["message"] == expected
        role = "admin"
        changed = second.get("/api/method/frappe.auth.get_logged_user", base_url=base)
        assert changed.status_code == 403, changed.status_code
        assert login(first).json["message"] == expected
        allowed = False
        revoked = first.get("/api/method/frappe.auth.get_logged_user", base_url=base)
        assert revoked.status_code == 403, revoked.status_code
        frappe.init(site)
        frappe.connect()
        assert frappe.db.count("User", {"name": expected}) == 1
        assert frappe.db.get_value("User", expected, "enabled") == 0
        frappe.destroy()
    print(json.dumps({
        "native_http": True, "oidc_transport": "mocked_with_real_rs256_verification",
        "state_replay_denied": True, "jit_user_reused": True, "role_change_denied": True,
        "role_revocation_disabled_account": True,
    }))


if __name__ == "__main__":
    main()
