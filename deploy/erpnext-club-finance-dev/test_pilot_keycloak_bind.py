"""Verify the bounded DEV Keycloak registration contract."""

import importlib.util
import io
import json
import unittest
from pathlib import Path
from unittest.mock import patch


spec = importlib.util.spec_from_file_location("pilot_keycloak_bind", Path(__file__).with_name("pilot-keycloak-bind.py"))
binder = importlib.util.module_from_spec(spec)
spec.loader.exec_module(binder)

IDENTIFIER = "4c3dc42f-5764-41a9-a89b-3b6053cd7305"
SITE = "club-4c3dc42f576441a9a89b3b6053cd7305.clubs.erp-dev.clubunio.com"
TOKEN = "fixture." * 10


class KeycloakBindingTest(unittest.TestCase):
    def test_registers_only_a_confidential_dev_client_with_pinned_mfa(self):
        def registered(payload, token):
            self.assertEqual(token, TOKEN)
            self.assertEqual(payload["clientId"], "clubunio-erp-dev-" + IDENTIFIER)
            self.assertEqual(payload["redirectUris"], ["https://" + SITE + binder.CALLBACK])
            self.assertEqual(payload["attributes"]["pkce.code.challenge.method"], "S256")
            self.assertEqual(payload["attributes"]["minimum.acr.value"], binder.ACR)
            self.assertEqual(payload["authenticationFlowBindingOverrides"], {"browser": binder.DEV_BROWSER_FLOW})
            self.assertFalse(payload["fullScopeAllowed"])
            self.assertFalse(payload["directAccessGrantsEnabled"])
            self.assertFalse(payload["serviceAccountsEnabled"])
            return payload | {"defaultClientScopes": ["acr", "basic"], "registrationAccessToken": "discarded"}

        with patch.dict(binder.os.environ, {binder.TOKEN_ENV: TOKEN}), patch.object(
            binder, "register", side_effect=registered
        ) as remote:
            identity, secret = binder.enroll(IDENTIFIER, SITE)
        self.assertEqual(remote.call_count, 1)
        self.assertEqual(identity, "clubunio-erp-dev-" + IDENTIFIER)
        self.assertRegex(secret, r"^[a-f0-9]{64}$")

    def test_refuses_changed_callback_or_missing_mfa_in_registration_response(self):
        for field, changed in (
            ("redirectUris", ["https://elsewhere.example/callback"]),
            ("attributes", {"pkce.code.challenge.method": "S256"}),
            ("authenticationFlowBindingOverrides", {}),
            ("secret", "unexpected"),
        ):
            with self.subTest(field=field), patch.dict(
                binder.os.environ, {binder.TOKEN_ENV: TOKEN}
            ), patch.object(binder, "register", side_effect=lambda payload, _: payload | {field: changed}):
                with self.assertRaises(ValueError):
                    binder.enroll(IDENTIFIER, SITE)

    def test_rejects_bad_registration_token_before_contacting_keycloak(self):
        with patch.dict(binder.os.environ, {binder.TOKEN_ENV: ""}), patch.object(binder, "register") as remote:
            with self.assertRaises(ValueError):
                binder.enroll(IDENTIFIER, SITE)
        remote.assert_not_called()

    def test_binder_rejects_non_dev_hostname_before_attempting_registration(self):
        class Input:
            buffer = io.BytesIO(json.dumps({"site_uuid": IDENTIFIER, "site": "erp.clubunio.com"}).encode())

        with patch.object(binder.sys, "stdin", Input()):
            with self.assertRaises(ValueError):
                binder.site_request()
