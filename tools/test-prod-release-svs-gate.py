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
    def test_erp_between_roundtrip_preserves_bounds_and_every_role(self):
        flat = ("CHECK (((cardinality(modules) >= 1) AND (cardinality(modules) <= 11) AND "
                "(array_ndims(modules) = 1) AND (modules <@ ARRAY['office'::text, 'bookkeeper'::text, "
                "'admin'::text, 'sales'::text, 'purchase'::text, 'stock'::text, 'projects'::text, "
                "'manufacturing'::text, 'quality'::text, 'assets'::text, 'erp_admin'::text])))")
        nested = flat.replace('CHECK (((', 'CHECK ((((').replace('11) AND', '11)) AND')
        self.assertEqual(gate.canonical_constraint(flat), nested)
        self.assertEqual(gate.canonical_constraint(nested), nested)
        for old, new in [('11', '12'), ('>= 1', '> 1'), ('erp_admin', 'root'), ('AND', 'OR'), ('<@', '@>')]:
            altered = flat.replace(old, new)
            self.assertEqual(gate.canonical_constraint(altered), altered)
            self.assertNotEqual(gate.canonical_constraint(altered), nested)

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
        with self.assertRaisesRegex(RuntimeError, 'separate migration review'):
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

    def test_native_rows_include_all_original_columns_and_exclude_new_columns(self):
        original = self.shape()
        original['columns'].extend([
            {'table_name': 'members', 'column_name': 'billing_recipient'},
            {'table_name': 'members', 'column_name': 'name'},
            {'table_name': 'migrations', 'column_name': 'migration'},
        ])
        tables = [{'tablename': table} for table in ['expenses', 'members', 'migrations']]
        report = [{'name': n, 'count': 1, 'hash': 'row-fingerprint'} for n in ['expenses', 'members']]
        with patch.object(gate, 'rows', side_effect=[tables, report]) as rows:
            output = gate.native_snapshot('clubunio_svs_rehearsal_abc01234', original, Path('.'))
        self.assertEqual(output, {'expenses': [1, 'row-fingerprint'], 'members': [1, 'row-fingerprint']})
        self.assertIn('select "billing_recipient","name" from clubunio."members"', rows.call_args.args[1])
        with self.assertRaisesRegex(RuntimeError, 'scope'):
            gate.native_snapshot('clubunio_prod', original, Path('.'))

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
        (root / gate.STATE).write_text(json.dumps({'runtime': {'history.php': 'a' * 64}}))
        copy_sql = root / 'copy.sql'
        live_sql = root / 'live.sql'
        copy_sql.write_text("DO $$ BEGIN IF current_database()<>'" + gate.TOKEN + "' THEN RAISE EXCEPTION 'wrong DB'; END IF; END $$;")
        live_sql.write_text(copy_sql.read_text().replace(gate.TOKEN, 'clubunio_prod'))
        plan = {'version': 2, 'release_id': 'b' * 32, 'source_commit': 'c' * 40, 'gate_sha256': gate.sha(Path(gate.__file__)), 'target': 'clubunio_prod', 'artifacts': {str(copy_sql): gate.sha(copy_sql), str(live_sql): gate.sha(live_sql)}, 'migration_sql': str(copy_sql), 'migration_live_sql': str(live_sql), 'expected_runtime': {'history.php': 'e' * 64}, 'expected_schema_sha256': 'f' * 64, 'commands': []}
        path = root / 'plan.json'
        path.write_text(json.dumps(plan))
        return root, plan, path

    def test_copy_ddl_cannot_differ_from_deployed_ddl(self):
        with tempfile.TemporaryDirectory() as d:
            root, plan, path = self.plan_fixture(d)
            with patch.object(gate, 'ROOT', root), patch.object(gate, 'private', side_effect=Path):
                gate.load_plan(path)
                copy_sql = Path(plan['migration_sql'])
                copy_sql.write_text(copy_sql.read_text() + '\nCREATE TABLE untested(x int);')
                plan['artifacts'][str(copy_sql)] = gate.sha(copy_sql)
                path.write_text(json.dumps(plan))
                with self.assertRaisesRegex(RuntimeError, 'Copy DDL differs'):
                    gate.load_plan(path)

    def test_plan_has_no_legacy_source_and_rejects_old_plan(self):
        with tempfile.TemporaryDirectory() as d:
            root, plan, path = self.plan_fixture(d)
            with patch.object(gate, 'ROOT', root), patch.object(gate, 'private', side_effect=Path):
                self.assertEqual(gate.load_plan(path), plan)
                plan['snapshot_dir'] = '/never-readable'
                path.write_text(json.dumps(plan))
                with self.assertRaisesRegex(RuntimeError, 'Rebuild the legacy release plan'):
                    gate.load_plan(path)

    def test_modified_artifact_and_incomplete_runtime_manifest_are_rejected(self):
        with tempfile.TemporaryDirectory() as d:
            root, plan, path = self.plan_fixture(d)
            with patch.object(gate, 'ROOT', root), patch.object(gate, 'private', side_effect=Path):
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

    def test_activation_pins_only_verified_native_state(self):
        with tempfile.TemporaryDirectory() as d:
            root, old, _ = self.plan_fixture(d)
            home = root / 'proof'
            home.mkdir()
            (root / 'history.php').write_text('reviewed runtime')
            (root / 'live-enabled.json').write_text('legacy permit')
            original = json.loads((root / gate.STATE).read_text())
            p = dict(old, expected_schema_sha256=gate.digest(self.shape()))
            with patch.object(gate, 'ROOT', root), patch.object(gate, 'APP', root), patch.object(gate, 'schema', return_value=self.shape()), patch.object(gate, 'private', side_effect=Path):
                with self.assertRaisesRegex(RuntimeError, 'Deployed runtime differs'):
                    gate.activate(p, home, original)
                self.assertEqual(gate.baseline(), original)
                p['expected_runtime'] = {'history.php': gate.sha(root / 'history.php')}
                gate.activate(p, home, original)
                self.assertEqual(gate.baseline()['runtime'], p['expected_runtime'])
                self.assertEqual(gate.baseline()['schema_sha256'], p['expected_schema_sha256'])
                self.assertEqual((root / 'live-enabled.json').read_text(), 'legacy permit')
                self.assertEqual(json.loads((home / 'native-release-state.before.json').read_text()), original)

    def test_deployed_schema_and_baseline_must_match(self):
        with patch.object(gate, 'baseline', return_value={'revision': 2}), patch.object(gate, 'schema', return_value=self.shape()):
            with self.assertRaisesRegex(RuntimeError, 'baseline changed'):
                gate.activate({}, Path('.'), {'revision': 1})
            with self.assertRaisesRegex(RuntimeError, 'Deployed schema differs'):
                gate.activate({'expected_schema_sha256': '0' * 64}, Path('.'), {'revision': 2})


if __name__ == '__main__':
    unittest.main()
