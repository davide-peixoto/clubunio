import copy
import importlib.util
from pathlib import Path
import unittest
from app_registration_native_variants import adapt_policy

spec = importlib.util.spec_from_file_location('app_policy',Path(__file__).with_name('keycloak-app-registration-policy-release.py'))
policy = importlib.util.module_from_spec(spec)
spec.loader.exec_module(policy)

class AppIdentityPolicyTest(unittest.TestCase):
    def before(self):
        return {'settings':{'registration':True,'verify_email':True,'reset_password':True,'passkeys':True,
                'user_verification':'required','discoverable':'required'},'protected':{'credentials':'original','roles':'original','clients':'original'}}

    def test_only_direct_registration_is_revoked(self):
        before=self.before();after=policy.candidate(before)
        policy.validate(before,after)
        self.assertFalse(after['settings']['registration'])
        self.assertTrue(before['settings']['registration'])

    def test_preservation_includes_credentials_roles_clients_and_other_settings(self):
        for key in ['credentials','roles','clients']:
            before=self.before();after=copy.deepcopy(policy.candidate(before));after['protected'][key]='changed'
            with self.assertRaises(RuntimeError):policy.validate(before,after)
        for key in ['verify_email','reset_password','passkeys']:
            before=self.before();after=copy.deepcopy(policy.candidate(before));after['settings'][key]=False
            with self.assertRaises(RuntimeError):policy.validate(before,after)

    def test_weaker_passkeys_are_rejected_even_if_they_existed_before(self):
        for key in ['user_verification','discoverable']:
            before=self.before();before['settings'][key]='preferred'
            with self.assertRaises(RuntimeError):policy.validate(before,policy.candidate(before))

    def test_native_pilot_exception_still_requires_adapter_and_configured_allowlist(self):
        allow=b"->whereIn('slug', config('clubunio-mobile.public_identity.tenant_slugs', []))"
        original=b"Tenant::whereKey($id)->where('slug', StageMobilePilot::TENANT)"+allow+b"; Tenant::where('slug', StageMobilePilot::TENANT)"+allow
        adapted=adapt_policy(original)
        self.assertEqual(2,adapted.count(b'!app(MobileKeycloakRegistration::class)->configured()'))
        self.assertEqual(2,adapted.count(allow))
        self.assertEqual(b'ordinary allowlist policy',adapt_policy(b'ordinary allowlist policy'))
        with self.assertRaises(AssertionError):adapt_policy(b'unknown StageMobilePilot::TENANT restriction')

if __name__=='__main__':unittest.main()
