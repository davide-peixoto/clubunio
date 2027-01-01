"""Exercise archive recovery with synthetic data and isolated path roots."""
import contextlib
import io
import json
from pathlib import Path
import tarfile
import tempfile
import unittest
from cryptography.hazmat.primitives.ciphers.aead import AESGCM


class BackupTests(unittest.TestCase):
    def test_meta_credential_key_queue_and_website_recover_together(self):
        source = Path(__file__).with_name('website_backup.py').read_text()
        for include_meta, include_sales in [(False,False),(True,False),(True,True)]:
            with self.subTest(include_meta=include_meta, include_sales=include_sales), tempfile.TemporaryDirectory() as directory:
                root = Path(directory)
                for name in ['web', 'outbox', 'snapshots', 'erp']:
                    (root / name).mkdir(mode=0o700)
                (root / 'outbox/.lock').touch(mode=0o600)
                (root / 'web/worker.py').write_text('synthetic-website-worker')
                (root / 'erp/backup.key').write_bytes(b'B' * 32)
                if include_meta:
                    for name in ['meta', 'meta-state']:(root / name).mkdir(mode=0o700)
                    (root / 'meta-state/.lock').touch(mode=0o600)
                    (root / 'meta/credentials.json').write_text('{"synthetic":true}')
                    (root / 'meta/queue.key').write_bytes(b'Q' * 32)
                    (root / 'meta-state/synthetic.pending').write_bytes(b'encrypted-synthetic-payload')
                if include_sales:
                    for name in ['sales', 'sales-state']:(root / name).mkdir(mode=0o700)
                    (root / 'sales-state/.lock').touch(mode=0o600)
                    (root / 'sales/engine.py').write_text('synthetic-sales-runtime')
                    (root / 'sales/deploy-state.json').write_text('{"server_scripts_enabled":true}')
                rewritten = source
                for old, new in {'/opt/clubunio-website-crm': 'web',
                    '/var/lib/clubunio-website-crm': 'outbox', '/root/clubunio-backups/website-crm': 'snapshots',
                    '/root/clubunio-backups/erpnext-prod': 'erp', '/opt/clubunio-meta-leads': 'meta',
                    '/var/lib/clubunio-meta-leads': 'meta-state',
                    '/opt/clubunio-owner-sales': 'sales', '/var/lib/clubunio-owner-sales': 'sales-state'}.items():
                    rewritten = rewritten.replace(old, str(root / new))
                with contextlib.redirect_stdout(io.StringIO()):exec(compile(rewritten, 'website_backup.py', 'exec'), {})
                info = json.loads((root / 'snapshots/latest.json').read_text())
                encrypted = (root / 'snapshots' / info['file']).read_bytes()
                plain = AESGCM(b'B' * 32).decrypt(encrypted[:12], encrypted[12:], b'clubunio-website-crm-backup-v1')
                with tarfile.open(fileobj=io.BytesIO(plain), mode='r:gz') as archive:
                    self.assertEqual(archive.extractfile('runtime/worker.py').read(), b'synthetic-website-worker')
                    self.assertIn('outbox', archive.getnames())
                    self.assertEqual('meta-runtime' in archive.getnames(), include_meta)
                    self.assertEqual('owner-sales-runtime' in archive.getnames(), include_sales)
                    if include_sales:
                        self.assertEqual(archive.extractfile('owner-sales-runtime/engine.py').read(),b'synthetic-sales-runtime')
                    if include_meta:
                        self.assertEqual(archive.extractfile('meta-runtime/queue.key').read(), b'Q' * 32)
                        self.assertEqual(archive.extractfile('meta-runtime/credentials.json').read(), b'{"synthetic":true}')
                        self.assertEqual(archive.extractfile('meta-outbox/synthetic.pending').read(), b'encrypted-synthetic-payload')


if __name__ == '__main__':
    unittest.main()
