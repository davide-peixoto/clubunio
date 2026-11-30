import importlib.util
from pathlib import Path
import tempfile
import unittest

spec = importlib.util.spec_from_file_location('worker', Path(__file__).with_name('protected-stage-deploy.py'))
worker = importlib.util.module_from_spec(spec)
spec.loader.exec_module(worker)


class GuardTests(unittest.TestCase):
    def test_only_application_paths(self):
        for name in ['app/Example.php', 'routes/api.php', 'lang/de/example.php', 'resources/views/example.blade.php']:
            self.assertTrue(worker.classify(name))

    def test_docs_do_not_change_runtime(self):
        for name in ['README.md', 'deploy/script.py', 'tests/Feature/Test.php', '.github/workflows/test.yml']:
            self.assertFalse(worker.classify(name))

    def test_migrations_dependencies_and_secrets_require_review(self):
        for name in ['database/migrations/new.php', 'deploy/change.sql', 'composer.lock', 'package.json', '.env', 'storage/private.php', '.git/config', 'artisan']:
            with self.assertRaises(RuntimeError):
                worker.classify(name)

    def test_traversal_denied(self):
        for name in ['../etc/passwd', '/etc/passwd', 'app/../.env', 'app\\file.php']:
            with self.assertRaises(RuntimeError):
                worker.classify(name)

    def test_crlf_text_only(self):
        self.assertEqual(worker.normalized(b'hello\r\n'), b'hello\n')
        self.assertEqual(worker.normalized(b'\xff\r\n'), b'\xff\r\n')

    def test_symlink_denied(self):
        original = worker.ROOT
        try:
            with tempfile.TemporaryDirectory() as tmp:
                worker.ROOT = Path(tmp)
                (worker.ROOT / 'app').symlink_to('/tmp', target_is_directory=True)
                with self.assertRaises(RuntimeError):
                    worker.target('app/file.php')
        finally:
            worker.ROOT = original


unittest.main()
