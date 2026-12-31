"""Meaningful stale/expiry checks, without network or real credentials."""
import json
from pathlib import Path
import tempfile
import unittest
import health


class HealthTests(unittest.TestCase):
    def test_renewal_stale_and_pending_are_detected(self):
        now = 1800000000
        with tempfile.TemporaryDirectory() as directory:
            base = Path(directory)
            (base / 'health.json').write_text(json.dumps({'checked_at': now, 'errors': [], 'pending': 0}))
            (base / 'token-metadata.json').write_text(json.dumps({'expires_at': 0, 'data_access_expires_at': now + 30 * 86400}))
            self.assertTrue(health.check(base, base, now)['healthy'])
            self.assertEqual(health.check(base, base, now)['renewal_days'], 30)
            (base / 'health.json').write_text(json.dumps({'checked_at': now - 901, 'errors': ['access_denied'], 'pending': 1}))
            (base / 'token-metadata.json').write_text(json.dumps({'expires_at': 0, 'data_access_expires_at': now - 1}))
            self.assertEqual(health.check(base, base, now)['errors'],
                ['access_denied', 'credential_expired', 'credential_renewal_due', 'pending_delivery', 'worker_stale'])


if __name__ == '__main__':
    unittest.main()
