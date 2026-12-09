"""Offline checks for Stage source preservation and promotion gate failures."""
import hashlib
import ast
import importlib.util
import json
from pathlib import Path
import subprocess
import tempfile
import unittest
from types import SimpleNamespace

ROOT = Path(__file__).resolve().parents[1]

def load(name, path):
    spec = importlib.util.spec_from_file_location(name, ROOT / path)
    result = importlib.util.module_from_spec(spec);spec.loader.exec_module(result);return result

release = load('stage_release', 'tools/release-payment-sandbox-stage.py')
database = load('stage_database', 'deploy/payment-sandbox-stage-database.py')

class StagePromotionTests(unittest.TestCase):
    def test_patch_preserves_existing_routes_auth_and_crlf(self):
        source = b"<?php\r\n$keep='existing authentication';\r\n"
        patched = release.patch_shared('routes/clubunio-platform.php', source)
        self.assertTrue(patched.startswith(source));self.assertEqual(patched.count(b'\n'), patched.count(b'\r\n'))
        self.assertEqual(patched, release.patch_shared('routes/clubunio-platform.php', patched))
        self.assertIn(b'clubunio-platform-integrations.php', patched)

    def test_mobile_patch_adds_only_payment_metadata(self):
        source = b"<?php\n$unchanged='existing source';\nreturn [\n    'currency' => 'CHF', 'has_pdf' => (bool) $invoice->bexio_invoice_id];\n"
        patched = release.patch_shared('app/ClubUnio/Mobile/MobileController.php', source)
        self.assertIn(b"'payment' => app(", patched)
        self.assertIn(b"$unchanged='existing source';", patched)
        self.assertEqual(patched, release.patch_shared('app/ClubUnio/Mobile/MobileController.php', patched))

    def test_unrecognised_existing_mobile_source_requires_review(self):
        with self.assertRaises(AssertionError): release.patch_shared('app/ClubUnio/Mobile/MobileController.php', b'<?php // unrelated old shape')

    def test_compact_css_is_packaged_and_permitted_without_a_react_build(self):
        name = 'public/css/clubunio-integrations.css'
        self.assertIn(name, release.OWNED)
        tree = ast.parse((ROOT/'deploy/install-payment-sandbox-stage.py').read_text())
        checks = [node for node in ast.walk(tree) if isinstance(node, ast.Call) and isinstance(node.func, ast.Attribute)
                  and node.func.attr == 'startswith' and ast.unparse(node.func.value) == 'member.name'
                  and isinstance(node.args[0], ast.Tuple)]
        self.assertEqual(1, len(checks))
        prefixes = ast.literal_eval(checks[0].args[0])
        self.assertTrue(name.startswith(prefixes))
        self.assertFalse('.env'.startswith(prefixes))
        css = (ROOT/name).read_text(encoding='utf-8')
        self.assertIn('.cu-integrations', css)
        self.assertIn('var(--owner-border)', css)

    def test_new_public_assets_are_readable_and_existing_permissions_are_preserved(self):
        tree = ast.parse((ROOT/'deploy/install-payment-sandbox-stage.py').read_text())
        choices = [n.value for n in ast.walk(tree) if isinstance(n, ast.Assign)
                   and any(isinstance(t, ast.Name) and t.id == 'info' for t in n.targets)
                   and isinstance(n.value, ast.BoolOp) and isinstance(n.value.op, ast.Or)]
        self.assertEqual(1, len(choices))
        expression = compile(ast.Expression(choices[0]), '<installer-permissions>', 'eval')
        owner = SimpleNamespace(pw_uid=123, pw_gid=456)
        for name, mode in [('public/css/clubunio-integrations.css',0o644), ('public/js/clubunio-payment-routing.js',0o644),
                           ('app/ClubUnio/Integrations/Payments/PaymentEventInbox.php',0o640), ('config/clubunio-payment-sandbox.php',0o640)]:
            metadata = eval(expression, {}, {'name':name, 'entries':{name:None}, 'default_owner':owner})
            self.assertEqual(mode, metadata['mode'])
        prior = {'uid':999,'gid':888,'mode':0o640,'acl':'preserve-existing'}
        name = 'public/css/previous.css'
        self.assertIs(prior, eval(expression, {}, {'name':name, 'entries':{name:prior}, 'default_owner':owner}))

    def seed_gates(self, folder):
        database.HOME = folder
        manifest = {'target':'stage','root':release.STAGE_ROOT,'installable':True,'blocked':[], 'requires_stage_asset_build':False,'source_manifest_sha256':'a'*64}
        bodies = {'manifest.json':manifest,'stage-snapshot.json':{},'ddl.json':{},'dev-installed.json':{'ok':True,'target':'dev','qa':{'ok':True,'rollback':True,'count':50}},
                  'provider-e2e.json':{'ok':True,'target':'dev','mode':'sandbox','native_app_scheme_verified':True,'mobile_tests_passed':True,
                      'providers':{p:{case:True for case in ['success','decline','webhook','return_page_http_and_hint']} for p in ['stripe','sumup','saferpay']}},
                  'full-suite.json':{'ok':True,'isolated':True,'commit':'f'*40,'command':'python tools/pre-push-checks.py','source_manifest_sha256':'a'*64}}
        for name, body in bodies.items(): (folder/name).write_text(json.dumps(body))
        for name in ['payment-sandbox-stage.tar.gz','install.py','database.py','worker.py']:(folder/name).write_bytes(b'synthetic fixture')
        proof={'database':'clubunio_stage','restore_verified':True,'rollback_verified':True,'preserved_existing_acl':True,'ddl_json_sha256':hashlib.sha256((folder/'ddl.json').read_bytes()).hexdigest()}
        (folder/'backup-verified.json').write_text(json.dumps(proof));self.reseal(folder)

    def reseal(self, folder):
        artifacts=['manifest.json','stage-snapshot.json','ddl.json','payment-sandbox-stage.tar.gz','install.py','database.py','worker.py']
        receipts=['dev-installed.json','provider-e2e.json','full-suite.json','backup-verified.json']
        gates={'version':1,'target':'stage','root':release.STAGE_ROOT,'artifacts':{n:hashlib.sha256((folder/n).read_bytes()).hexdigest() for n in artifacts},'receipts':{n:hashlib.sha256((folder/n).read_bytes()).hexdigest() for n in receipts}}
        (folder/'promotion-gates.json').write_text(json.dumps(gates))

    def test_complete_pinned_evidence_is_accepted_without_database_access(self):
        with tempfile.TemporaryDirectory() as path:
            self.seed_gates(Path(path));manifest,_=database.promotion_gates();self.assertEqual('stage',manifest['target'])

    def test_changed_installer_rejected_after_sealing(self):
        with tempfile.TemporaryDirectory() as path:
            folder=Path(path);self.seed_gates(folder);(folder/'install.py').write_bytes(b'changed')
            with self.assertRaises(AssertionError):database.promotion_gates()

    def test_missing_provider_webhook_blocks_even_when_receipt_is_resealed(self):
        with tempfile.TemporaryDirectory() as path:
            folder=Path(path);self.seed_gates(folder);p=folder/'provider-e2e.json';body=json.loads(p.read_text());body['providers']['sumup']['webhook']=False;p.write_text(json.dumps(body));self.reseal(folder)
            with self.assertRaises(AssertionError):database.promotion_gates()

    def test_nonisolated_or_stale_full_suite_blocks_promotion(self):
        with tempfile.TemporaryDirectory() as path:
            folder=Path(path);self.seed_gates(folder);p=folder/'full-suite.json';body=json.loads(p.read_text());body['isolated']=False;p.write_text(json.dumps(body));self.reseal(folder)
            with self.assertRaises(AssertionError):database.promotion_gates()

    def test_full_native_grammar_is_additive_and_can_only_rollback_during_rehearsal(self):
        raw=subprocess.check_output(['php',str(ROOT/'tools/payment-sandbox-stage-migration-sql.php')],cwd=ROOT)
        with tempfile.TemporaryDirectory() as path:
            database.HOME=Path(path);(Path(path)/'ddl.json').write_bytes(raw)
            statement=database.ddl('clubunio_stage','userunio',False)
            self.assertEqual(8,statement.count('create table '));self.assertTrue(statement.endswith('ROLLBACK;\n'))
            self.assertNotIn('clubunio_dev',statement);self.assertNotIn('clubora',statement)
            for table in database.TABLES:
                self.assertIn('REVOKE ALL ON clubunio.'+table+' FROM clubunio_stage_app;',statement)
            for table in database.IMMUTABLE:
                self.assertIn('GRANT SELECT,INSERT ON clubunio.'+table+' TO clubunio_stage_app;',statement)
            payload=json.loads(raw);payload['sql'][0]='UPDATE clubunio.invoices SET active=false;';(Path(path)/'ddl.json').write_text(json.dumps(payload))
            with self.assertRaises(AssertionError):database.ddl('clubunio_stage','userunio')

if __name__=='__main__':unittest.main()
