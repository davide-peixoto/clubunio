"""Offline release contract tests. No SSH, database, deployment or private config access."""
import base64
import copy
import importlib.util
import json
import os
import pathlib
import re
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch

ROOT = pathlib.Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT/'deploy'))
import expense_share_contract as contract


class ExpenseShareReleaseTest(unittest.TestCase):
    def setUp(self):
        self.files = {name: b'<?php /* Synthetic candidate */\n' for name in contract.NAMES}
        self.files[contract.MIGRATION] = contract.native((ROOT/contract.MIGRATION).read_bytes())
        self.manifest = {'target': 'prod', 'source_commit': 'a'*40,
            'files': {n: base64.b64encode(b).decode() for n, b in self.files.items()},
            'before': {n: None for n in self.files}, 'protected_before': {n: None for n in contract.PROTECTED}}
        self.manifest['ddl'] = contract.build_ddl('prod', contract.migration_sql(self.files[contract.MIGRATION]))
        self.manifest['ddl_sha256'] = contract.sha(self.manifest['ddl'].encode())
        same = {'count': 3, 'sha256': 'b'*64}
        self.proof = {'target': 'prod', 'source_commit': 'a'*40, 'ddl_sha256': self.manifest['ddl_sha256'],
            'copy_removed': True, 'completed_epoch': 10000, 'files': {n: contract.sha(b) for n, b in self.files.items()},
            'preserved_tables': {n: {'before': same.copy(), 'after': same.copy()} for n in ['expenses', 'expense_lines', 'mobile_expense_receipts', 'sfv_schedule']},
            'qa': {'target': 'prod', 'database': 'clubunio_expense_qa_1234abcd', 'failed': 0, 'copy_only': True,
                'scratch_removed': True, 'checks': sorted(contract.NATIVE_CHECKS), 'provider_calls': 0, 'outbound_delivery': 0,
                'sql_sha256': contract.sha(contract.migration_sql(self.files[contract.MIGRATION]).encode()),
                'migration_sha256': contract.sha(self.files[contract.MIGRATION]),
                'runtime_sources_sha256': {n: contract.sha(self.files[n]) for n in contract.RUNTIME_SOURCES}}}

    def test_real_migration_and_candidate_are_accepted_and_ddl_is_exact(self):
        self.assertEqual(self.files, contract.validate_manifest(self.manifest, 'prod'))
        sql = contract.migration_sql(self.files[contract.MIGRATION])
        self.assertIn('expense_status_match_claim', sql)
        self.assertIn('source_sha256', sql)
        self.assertEqual(1, self.manifest['ddl'].count(sql))
        contract.verify_copy_proof(self.proof, self.manifest, self.files, now=10001)

    def test_copy_rewrites_only_database_guard_and_retains_restricted_role_and_exact_sql(self):
        result = contract.copy_ddl(self.manifest, 'clubunio_expense_qa_9876abcd')
        expected_guard = "IF current_database()<>'clubunio_prod'"
        self.assertEqual(result.replace("IF current_database()<>'clubunio_expense_qa_9876abcd'", expected_guard), self.manifest['ddl'])
        self.assertIn("'clubunio_' || 'prod_app'", result)
        self.assertNotIn('clubunio_expense_qa_9876abcd_app', result)
        self.assertIn(contract.migration_sql(self.files[contract.MIGRATION]), result)
        for invalid in ['clubunio_prod', 'clubunio_stage', 'clubunio_expense_qa_1234abcd;DROP', '../copy']:
            with self.subTest(invalid=invalid), self.assertRaises(RuntimeError): contract.copy_ddl(self.manifest, invalid)

    def test_whitelist_rejects_replacement_same_count_and_path_traversal_before_any_write(self):
        for path in ['app/ClubUnio/Services/Unapproved.php', '../.env', '/tmp/other.php', 'tools/expense-share-native-qa.php/../../.env']:
            bad = copy.deepcopy(self.manifest)
            name = contract.NAMES[0]
            bad['files'][path] = bad['files'].pop(name)
            bad['before'][path] = bad['before'].pop(name)
            self.assertEqual(len(contract.NAMES), len(bad['files']))
            with self.subTest(path=path), self.assertRaises(RuntimeError): contract.validate_manifest(bad)

    def test_prod_ddl_meets_existing_import_gate_rehearsal_contract(self):
        live = self.manifest['ddl']
        marker = '__CLUBUNIO_REHEARSAL_DATABASE__'
        rehearsal = live.replace('clubunio_prod', marker)
        # The existing import gate forbids any literal live DB reference, including
        # within role identifiers. Preserve the role via PostgreSQL identifier formatting.
        self.assertIn(marker, rehearsal)
        self.assertIn('current_database()', rehearsal)
        self.assertIsNone(re.search(r'clubunio_prod|\\connect|dblink|postgres_fdw|COPY\s+.*PROGRAM', rehearsal, re.I))
        self.assertEqual(1, rehearsal.count(marker))
        self.assertIn("'clubunio_' || 'prod_app'", rehearsal)

    def test_public_release_evidence_contains_no_business_fingerprints_or_private_plan_paths(self):
        spec=importlib.util.spec_from_file_location('expense_release',ROOT/'tools/expense-share-release.py')
        release=importlib.util.module_from_spec(spec);spec.loader.exec_module(release)
        private={'private_proof':'/root/private-proof','command':['private','plan'],'source_commit':'a'*40,
                 'preserved_tables':{'expense_lines':{'before':{'count':2,'sha256':'private-business-digest'},'after':{'count':2,'sha256':'private-business-digest'}}}}
        public=release.public_evidence(private)
        self.assertEqual({'before_count':2,'after_count':2,'unchanged':True},public['preserved_tables']['expense_lines'])
        self.assertNotIn('private',json.dumps(public))
        self.assertIn('private_proof',private)

    def test_protected_hash_set_cannot_be_omitted_or_replaced(self):
        for values in [{}, {'.env': None}, {**self.manifest['protected_before'], '../secret': None}]:
            bad = copy.deepcopy(self.manifest); bad['protected_before'] = values
            with self.assertRaises(RuntimeError): contract.validate_manifest(bad)

    def test_arbitrary_ddl_is_rejected_even_with_a_matching_ddl_hash(self):
        for suffix in ["\nSELECT 1;", "\nUPDATE clubunio.expenses SET active=false;", "\nDROP TABLE clubunio.expenses;"]:
            bad = copy.deepcopy(self.manifest); bad['ddl'] += suffix; bad['ddl_sha256'] = contract.sha(bad['ddl'].encode())
            with self.assertRaises(RuntimeError): contract.validate_manifest(bad)

    def test_bad_commit_base64_and_target_are_rejected(self):
        variants = []
        bad = copy.deepcopy(self.manifest); bad['source_commit'] = 'x'*40; variants.append(bad)
        bad = copy.deepcopy(self.manifest); bad['files'][contract.NAMES[0]] = '%%%'; variants.append(bad)
        bad = copy.deepcopy(self.manifest); bad['target'] = 'stage'; variants.append(bad)
        for bad in variants:
            with self.assertRaises((RuntimeError, ValueError)): contract.validate_manifest(bad, 'prod')

    def test_prod_ticket_is_mandatory_and_cannot_be_disabled_by_python_optimization(self):
        for value in [None, '', '   ']:
            with self.assertRaises(RuntimeError): contract.require_prod_ticket('prod', value)
        contract.require_prod_ticket('stage', None)
        contract.require_prod_ticket('prod', 'pinned-wrapper-ticket')
        command = "import sys;sys.path.insert(0,sys.argv[1]);from expense_share_contract import require_prod_ticket;require_prod_ticket('prod',None)"
        result = subprocess.run([sys.executable, '-O', '-c', command, str(ROOT/'deploy')], capture_output=True)
        self.assertNotEqual(0, result.returncode)
        self.assertIn(b'Fresh release wrapper ticket required', result.stderr)

    def test_before_hash_detects_edit_new_file_and_protected_drift(self):
        with tempfile.TemporaryDirectory() as temp:
            root = pathlib.Path(temp)
            manifest = copy.deepcopy(self.manifest)
            for name in [*contract.NAMES, *contract.PROTECTED]:
                path = root/name; path.parent.mkdir(parents=True, exist_ok=True); path.write_bytes(b'baseline')
                manifest['before' if name in contract.NAMES else 'protected_before'][name] = contract.sha(b'baseline')
            contract.verify_files(root, manifest)
            path = root/contract.NAMES[0]; path.write_bytes(b'foreign edit')
            with self.assertRaises(RuntimeError): contract.verify_path(root, contract.NAMES[0], manifest['before'][contract.NAMES[0]])
            path.write_bytes(b'baseline')
            (root/'.env').write_bytes(b'changed synthetic config')
            with self.assertRaises(RuntimeError): contract.verify_files(root, manifest)
            (root/'.env').write_bytes(b'baseline')
            manifest['before'][contract.NAMES[0]] = None
            with self.assertRaises(RuntimeError): contract.verify_files(root, manifest)

    def test_copy_proof_rejects_wrong_target_stale_future_or_incomplete_qa(self):
        mutations = [lambda q: q.update(target='stage'), lambda q: q['qa'].update(target='stage'),
            lambda q: q.update(completed_epoch=-10000), lambda q: q.update(completed_epoch=10002),
            lambda q: q.update(completed_epoch=float('nan')), lambda q: q['qa'].update(database='clubunio_prod'),
            lambda q: q['qa'].update(checks=['no_provider_calls']*100), lambda q: q['qa'].update(provider_calls=1),
            lambda q: q.update(copy_removed=False)]
        for mutate in mutations:
            bad = copy.deepcopy(self.proof); mutate(bad)
            with self.assertRaises(RuntimeError): contract.verify_copy_proof(bad, self.manifest, self.files, now=10001)


    def test_copy_proof_binds_migration_sql_and_each_runtime_service_and_existing_business_bytes(self):
        mutations = [lambda q: q['qa'].update(sql_sha256='c'*64), lambda q: q['qa'].update(migration_sha256='c'*64),
            lambda q: q['qa']['runtime_sources_sha256'].update({contract.RUNTIME_SOURCES[0]: 'c'*64}),
            lambda q: q['files'].update({contract.NAMES[0]: 'c'*64}),
            lambda q: q['preserved_tables']['expense_lines']['after'].update(sha256='c'*64),
            lambda q: q.update(preserved_tables={})]
        for mutate in mutations:
            bad = copy.deepcopy(self.proof); mutate(bad)
            with self.assertRaises(RuntimeError): contract.verify_copy_proof(bad, self.manifest, self.files, now=10001)


class ExpenseReleaseBaselineTest(unittest.TestCase):
    def test_default_and_explicit_baselines_resolve_to_ancestor_commits_and_reject_divergent_history(self):
        spec = importlib.util.spec_from_file_location('expense_release_builder', ROOT/'tools/build-expense-share-release.py')
        builder = importlib.util.module_from_spec(spec); spec.loader.exec_module(builder)
        with tempfile.TemporaryDirectory(prefix='expense-release-baseline-') as temp:
            repo = pathlib.Path(temp)
            env = dict(os.environ, GIT_CONFIG_NOSYSTEM='1', GIT_CONFIG_GLOBAL=os.devnull)
            def git(*args):
                return subprocess.check_output(['git','-c','user.name=Synthetic Test','-c','user.email=test@example.invalid','-c','commit.gpgsign=false',*args],cwd=repo,env=env,text=True,stderr=subprocess.PIPE).strip()
            git('init','-q','--initial-branch=main')
            (repo/'file').write_text('baseline'); git('add','file'); git('commit','-qm','Synthetic baseline'); first=git('rev-parse','HEAD')
            (repo/'file').write_text('candidate'); git('add','file'); git('commit','-qm','Synthetic candidate'); second=git('rev-parse','HEAD')
            git('checkout','-qb','side',first); (repo/'file').write_text('divergent'); git('add','file'); git('commit','-qm','Synthetic divergent'); side=git('rev-parse','HEAD')
            with patch.object(builder,'ROOT',repo), patch.object(builder,'BASE',first):
                self.assertEqual((second,first),builder.resolve_revisions(second))
                self.assertEqual((second,first),builder.resolve_revisions(second,first[:8]))
                self.assertEqual((second,second),builder.resolve_revisions(second,second))
                with self.assertRaises(RuntimeError): builder.resolve_revisions(second,side)



if __name__ == '__main__':
    unittest.main()
