"""Exact identity-policy boundaries; never connects to an identity service."""
import copy
import importlib.util
from pathlib import Path
import unittest

spec = importlib.util.spec_from_file_location('identity_release', Path(__file__).with_name('keycloak-login-settings-release.py'))
release = importlib.util.module_from_spec(spec)
spec.loader.exec_module(release)


class IdentityPolicyTest(unittest.TestCase):
    def before(self):
        return {'settings': {'registration': False, 'verify_email': False, 'passkeys': False,
                'user_verification': 'required', 'discoverable': 'required'},
                'protected': {'credential': 'original-factors', 'user_role_mapping': 'original-rights',
                              'realm': 'other-flags', 'realm_attribute': 'other-policy'}}

    def candidate(self, before):
        after = copy.deepcopy(before)
        after['settings'].update(registration=True, verify_email=True, passkeys=True)
        return after

    def test_exact_settings_preserve_credentials_and_grants(self):
        before = self.before()
        release.validate(before, self.candidate(before))

    def test_missing_confirmation_or_passkey_switch_is_rejected(self):
        for field in ['registration', 'verify_email', 'passkeys']:
            before = self.before(); after = self.candidate(before)
            after['settings'][field] = False
            with self.assertRaisesRegex(RuntimeError, 'exact reviewed proposal'):
                release.validate(before, after)

    def test_user_or_other_client_policy_changes_are_rejected(self):
        for field in self.before()['protected']:
            before = self.before(); after = self.candidate(before)
            after['protected'][field] = 'unexpected-change'
            with self.assertRaisesRegex(RuntimeError, 'Unplanned'):
                release.validate(before, after)

    def test_passkeys_never_weaken_user_verification_or_discoverability(self):
        for field in ['user_verification', 'discoverable']:
            before = self.before(); before['settings'][field] = 'preferred'
            with self.assertRaisesRegex(RuntimeError, 'must remain required'):
                release.validate(before, self.candidate(before))


if __name__ == '__main__':
    unittest.main()
