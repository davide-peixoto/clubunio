"""Classification safety regressions, independent of live databases and PDF dependencies."""
import importlib.util
from pathlib import Path
import unittest

spec = importlib.util.spec_from_file_location('report', Path(__file__).with_name('material-history-report.py'))
report = importlib.util.module_from_spec(spec)
spec.loader.exec_module(report)


class EvidenceClassificationTest(unittest.TestCase):
    def setUp(self):
        self.receipt = dict(title='Polo-Shirt', source_state='UNTERSCHRIEBEN', signed_at='2026-11-19', signed_sha256='a' * 64)

    def test_signed_receipt_does_not_prove_current_balance(self):
        self.assertEqual('current_custody_unconfirmed', report.classify(self.receipt, '1 Polo S', True, True))

    def test_unsigned_does_not_prove_handover(self):
        self.receipt['source_state'] = 'OFFEN'
        self.assertEqual('unsigned', report.classify(self.receipt, '1 Polo S', True, False))

    def test_hash_failure_overrides_test_document_exclusion(self):
        self.receipt['title'] = 'test'
        self.assertEqual('evidence_incomplete', report.classify(self.receipt, 'UID CHE-115.307.784', False, True))

    def test_uid_test_is_not_material(self):
        self.receipt['title'] = 'test'
        self.assertEqual('non_material_test', report.classify(self.receipt, 'UID CHE-115.307.784', True, True))

    def test_missing_signature_appendix_needs_review(self):
        self.assertEqual('evidence_incomplete', report.classify(self.receipt, '1 Polo S', True, False))

    def test_missing_signed_metadata_needs_review(self):
        for key in ['signed_at', 'signed_sha256']:
            copy = dict(self.receipt, **{key: None})
            self.assertEqual('evidence_incomplete', report.classify(copy, '1 Polo S', True, True))


if __name__ == '__main__':
    unittest.main()
