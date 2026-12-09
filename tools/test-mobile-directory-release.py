"""Exercise the real release merge boundary against native-only changes and conflicts."""
import json
from pathlib import Path
import runpy
import tempfile
import subprocess
import unittest

MODULE = runpy.run_path(str(Path(__file__).with_name('release-mobile-directory.py')))
merge = MODULE['merge_source']


class NativePackageTest(unittest.TestCase):
    def test_copy_bootstrap_cannot_restore_the_live_connection_from_provider_config(self):
        owner = runpy.run_path(str(Path(__file__).resolve().parents[1]/'deploy/mobile-directory-source-20261207.py'))
        with tempfile.TemporaryDirectory() as directory:
            config = Path(directory)/'config.php'
            config.write_text("<?php return ['database'=>['connections'=>['clubunio'=>['driver'=>'pgsql','database'=>'live','username'=>'live_role','password'=>'live-secret','read'=>['database'=>'live'],'write'=>['database'=>'live'],'url'=>'postgres://live']]],'clubunio'=>['connection'=>['database'=>'live-provider','username'=>'live_role','password'=>'provider-secret']]];", encoding='utf-8')
            values = dict(database='clubunio_mobile_directory_123456abcdef', user='copy_role', password='copy-only', root=directory)
            subprocess.run(['php', '-r', owner['COPY_CONFIG_PATCH'], str(config)], input=json.dumps(values).encode(), check=True, capture_output=True)
            result = json.loads(subprocess.check_output(['php', '-r', '$c=require $argv[1];echo json_encode($c);', str(config)]))
            connection = result['database']['connections']['clubunio']
            self.assertEqual(result['clubunio']['connection'], connection)
            self.assertEqual(connection['database'], values['database'])
            self.assertEqual(connection['username'], 'copy_role')
            self.assertFalse(set(connection) & {'url', 'read', 'write'})
            self.assertNotIn('live-secret', config.read_text(encoding='utf-8'))
            self.assertNotIn('provider-secret', config.read_text(encoding='utf-8'))

    def test_three_way_preserves_native_only_changes(self):
        base = b'<?php\n$schema="clubunio";\n$old=1;\n\n$flag=false;\n'
        native = base.replace(b'$old=1;', b'$old=2;')
        feature = base.replace(b'$flag=false;', b'$flag=true;')
        self.assertEqual(merge('app/ClubUnio/Mobile/MobileTeamsData.php', native, base, feature),
                         native.replace(b'$flag=false;', b'$flag=true;'))

    def test_conflicting_live_change_stops_instead_of_overwriting(self):
        with tempfile.TemporaryDirectory() as directory:
            old_work = merge.__globals__['WORK']
            merge.__globals__['WORK'] = Path(directory)
            try:
                with self.assertRaisesRegex(RuntimeError, 'Native three-way conflict'):
                    merge('app/ClubUnio/Mobile/MobileTeamsData.php', b'flag=native\n', b'flag=old\n', b'flag=new\n')
            finally:
                merge.__globals__['WORK'] = old_work

    def test_new_file_cannot_replace_unknown_existing_source(self):
        with self.assertRaisesRegex(AssertionError, 'Unexpected existing new source'):
            merge('app/ClubUnio/Resources/TeamOrderAction.php', b'unknown', None, b'new')
        self.assertEqual(merge('app/ClubUnio/Resources/TeamOrderAction.php', None, None, b'new'), b'new')
        self.assertEqual(merge('app/ClubUnio/Resources/TeamOrderAction.php', b'new', None, b'new'), b'new')

    def test_catalog_merge_only_adds_reviewed_delta(self):
        result = merge('lang/de.json', b'{"existing":"native","native-only":"keep"}',
                       b'{"existing":"old"}', b'{"existing":"old","new":"label"}')
        self.assertEqual(json.loads(result), {'existing': 'native', 'native-only': 'keep', 'new': 'label'})

    def test_conflicting_catalog_value_stops(self):
        with self.assertRaisesRegex(AssertionError, 'Native translation conflict'):
            merge('lang/en.json', b'{"label":"native"}', b'{"label":"old"}', b'{"label":"feature"}')


if __name__ == '__main__':
    unittest.main()
