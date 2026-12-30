"""Offline compatibility checks for the two ERP operators across Frappe 16.69."""
import importlib.util
import sys
import unittest
from pathlib import Path
from types import ModuleType, SimpleNamespace
from unittest.mock import Mock, patch

ROOT = Path(__file__).resolve().parents[1]


def module(name, filename):
    spec = importlib.util.spec_from_file_location(name, ROOT / filename)
    result = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(result)
    return result


permissions = module("erp_permissions", "deploy/erp-master/permissions.py")
owner = module("erp_owner", "deploy/erpnext-prod/owner-support/configure.py")


class SecretCompatibility(unittest.TestCase):
    def setUp(self):
        self.record = SimpleNamespace(name="fixture", api_key="fixture-id", get_password=Mock(return_value="fixture-value"))
        self.saved = dict(api_key="fixture-id", api_secret="fixture-value")
        self.api = SimpleNamespace()
        utils = ModuleType("frappe.utils")
        utils.password = self.api
        modules = patch.dict(sys.modules, {"frappe.utils": utils})
        modules.start()
        self.addCleanup(modules.stop)

    def test_legacy_encrypted(self):
        self.assertTrue(permissions.matches_api_secret(self.record, "fixture-value"))
        self.assertFalse(permissions.matches_api_secret(self.record, "wrong"))
        self.assertEqual(owner.existing_secret(self.record, None), "fixture-value")

    def test_current_valid(self):
        self.api.check_api_secret = Mock(return_value=True)
        self.assertTrue(permissions.matches_api_secret(self.record, "fixture-value"))
        self.assertEqual(owner.existing_secret(self.record, self.saved), "fixture-value")
        self.api.check_api_secret.assert_called_with("fixture", "fixture-value")
        self.record.get_password.assert_not_called()

    def test_no_readback_on_bad_or_missing_input(self):
        self.api.check_api_secret = Mock(return_value=False)
        self.assertFalse(permissions.matches_api_secret(self.record, "fixture-value"))
        for supplied in (None, {}, dict(self.saved, api_key="other"), dict(self.saved, api_secret=""), self.saved):
            with self.subTest(supplied=bool(supplied)), self.assertRaises(ValueError):
                owner.existing_secret(self.record, supplied)
        self.api.check_api_secret.assert_called_with("fixture", "fixture-value")
        self.assertEqual(self.api.check_api_secret.call_count, 2)
        self.record.get_password.assert_not_called()

    def test_no_fallback_after_verifier_failure(self):
        self.api.check_api_secret = Mock(side_effect=RuntimeError)
        with self.assertRaises(RuntimeError):
            permissions.matches_api_secret(self.record, "fixture-value")
        with self.assertRaises(RuntimeError):
            owner.existing_secret(self.record, self.saved)
        self.record.get_password.assert_not_called()


if __name__ == "__main__":
    unittest.main()
