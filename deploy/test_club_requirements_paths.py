"""Local pure path/flag/normalization tests. Never call main(), Git, PHP, SSH or an installer.

Written for parent review; not run as part of PREPARE-ONLY authoring.
"""

import importlib.util
import base64
import json
from pathlib import Path
import stat
import sys
import tempfile
from types import SimpleNamespace
import unittest
from unittest import mock


def module(name, filename):
    spec = importlib.util.spec_from_file_location(name, Path(__file__).with_name(filename))
    value = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(value)
    return value


prepare = module('requirements_prepare_tests', 'prepare-club-requirements.py')
deploy = module('requirements_deploy_tests', 'deploy-club-requirements.py')


class RequirementsPathsTest(unittest.TestCase):
    def test_representatives_cannot_be_enabled_with_an_explicit_tenant(self):
        flags = {'clubunio-role-mfa.enabled': False}
        for feature in prepare.FEATURES:
            flags[feature + '.enabled'], flags[feature + '.tenant_ids'] = False, []
        flags['clubunio-representatives.enabled'] = True
        flags['clubunio-representatives.tenant_ids'] = [71]
        for validator in (prepare.validate_flags, deploy.validate_flags):
            with self.assertRaises(RuntimeError):
                validator(flags)

    def native_mocks(self, state, directory=False):
        """In-memory POSIX/xattr model, no ownership or ACL changes on the test machine."""
        def chown(path, uid, gid, **kwargs):
            state['uid'], state['gid'] = uid, gid

        def chmod(path, mode, **kwargs):
            state['mode'] = mode

        def setxattr(path, name, value, **kwargs):
            state['xattrs'][name] = value

        def removexattr(path, name, **kwargs):
            del state['xattrs'][name]

        functions = {'chown': mock.Mock(side_effect=chown), 'chmod': mock.Mock(side_effect=chmod),
                     'listxattr': mock.Mock(side_effect=lambda *a, **k: list(state['xattrs'])),
                     'getxattr': mock.Mock(side_effect=lambda path, name, **k: state['xattrs'][name]),
                     'setxattr': mock.Mock(side_effect=setxattr), 'removexattr': mock.Mock(side_effect=removexattr)}
        path = SimpleNamespace(stat=lambda: SimpleNamespace(st_uid=state['uid'], st_gid=state['gid'],
                               st_mode=(stat.S_IFDIR if directory else stat.S_IFREG) | state['mode']))
        return path, functions

    def test_native_acl_backup_is_base64_and_restores_exact_owner_mode_acl(self):
        raw = b'\x02\x00\x00\x00synthetic-acl-bytes'
        state = {'uid': 17, 'gid': 29, 'mode': 0o654, 'xattrs': {deploy.ACCESS_ACL: raw}}
        path, functions = self.native_mocks(state)
        with mock.patch.object(deploy, 'no_links'), mock.patch.multiple(deploy.os, create=True, **functions):
            saved = json.loads(json.dumps(deploy.metadata(path)))
            self.assertEqual(base64.b64encode(raw).decode('ascii'), saved['acl_access_b64'])
            state.update(uid=0, gid=0, mode=0o600, xattrs={})
            deploy.restore_metadata(path, saved)
            self.assertEqual({'uid': 17, 'gid': 29, 'mode': 0o654, 'xattrs': {deploy.ACCESS_ACL: raw}}, state)
            functions['setxattr'].assert_called_once_with(path, deploy.ACCESS_ACL, raw, follow_symlinks=False)

    def test_no_acl_is_verified_and_inherited_temporary_acl_is_removed(self):
        state = {'uid': 0, 'gid': 0, 'mode': 0o600, 'xattrs': {deploy.ACCESS_ACL: b'inherited'}}
        path, functions = self.native_mocks(state)
        saved = {'uid': 41, 'gid': 52, 'mode': 0o640, 'acl_access_b64': None}
        with mock.patch.object(deploy, 'no_links'), mock.patch.multiple(deploy.os, create=True, **functions):
            deploy.restore_metadata(path, saved)
            self.assertEqual(saved, deploy.metadata(path))
            functions['removexattr'].assert_called_once_with(path, deploy.ACCESS_ACL, follow_symlinks=False)
            functions['getxattr'].assert_not_called()

    def test_unreadable_xattr_is_not_silently_treated_as_absent(self):
        state = {'uid': 0, 'gid': 0, 'mode': 0o600, 'xattrs': {deploy.ACCESS_ACL: b'synthetic'}}
        path, functions = self.native_mocks(state)
        with mock.patch.multiple(deploy.os, create=True, **functions):
            functions['listxattr'].side_effect = PermissionError('synthetic denied')
            with self.assertRaises(PermissionError):
                deploy.access_acl(path)
            functions['listxattr'].side_effect = lambda *a, **k: [deploy.ACCESS_ACL]
            functions['getxattr'].side_effect = PermissionError('synthetic denied')
            with self.assertRaises(PermissionError):
                deploy.access_acl(path)

    def test_native_restore_verification_mismatch_is_fatal(self):
        state = {'uid': 0, 'gid': 0, 'mode': 0o600, 'xattrs': {}}
        path, functions = self.native_mocks(state)
        functions['chmod'].side_effect = None  # Simulate a filesystem not applying the requested mode.
        with mock.patch.object(deploy, 'no_links'), mock.patch.multiple(deploy.os, create=True, **functions):
            with self.assertRaises(RuntimeError):
                deploy.restore_metadata(path, {'uid': 0, 'gid': 33, 'mode': 0o640, 'acl_access_b64': None})

    def test_new_files_and_directories_use_root_www_data_without_extra_acl(self):
        state = {'uid': 0, 'gid': 0, 'mode': 0o700,
                 'xattrs': {deploy.ACCESS_ACL: b'inherited', deploy.DEFAULT_ACL: b'inherited-default'}}
        path, functions = self.native_mocks(state, directory=True)
        group = SimpleNamespace(getgrnam=lambda name: SimpleNamespace(gr_gid=33))
        with mock.patch.dict(sys.modules, {'grp': group}), mock.patch.object(deploy, 'no_links'), mock.patch.multiple(deploy.os, create=True, **functions):
            self.assertEqual({'uid': 0, 'gid': 33, 'mode': 0o640, 'acl_access_b64': None}, deploy.new_metadata(0o640))
            deploy.initialize_new_directory(path)
            self.assertEqual({'uid': 0, 'gid': 33, 'mode': 0o750, 'xattrs': {}}, state)

    def test_backend_mobile_is_not_the_flutter_repository(self):
        name = 'app/ClubUnio/Mobile/TeamMaterialController.php'
        for validator in (prepare.runtime_path, deploy.runtime_path):
            self.assertEqual(name, validator(name))
            with self.assertRaises(RuntimeError):
                validator('mobile/lib/clubunio/mobile/team_material_page.dart')

    def test_traversal_aliases_private_sources_and_wrong_case_stay_closed(self):
        for name in ('app/../config/auth.php', 'app//ClubUnio/Foo.php', './app/Foo.php',
                     '/app/Foo.php', 'App/ClubUnio/Foo.php', 'app/Foo./Bar.php',
                     'app/.env.php', 'app/Foo\\Bar.php', 'app/vendor/Foo.php',
                     'tests/Feature/Foo.php', 'storage/app/Foo.php', 'config/secrets.php',
                     'database/clubunio/2026_11_30_020050_team_material.php'):
            for validator in (prepare.runtime_path, deploy.runtime_path):
                with self.subTest(name=name, validator=validator.__module__):
                    with self.assertRaises(RuntimeError):
                        validator(name)

    def test_normalized_task_hash_has_only_requested_transformations(self):
        source = b'<?php\r\n// instance variant retained\r\n$db="clubora.members";\r\n'
        expected = b'<?php\n// instance variant retained\n$db="clubunio.members";\n'
        self.assertEqual(expected, prepare.normalize(source))
        self.assertEqual(prepare.digest(expected), prepare.digest(prepare.normalize(source)))

    def test_mfa_cannot_be_enabled_even_in_an_explicit_flag_plan(self):
        flags = {'clubunio-role-mfa.enabled': False}
        for feature in prepare.FEATURES:
            flags[feature + '.enabled'], flags[feature + '.tenant_ids'] = False, []
        for validator in (prepare.validate_flags, deploy.validate_flags):
            validator(flags)
            with self.assertRaises(RuntimeError):
                validator(dict(flags, **{'clubunio-role-mfa.enabled': True}))

    def test_shared_storage_maintenance_is_canonical_and_hashable(self):
        with tempfile.TemporaryDirectory() as temp:
            base = Path(temp).resolve()
            release, shared = base / 'releases/fixed', base / 'shared/storage'
            release.mkdir(parents=True)
            (shared / 'framework').mkdir(parents=True)
            (release / 'storage').symlink_to(shared, target_is_directory=True)
            down = deploy.maintenance_path(release, shared)
            self.assertEqual(shared / 'framework/down', down)
            self.assertIsNone(deploy.sha(down))
            down.write_bytes(b'{"status":503}')
            self.assertEqual(prepare.digest(down.read_bytes()), deploy.sha(down))
            with self.assertRaises(RuntimeError):
                deploy.sha(release / 'storage/framework/down')

    def test_wrong_storage_target_and_nested_framework_link_are_refused(self):
        with tempfile.TemporaryDirectory() as temp:
            base = Path(temp).resolve()
            release, shared, wrong = base / 'release', base / 'shared/storage', base / 'wrong'
            release.mkdir()
            shared.mkdir(parents=True)
            wrong.mkdir()
            link = release / 'storage'
            link.symlink_to(wrong, target_is_directory=True)
            with self.assertRaises(RuntimeError):
                deploy.maintenance_path(release, shared)
            link.unlink()
            link.symlink_to(shared, target_is_directory=True)
            (shared / 'framework').symlink_to(wrong, target_is_directory=True)
            with self.assertRaises(RuntimeError):
                deploy.maintenance_path(release, shared)

    def test_existing_fallback_is_validated_without_reading_or_creating_keys(self):
        with tempfile.TemporaryDirectory() as temp:
            base = Path(temp).resolve()
            primary, fallback = base / 'absent.key', base / 'existing.key'
            fallback.touch()
            with mock.patch.object(deploy, 'private_file') as validate:
                self.assertEqual(fallback, deploy.encryption_key(primary, fallback))
                validate.assert_called_once_with(fallback)
            self.assertFalse(primary.exists())
            primary.touch()
            with mock.patch.object(deploy, 'private_file', side_effect=RuntimeError('unsafe primary')) as validate:
                with self.assertRaises(RuntimeError):
                    deploy.encryption_key(primary, fallback)
                validate.assert_called_once_with(primary)


if __name__ == '__main__':
    unittest.main()
