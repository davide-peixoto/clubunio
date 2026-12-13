"""Offline tests for the exact DEV Keycloak client contract."""

import importlib.util
import unittest
from pathlib import Path
from unittest.mock import patch


spec = importlib.util.spec_from_file_location("pilot_keycloak_bind", Path(__file__).with_name("pilot-keycloak-bind.py"))
binder = importlib.util.module_from_spec(spec)
spec.loader.exec_module(binder)

IDENTIFIER = "4c3dc42f-5764-41a9-a89b-3b6053cd7305"
SITE = "club-4c3dc42f576441a9a89b3b6053cd7305.clubs.erp-dev.clubunio.com"
FLOW = "01834b3d-7ce9-4c7f-8a00-4025e132f7d3"


class KeycloakBindingTest(unittest.TestCase):
    def test_creates_exact_dev_client_and_uses_existing_record_on_retry(self):
        clients = {binder.REFERENCE_CLIENT: {"authenticationFlowBindingOverrides": {"browser": FLOW}}}
        created = []

        def exchange(url, *, body=None, access_token=None):
            if url.endswith("/token"):
                return {"access_token": "test"}
            if url == binder.ADMIN + "/clients":
                self.assertEqual(access_token, "test")
                clients[body["clientId"]] = body | {"id": FLOW}
                created.append(body)
                return None
            return {"value": "test-" * 10}

        with patch.object(binder, "exchange", side_effect=exchange), patch.object(
            binder, "lookup", side_effect=lambda _token, name: clients.get(name)
        ), patch.dict(binder.os.environ, {"CLUBUNIO_ERP_DEV_KC_CLIENT": "fixture", "CLUBUNIO_ERP_DEV_KC_SECRET": "fixture"}):
            self.assertEqual(binder.enroll(IDENTIFIER, SITE), binder.enroll(IDENTIFIER, SITE))
        self.assertEqual(len(created), 1)
        self.assertEqual(created[0]["redirectUris"], ["https://" + SITE + binder.CALLBACK])
        self.assertEqual(created[0]["attributes"]["pkce.code.challenge.method"], "S256")
        self.assertEqual(created[0]["attributes"]["minimum.acr.value"], binder.ACR)
        self.assertFalse(created[0]["directAccessGrantsEnabled"])
        self.assertFalse(created[0]["serviceAccountsEnabled"])

    def test_refuses_existing_client_with_unexpected_redirect(self):
        reference = {"authenticationFlowBindingOverrides": {"browser": FLOW}}
        with patch.object(binder, "exchange", return_value={"access_token": "test"}) as exchange, patch.object(
            binder, "lookup", side_effect=[reference, {"redirectUris": ["https://elsewhere.example/callback"]}]
        ), patch.dict(binder.os.environ, {"CLUBUNIO_ERP_DEV_KC_CLIENT": "fixture", "CLUBUNIO_ERP_DEV_KC_SECRET": "fixture"}):
            with self.assertRaisesRegex(ValueError, "differs"):
                binder.enroll(IDENTIFIER, SITE)
        self.assertEqual(exchange.call_count, 1)
