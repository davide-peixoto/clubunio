"""Offline renderer and ownership-boundary checks for the dedicated sandbox timer."""
import importlib.util
import json
from pathlib import Path
import subprocess
import tempfile
from types import SimpleNamespace
import unittest
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location('sandbox_worker', ROOT/'deploy/payment-sandbox-worker.py')
worker = importlib.util.module_from_spec(spec);spec.loader.exec_module(worker)

class SandboxWorkerTests(unittest.TestCase):
    def units(self, target):
        root = '/var/www/svs-laravel/releases/test-release' if target=='dev' else worker.TARGETS['stage']['root']
        return worker.render(target, root, worker.TARGETS[target]['storage'], root+'/bootstrap/cache')

    def test_renderer_bounds_worker_and_limits_writes_to_runtime(self):
        for target,user in [('dev','www-data'),('stage','clubunio-stage')]:
            units=self.units(target);service=units['clubunio-payment-sandbox-'+target+'.service'].decode();timer=units['clubunio-payment-sandbox-'+target+'.timer'].decode()
            self.assertIn('User='+user,service);self.assertIn('--limit=1',service);self.assertIn('TimeoutStartSec=240',service)
            self.assertIn('ProtectSystem=strict',service);self.assertIn('ProtectHome=read-only',service);self.assertIn('Wants=network-online.target',service)
            self.assertEqual(1,service.count('ReadWritePaths='));self.assertIn('OnBootSec=30s',timer);self.assertIn('OnUnitActiveSec=10s',timer);self.assertIn('AccuracySec=1s',timer)
            self.assertIn('ExecStartPre=',service);self.assertIn('$$root',service);self.assertNotIn('clubunio_prod',service)

    def test_production_and_foreign_storage_paths_are_rejected(self):
        with self.assertRaises(AssertionError):worker.render('prod','/prod','/prod/storage','/prod/bootstrap/cache')
        with self.assertRaises(AssertionError):worker.render('stage',worker.TARGETS['stage']['root'],'/home/runcloud/webapps/ClubUnioProd/storage',worker.TARGETS['stage']['root']+'/bootstrap/cache')
        with self.assertRaises(AssertionError):worker.render('dev','/var/www/svs-laravel/releases/a\nExecStart=bad',worker.TARGETS['dev']['storage'],'/tmp/cache')

    def test_inline_gate_has_valid_php_syntax_and_requires_exact_scope(self):
        for target in ['dev','stage']:
            code=worker.gate_code(target)
            self.assertIn(worker.TARGETS[target]['host'],code);self.assertIn(worker.TARGETS[target]['url'],code)
            self.assertIn(worker.TARGETS[target]['database']+'_app',code);self.assertIn("environment('local','testing')",code)
            with tempfile.TemporaryDirectory() as folder:
                path=Path(folder)/'gate.php';path.write_text('<?php '+code)
                result=subprocess.run(['php','-l',str(path)],capture_output=True)
                self.assertEqual(0,result.returncode,result.stderr.decode())

    def test_unmanaged_existing_unit_is_never_overwritten(self):
        with tempfile.TemporaryDirectory() as folder,patch.object(worker,'UNIT_DIR',Path(folder)):
            name=next(iter(self.units('dev')));(Path(folder)/name).write_text('[Service]\nExecStart=/existing/job\n')
            with self.assertRaises(AssertionError):worker.before_units('dev',self.units('dev'))
            self.assertIn('/existing/job',(Path(folder)/name).read_text())

    def test_vendor_unit_name_collision_is_rejected(self):
        with tempfile.TemporaryDirectory() as folder,patch.object(worker,'UNIT_DIR',Path(folder)),patch.object(worker,'run',return_value=SimpleNamespace(stdout=b'/usr/lib/systemd/system/other.service\n',returncode=0)):
            with self.assertRaises(AssertionError):worker.before_units('dev',self.units('dev'))

    def test_rollback_removes_only_new_owned_units_and_preserves_other_jobs(self):
        with tempfile.TemporaryDirectory() as folder:
            root=Path(folder);units=root/'units';units.mkdir();home=root/'receipt';home.mkdir()
            own='clubunio-payment-sandbox-dev.service';timer='clubunio-payment-sandbox-dev.timer'
            (units/own).write_text(worker.marker('dev')+'\n[Service]\n');(units/timer).write_text(worker.marker('dev')+'\n[Timer]\n');(units/'erpnext.service').write_text('unrelated existing job')
            (home/'before.json').write_text(json.dumps({'units':{own:None,timer:None},'timer_active':False,'timer_enabled':False}))
            with patch.object(worker,'UNIT_DIR',units),patch.object(worker,'run',return_value=SimpleNamespace(stdout=b'',returncode=0)):
                worker.rollback('dev',home)
            self.assertFalse((units/own).exists());self.assertFalse((units/timer).exists());self.assertEqual('unrelated existing job',(units/'erpnext.service').read_text())
            self.assertTrue(json.loads((home/'rolled-back.json').read_text())['only_owned_units_changed'])

if __name__=='__main__':unittest.main()
