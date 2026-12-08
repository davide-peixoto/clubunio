"""Release boundaries, failure cases and activation ordering; no server access."""
import copy
import importlib.util
import json
import os
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

spec = importlib.util.spec_from_file_location('gate', Path(__file__).with_name('prod-release-svs-gate.py'))
gate = importlib.util.module_from_spec(spec)
spec.loader.exec_module(gate)


class ReleaseGateTest(unittest.TestCase):
    def shape(self):
        return {'columns': [{'table_name': 'expenses', 'column_name': 'amount', 'data_type': 'numeric', 'numeric_precision': 18}], 'migrations': ['original'], 'constraints': [], 'indexes': [], 'triggers': [], 'functions': []}

    def test_additive_release_keeps_legacy_columns(self):
        before = self.shape()
        after = copy.deepcopy(before)
        after['columns'].append({'table_name': 'members', 'column_name': 'native_choice'})
        after['migrations'].append('add_native_choice')
        gate.compatible(before, after)
        self.assertNotEqual(gate.contract(before), gate.contract(after))

    def test_precision_change_requires_separate_review(self):
        before = self.shape()
        after = copy.deepcopy(before)
        after['columns'][0]['numeric_precision'] = 24
        with self.assertRaisesRegex(RuntimeError, 'separate importer review'):
            gate.compatible(before, after)

    def test_pg_restore_array_deparsing_has_one_exact_canonical_form(self):
        before = "CHECK (kind = ANY ((ARRAY['member'::character varying, 'office'::character varying])::text[]))"
        after = "CHECK (kind = ANY (ARRAY[('member'::character varying)::text, ('office'::character varying)::text]))"
        self.assertEqual(gate.canonical_constraint(before), after)
        self.assertEqual(gate.canonical_constraint(after), after)
        changed = after.replace('office', 'admin')
        self.assertNotEqual(gate.canonical_constraint(before), gate.canonical_constraint(changed))
        nonliteral = 'CHECK (kind = ANY ((ARRAY[dynamic_value] )::text[]))'
        self.assertEqual(gate.canonical_constraint(nonliteral), nonliteral)

    def test_removed_column_or_migration_rejected(self):
        for key in ['columns', 'migrations']:
            after = self.shape()
            after[key] = []
            with self.assertRaises(RuntimeError):
                gate.compatible(self.shape(), after)

    def test_constraint_trigger_and_index_changes_are_part_of_review_hash(self):
        before = self.shape()
        for key in ['constraints', 'triggers', 'indexes', 'functions']:
            after = copy.deepcopy(before)
            after[key] = [{'definition': 'unexpected'}]
            self.assertNotEqual(gate.digest(before), gate.digest(after))

    def test_local_billing_and_permissions_must_survive(self):
        before = {'members': {'[42]': 'local-billing-hash'}, 'member_representatives': 'rights-hash'}
        gate.preserved(before, {'members': {'[42]': 'local-billing-hash', '[43]': 'new-member-default'}, 'member_representatives': 'rights-hash'})
        for after in [{'members': {'[42]': 'overwritten'}, 'member_representatives': 'rights-hash'}, {'members': {'[42]': 'local-billing-hash'}, 'member_representatives': 'activated'}]:
            with self.assertRaises(RuntimeError):
                gate.preserved(before, after)

    def test_only_explicitly_verified_new_audit_memberships_are_accepted(self):
        before={'tenant_audit_actors':{'[12,2]':'unchanged'}}
        after={'tenant_audit_actors':{'[12,2]':'unchanged','[12,99]':'new'}}
        with self.assertRaisesRegex(RuntimeError,'Unexpected native audit'):
            gate.preserved(before,after)
        gate.preserved(before,after,{'[12,99]'})
        for bad in [{'tenant_audit_actors':{'[12,2]':'changed','[12,99]':'new'}}, {'tenant_audit_actors':{'[12,99]':'new'}}]:
            with self.assertRaises(RuntimeError):gate.preserved(before,bad,{'[12,99]'})
        with self.assertRaises(RuntimeError):gate.preserved(before,after,{'[12,98]'})

    def test_notifications_cannot_be_enqueued(self):
        with self.assertRaisesRegex(RuntimeError, 'Native data changed'):
            gate.preserved({'notifications': 'empty'}, {'notifications': 'new-message'})

    def test_live_and_other_db_names_are_not_rehearsal_targets(self):
        for db in ['clubunio_prod', 'clubunio_stage', 'clubunio_dev', 'postgres', 'clubunio_svs_rehearsal_bad;drop']:
            with self.assertRaises(RuntimeError):
                gate.database(db)
        gate.database('clubunio_svs_rehearsal_1234abcd')

    def test_unsealed_command_and_expired_ticket_rejected(self):
        with tempfile.TemporaryDirectory() as d:
            ticket = Path(d) / 'ticket.json'
            ticket.write_text(json.dumps({'phase': 'deploy', 'expires_at': 0}))
            with patch.object(gate, 'private', side_effect=Path):
                with self.assertRaisesRegex(RuntimeError, 'expired'):
                    gate.authorize(ticket, ['/usr/bin/python3', '/root/unknown.py'])
            ticket.write_text(json.dumps({'phase': 'deploy', 'expires_at': 1e20, 'commands': []}))
            with patch.object(gate, 'private', side_effect=Path):
                with self.assertRaisesRegex(RuntimeError, 'not in tested release'):
                    gate.authorize(ticket, ['/usr/bin/python3', '/root/unknown.py'])

    def plan_fixture(self, directory):
        root = Path(directory)
        (root / 'runtime-files.json').write_text(json.dumps({'history.php': 'a' * 64}))
        copy_sql = root / 'copy.sql'
        live_sql = root / 'live.sql'
        copy_sql.write_text("DO $$ BEGIN IF current_database()<>'" + gate.TOKEN + "' THEN RAISE EXCEPTION 'wrong DB'; END IF; END $$;")
        live_sql.write_text(copy_sql.read_text().replace(gate.TOKEN, 'clubunio_prod'))
        plan = {'version': 1, 'release_id': 'b' * 32, 'source_commit': 'c' * 40, 'gate_sha256': gate.sha(Path(gate.__file__)), 'target': 'clubunio_prod', 'direction': 'phpmaker_prod_to_clubunio_prod', 'snapshot_dir': '/root/clubunio-svs-production/runs/' + 'd' * 32 + '/source', 'artifacts': {str(copy_sql): gate.sha(copy_sql), str(live_sql): gate.sha(live_sql)}, 'migration_sql': str(copy_sql), 'migration_live_sql': str(live_sql), 'expected_runtime': {'history.php': 'e' * 64}, 'expected_schema_sha256': 'f' * 64, 'commands': []}
        path = root / 'plan.json'
        path.write_text(json.dumps(plan))
        return root, plan, path

    def test_copy_ddl_cannot_differ_from_deployed_ddl(self):
        with tempfile.TemporaryDirectory() as d:
            root, plan, path = self.plan_fixture(d)
            with patch.object(gate, 'ROOT', root), patch.object(gate, 'private', side_effect=Path), patch.object(gate, 'freshness', return_value='fresh'):
                gate.load_plan(path)
                copy_sql = Path(plan['migration_sql'])
                copy_sql.write_text(copy_sql.read_text() + '\nCREATE TABLE untested(x int);')
                plan['artifacts'][str(copy_sql)] = gate.sha(copy_sql)
                path.write_text(json.dumps(plan))
                with self.assertRaisesRegex(RuntimeError, 'Copy DDL differs'):
                    gate.load_plan(path)

    def test_importer_override_requires_existing_allowlisted_sealed_file(self):
        with tempfile.TemporaryDirectory() as d:
            root, plan, path = self.plan_fixture(d)
            relative='app/ClubUnio/Services/SvsDeltaImporter.php'
            original=root/'code'/relative
            original.parent.mkdir(parents=True)
            original.write_text('approved original')
            (root/'release-files.json').write_text(json.dumps({relative:gate.sha(original)}))
            candidate=root/'candidate.php';candidate.write_text('reviewed candidate')
            plan['artifacts'][str(candidate)]=gate.sha(candidate)
            plan['importer_overrides']={relative:str(candidate)}
            with patch.object(gate,'ROOT',root),patch.object(gate,'private',side_effect=Path),patch.object(gate,'freshness',return_value='fresh'):
                path.write_text(json.dumps(plan));gate.load_plan(path)
                original.write_text('unreviewed live edit')
                with self.assertRaisesRegex(RuntimeError,'starting file differs'):gate.load_plan(path)
                plan['importer_overrides']={'deploy/svs-import-mapping-v2.json':str(candidate)}
                path.write_text(json.dumps(plan))
                with self.assertRaisesRegex(RuntimeError,'allowed-path review'):gate.load_plan(path)
                plan['importer_overrides']={relative:str(root/'unsealed.php')}
                path.write_text(json.dumps(plan))
                with self.assertRaisesRegex(RuntimeError,'sealed existing'):gate.load_plan(path)

    def test_modified_artifact_and_incomplete_runtime_manifest_are_rejected(self):
        with tempfile.TemporaryDirectory() as d:
            root, plan, path = self.plan_fixture(d)
            with patch.object(gate, 'ROOT', root), patch.object(gate, 'private', side_effect=Path), patch.object(gate, 'freshness', return_value='fresh'):
                live_sql = Path(plan['migration_live_sql'])
                original = live_sql.read_bytes()
                live_sql.write_text('changed')
                with self.assertRaisesRegex(RuntimeError, 'artifact changed'):
                    gate.load_plan(path)
                live_sql.write_bytes(original)
                plan['expected_runtime'] = {}
                path.write_text(json.dumps(plan))
                with self.assertRaisesRegex(RuntimeError, 'runtime manifest required'):
                    gate.load_plan(path)

    def test_activation_checks_actual_runtime_before_changing_contract(self):
        with tempfile.TemporaryDirectory() as d:
            root = Path(d)
            old = root / 'live-enabled.json'
            old.write_text('{"old": true}')
            p = {'expected_schema_sha256': gate.digest(self.shape()), 'expected_runtime': {'missing.php': 'bad'}}
            with patch.object(gate, 'ROOT', root), patch.object(gate, 'APP', root), patch.object(gate, 'baseline', return_value={'ledger': '3'}), patch.object(gate, 'schema', return_value=self.shape()):
                with self.assertRaises(FileNotFoundError):
                    gate.activate(p, root, {'ledger': '3'})
            self.assertEqual(old.read_text(), '{"old": true}')

    def test_stale_ledger_cannot_enable_release(self):
        with patch.object(gate, 'baseline', return_value={'ledger': '4'}):
            with self.assertRaisesRegex(RuntimeError, 'ledger changed'):
                gate.activate({}, Path('.'), {'ledger': '3'})

    def test_deployed_schema_must_exactly_match_copy(self):
        with patch.object(gate, 'baseline', return_value={}), patch.object(gate, 'schema', return_value=self.shape()):
            with self.assertRaisesRegex(RuntimeError, 'Deployed schema differs'):
                gate.activate({'expected_schema_sha256': '0' * 64}, Path('.'), {})

    def test_atomic_activation_pins_only_tested_contract_and_runtime(self):
        with tempfile.TemporaryDirectory() as d:
            root = Path(d) / 'importer'
            home = Path(d) / 'proof'
            app = Path(d) / 'app'
            (root / 'code/deploy').mkdir(parents=True)
            home.mkdir()
            app.mkdir()
            target = root / 'code' / gate.CONTRACT
            target.write_text('{"old": true}')
            relative='app/ClubUnio/Services/SvsDeltaImporter.php'
            importer=root/'code'/relative
            importer.parent.mkdir(parents=True)
            importer.write_text('approved importer before')
            candidate=home/'candidate.php'
            candidate.write_text('copy-tested importer after')
            (app / 'history.php').write_text('reviewed-runtime')
            gate.write(root / 'release-files.json', {gate.CONTRACT: gate.sha(target),relative:gate.sha(importer)})
            gate.write(root / 'runtime-files.json', {'history.php': 'previous'})
            gate.write(root / 'live-enabled.json', {'direction': 'phpmaker_prod_to_clubunio_prod'})
            wanted = gate.contract(self.shape())
            gate.write(home / 'target-contract.json', wanted)
            gate.write(home / 'proof.json', {'status': 'passed'})
            p = {'source_commit': 'a' * 40, 'expected_schema_sha256': gate.digest(self.shape()), 'expected_runtime': {'history.php': gate.sha(app / 'history.php')}, 'artifacts': {str(candidate):gate.sha(candidate)},'importer_overrides':{relative:str(candidate)}}
            with patch.object(gate, 'ROOT', root), patch.object(gate, 'APP', app), patch.object(gate, 'baseline', return_value={}), patch.object(gate, 'schema', return_value=self.shape()),patch.object(gate,'private',side_effect=Path):
                gate.activate(p, home, {})
            self.assertEqual(json.loads(target.read_text()), wanted)
            enabled = json.loads((root / 'live-enabled.json').read_text())
            self.assertEqual(enabled['release_sha256'], gate.sha(root / 'release-files.json'))
            self.assertEqual(enabled['direction'], 'phpmaker_prod_to_clubunio_prod')
            self.assertTrue((home / 'target-contract.before.json').exists())
            self.assertEqual(importer.read_text(),'copy-tested importer after')
            self.assertEqual(json.loads((root/'release-files.json').read_text())[relative],gate.sha(candidate))
            self.assertEqual((home/'importer-before'/relative).read_text(),'approved importer before')


if __name__ == '__main__':
    unittest.main()
