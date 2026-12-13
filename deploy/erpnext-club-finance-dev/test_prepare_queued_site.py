import json
import unittest
from pathlib import Path
from unittest.mock import patch

from contract import authenticated_request, technical_site
from prepare_queued_site import prepare
from test_contract import REQUEST


class PrepareQueuedSiteTest(unittest.TestCase):
    def setUp(self):
        self.raw = json.dumps(REQUEST).encode()
        self.site = technical_site(REQUEST)
        self.manifest = {
            "site": self.site, "site_uuid": REQUEST["site_uuid"], "company": REQUEST["legal_name"],
            "origin": "https://" + self.site, "state": "awaiting_review", "environment": "dev",
            "template_version": "ch-club-v1", "connection": {},
        }
        self.connector = {"api_key": "a" * 24, "api_secret": "b" * 48}
        self.bearer = "c" * 64

    def private_file(self, path, limit):
        if path.name == "request-key":
            return b"k" * 32
        return json.dumps({"connector": self.connector, "result": self.manifest}).encode()

    def test_prepares_the_exact_club_before_binding_and_returns_only_connector_credentials(self):
        def run(command, payload, cwd, timeout):
            if command[0] == "/usr/bin/docker":
                self.assertIn("clubunio-erp-pilot-dev", command)
                self.assertIn("--no-deps", command)
                self.assertEqual(REQUEST, authenticated_request(payload, b"k" * 32))
                return self.manifest
            self.assertEqual(["/usr/local/libexec/clubunio-erpnext-dev-bind"], command)
            self.assertEqual({"site_uuid": REQUEST["site_uuid"], "site": self.site}, json.loads(payload))
            return {"authorization_bearer": self.bearer}

        with patch("prepare_queued_site.private_file", side_effect=self.private_file), patch("prepare_queued_site.run", side_effect=run):
            self.assertEqual(
                {"manifest": self.manifest, **self.connector, "authorization_bearer": self.bearer},
                prepare(self.raw, Path("package"), Path("secrets")),
            )

    def test_refuses_other_site_and_does_not_call_identity_binder(self):
        manifest = dict(self.manifest, site_uuid="b1b21d2c-48e0-4dda-ac71-cac6bbbaaef1")
        with patch("prepare_queued_site.private_file", side_effect=self.private_file), patch("prepare_queued_site.run", return_value=manifest) as run:
            with self.assertRaisesRegex(ValueError, "does not match"):
                prepare(self.raw, Path("package"), Path("secrets"))
            run.assert_called_once()
