"""Offline tests: no SSH, database, secrets or live imports."""
import importlib.util
from pathlib import Path
import unittest

ROOT = Path(__file__).resolve().parents[2]
spec = importlib.util.spec_from_file_location('billing_activation', ROOT / 'deploy/activate-representative-billing-dev.py')
activation = importlib.util.module_from_spec(spec)
spec.loader.exec_module(activation)


class ActivationEnvironmentTest(unittest.TestCase):
    def test_only_two_owned_lines_change_and_other_bytes_stay_exact(self):
        before = (b'APP_NAME="Synthetic Club"\r\nUNCHANGED=synthetic\r\n'
                  b'CLUBUNIO_REPRESENTATIVES_ENABLED=false\r\n'
                  b'CLUBUNIO_REPRESENTATIVES_TENANT_IDS=\r\n'
                  b'CLUBUNIO_ROLE_MFA_ENABLED=false\r\n')
        after = activation.env_candidate(before)
        self.assertEqual(before.split(b'CLUBUNIO_REPRESENTATIVES_ENABLED')[0],
                         after.split(b'CLUBUNIO_REPRESENTATIVES_ENABLED')[0])
        self.assertTrue(after.endswith(b'CLUBUNIO_ROLE_MFA_ENABLED=false\r\n'))
        self.assertIn(b'CLUBUNIO_REPRESENTATIVES_ENABLED=true\n', after)
        self.assertIn(b'CLUBUNIO_REPRESENTATIVES_TENANT_IDS=4\n', after)

    def test_duplicate_owned_key_is_refused(self):
        with self.assertRaisesRegex(RuntimeError, 'Exactly one'):
            activation.env_candidate(b'CLUBUNIO_REPRESENTATIVES_ENABLED=false\n'
                                     b'CLUBUNIO_REPRESENTATIVES_ENABLED=false\n'
                                     b'CLUBUNIO_REPRESENTATIVES_TENANT_IDS=\n')

    def test_missing_owned_key_is_refused_without_inference(self):
        with self.assertRaisesRegex(RuntimeError, 'Exactly one'):
            activation.env_candidate(b'CLUBUNIO_REPRESENTATIVES_ENABLED=false\n')

    def test_exported_flags_are_supported_without_editing_other_exports(self):
        before = (b'export APP_NAME=Example\n'
                  b' export CLUBUNIO_REPRESENTATIVES_ENABLED = false\n'
                  b'export CLUBUNIO_REPRESENTATIVES_TENANT_IDS=\n')
        self.assertEqual(activation.env_candidate(before), b'export APP_NAME=Example\n'
                         b'CLUBUNIO_REPRESENTATIVES_ENABLED=true\n'
                         b'CLUBUNIO_REPRESENTATIVES_TENANT_IDS=4\n')


if __name__ == '__main__':
    unittest.main()
