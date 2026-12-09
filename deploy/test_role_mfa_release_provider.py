"""Offline security checks for the Stage/PROD provider probe; no network or accounts."""
import base64
import importlib.util
import json
from pathlib import Path
import time
import unittest

from cryptography.exceptions import InvalidSignature
from cryptography.hazmat.primitives import hashes
from cryptography.hazmat.primitives.asymmetric import padding, rsa

spec = importlib.util.spec_from_file_location('probe', Path(__file__).with_name('check-role-mfa-release-provider.py'))
probe = importlib.util.module_from_spec(spec)
spec.loader.exec_module(probe)


def encoded(value):
    return base64.urlsafe_b64encode(value).decode().rstrip('=')


class ProviderProbeTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.key = rsa.generate_private_key(public_exponent=65537, key_size=2048)
        numbers = cls.key.public_key().public_numbers()
        cls.keys = [{'kid': 'offline', 'kty': 'RSA',
                     'n': encoded(numbers.n.to_bytes(256, 'big')),
                     'e': encoded(numbers.e.to_bytes(3, 'big'))}]

    def token(self, **overrides):
        claims = {'iss': probe.ISSUER, 'sub': 'synthetic', 'nonce': 'expected',
                  'aud': 'clubunio-verein-stage', 'azp': 'clubunio-verein-stage',
                  'iat': int(time.time()), 'exp': int(time.time()) + 120,
                  'auth_time': int(time.time()), 'acr': 'clubunio-mobile-mfa'}
        claims.update(overrides)
        message = encoded(json.dumps({'alg': 'RS256', 'kid': 'offline'}).encode()) + '.' + encoded(json.dumps(claims).encode())
        return message + '.' + encoded(self.key.sign(message.encode(), padding.PKCS1v15(), hashes.SHA256()))

    def verify(self, token):
        return probe.verify_identity(token, self.keys, 'synthetic', 'expected', 'clubunio-verein-stage')

    def test_signed_valid_identity(self):
        self.assertEqual(self.verify(self.token())['acr'], 'clubunio-mobile-mfa')

    def test_wrong_nonce_rejected(self):
        with self.assertRaises(AssertionError):
            self.verify(self.token(nonce='other-session'))

    def test_wrong_audience_rejected(self):
        with self.assertRaises(AssertionError):
            self.verify(self.token(aud='clubunio-verein-prod'))

    def test_wrong_issuer_rejected(self):
        with self.assertRaises(AssertionError):
            self.verify(self.token(iss='https://example.invalid'))

    def test_expired_identity_rejected(self):
        with self.assertRaises(AssertionError):
            self.verify(self.token(exp=int(time.time()) - 1))

    def test_old_authentication_rejected(self):
        with self.assertRaises(AssertionError):
            self.verify(self.token(auth_time=int(time.time()) - 3600))

    def test_changed_payload_rejected(self):
        header, payload, signature = self.token().split('.')
        claims = json.loads(probe.decode64(payload))
        claims['acr'] = '1'
        with self.assertRaises(InvalidSignature):
            self.verify(header + '.' + encoded(json.dumps(claims).encode()) + '.' + signature)

    def test_totp_rfc6238_sha1_vectors(self):
        secret = base64.b32encode(b'12345678901234567890').decode()
        for timestamp, expected in [(59, '287082'), (1111111109, '081804'), (1111111111, '050471'),
                                    (1234567890, '005924'), (2000000000, '279037'), (20000000000, '353130')]:
            with self.subTest(timestamp=timestamp):
                self.assertEqual(probe.otp_code(secret, timestamp), expected)


if __name__ == '__main__':
    unittest.main()
