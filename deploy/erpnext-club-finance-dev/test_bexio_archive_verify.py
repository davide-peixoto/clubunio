import contextlib
import hashlib
import io
import json
import os
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

from bexio_archive_verify import InvalidArchive, delta, load_archive, main


PDF = b"%PDF-1.4\nSynthetic Bexio document\n%%EOF\n"
NEW_PDF = PDF.replace(b"Bexio", b"changed original Bexio")
COMPANY = "Synthetic Bexio DEV"


def row(source_id="00042", modified="2026-12-15T10:00:00Z", **fields):
    return {
        "kind": "invoice", "source_id": source_id, "number": "Test invoice",
        "currency": "CHF", "total_cents": 1900, "outstanding_cents": 1900,
        "status": "open", "document_date": "2026-12-15", "modified_at": modified,
        **fields,
    }


class BexioArchiveVerificationTest(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.root = Path(temp.name)

    def package(self, directory, documents, newer=False):
        path = self.root / directory
        (path / "pdf").mkdir(parents=True)
        rows = []
        for index, (row_data, pdf) in enumerate(documents):
            name = f"receipt-{index}.pdf"
            (path / "pdf" / name).write_bytes(pdf)
            rows.append({**row_data, "original": {
                "name": name, "sha256": hashlib.sha256(pdf).hexdigest(), "bytes": len(pdf),
            }})
        return path, self.write_manifest(path, {
            "version": 1, "provider": "bexio", "tenant_id": 7, "source_company": COMPANY,
            "cutoff": "2026-12-15", "observed_at": f"2026-12-{17 if newer else 15}T22:00:00Z",
            "counts": {"documents": len(rows), "pdfs": len(rows),
                       "pdf_bytes": sum(document["original"]["bytes"] for document in rows)},
            "documents": rows,
        })

    def write_manifest(self, path, data):
        raw = json.dumps(data, ensure_ascii=False).encode("utf-8")
        (path / "manifest.json").write_bytes(raw)
        return hashlib.sha256(raw).hexdigest()

    def change_manifest(self, bundle, update):
        path, _ = bundle
        document = json.loads((path / "manifest.json").read_bytes())
        update(document)
        return path, self.write_manifest(path, document)

    def load(self, bundle):
        return load_archive(*bundle, 7, COMPANY)

    def test_repeated_snapshot_preserves_bytes_and_leading_zero_source_id(self):
        before = self.package("baseline", [(row(), PDF)])
        after = self.package("later", [(row(), PDF)], newer=True)
        self.assertEqual([], delta(self.load(before), self.load(after)))
        self.assertIn(("invoice", "00042"), self.load(before)[1])
        self.assertEqual(PDF, (before[0] / "pdf/receipt-0.pdf").read_bytes())
        self.assertEqual(PDF, (after[0] / "pdf/receipt-0.pdf").read_bytes())

    def test_detects_balances_and_original_changes_missing_backdated_and_unknown_rows(self):
        before = self.package("baseline", [(row(), PDF), (row("gone"), PDF), (row("unknown", status="unknown"), PDF)])
        after = self.package("later", [
            (row(outstanding_cents=0, status="paid", modified="2026-12-16T10:00:00Z"), NEW_PDF),
            (row("unknown", status="unknown"), PDF),
            (row("backdated"), PDF),
            (row("new", document_date="2026-12-17", modified="2026-12-17T10:00:00Z"), PDF),
        ], newer=True)
        self.assertEqual([
            {"baseline_row": 1, "current_row": 1, "reasons": ["original_bytes_changed", "status_or_balance_changed"]},
            {"baseline_row": None, "current_row": 3, "reasons": ["added_before_cutoff", "unconfirmed_change_time"]},
            {"baseline_row": 2, "current_row": None, "reasons": ["missing_from_latest_export"]},
            {"baseline_row": None, "current_row": 4, "reasons": ["added_after_cutoff"]},
            {"baseline_row": 3, "current_row": 2, "reasons": ["unknown_status_or_balance"]},
        ], delta(self.load(before), self.load(after)))

    def test_rejects_pin_scope_counts_extra_and_paired_source_ids(self):
        archive = self.package("baseline", [(row(), PDF), (row("43"), PDF)])
        with self.assertRaisesRegex(InvalidArchive, "manifest_pin_mismatch"):
            self.load((archive[0], "0" * 64))
        with self.assertRaisesRegex(InvalidArchive, "archive_scope_mismatch"):
            load_archive(*archive, 8, COMPANY)
        with self.assertRaisesRegex(InvalidArchive, "archive_scope_mismatch"):
            load_archive(*archive, 7, "Wrong source company")
        changed = self.change_manifest(archive, lambda manifest: manifest["counts"].update(pdfs=1))
        with self.assertRaisesRegex(InvalidArchive, "manifest_count_mismatch"):
            self.load(changed)
        changed = self.change_manifest(changed, lambda manifest: manifest["counts"].update(pdfs=2))
        extra = archive[0] / "pdf/extra.pdf"
        extra.write_bytes(PDF)
        with self.assertRaisesRegex(InvalidArchive, "original_inventory_mismatch"):
            self.load(changed)
        extra.unlink()
        changed = self.change_manifest(changed, lambda manifest: manifest["documents"][1].update(source_id="00042"))
        with self.assertRaisesRegex(InvalidArchive, "duplicate_document_or_original"):
            self.load(changed)

    def test_pdf_byte_changes_alone_do_not_infer_a_document_revision(self):
        before = self.package("baseline", [(row(), PDF), (row("43"), PDF)])
        after = self.package("later", [(row(), NEW_PDF),
            (row("43", modified="2026-12-16T10:00:00Z"), NEW_PDF)], newer=True)
        self.assertEqual([
            {"baseline_row": 1, "current_row": 1, "reasons": ["original_bytes_changed"]},
            {"baseline_row": 2, "current_row": 2, "reasons": ["original_bytes_changed", "unexplained_provider_modification"]},
        ], delta(self.load(before), self.load(after)))

    def test_rejects_traversal_case_alias_and_symlink(self):
        archive = self.package("baseline", [(row(), PDF)])
        for name in ("../outside.pdf", r"\outside.pdf", "CON.pdf", "con.pdf", "Receipt-0.pdf"):
            with self.subTest(name=name):
                changed = self.change_manifest(archive, lambda manifest: manifest["documents"][0]["original"].update(name=name))
                with self.assertRaisesRegex(InvalidArchive, "bad_original_metadata"):
                    self.load(changed)
        clean = self.change_manifest(archive, lambda manifest: manifest["documents"][0]["original"].update(name="receipt-0.pdf"))
        original = clean[0] / "pdf/receipt-0.pdf"
        outside = self.root / "outside.pdf"
        original.rename(outside)
        os.link(outside, original)
        with self.assertRaisesRegex(InvalidArchive, "bad_file_size_or_link"):
            self.load(clean)
        original.unlink()
        try:
            original.symlink_to(outside)
        except OSError:
            # Windows installations may disallow symlink creation. Hard links were tested above.
            return
        with self.assertRaisesRegex(InvalidArchive, "unsafe_archive_path"):
            self.load(clean)

    def test_rejects_changed_pdf_bytes_under_correct_size_and_manifest_hash(self):
        archive = self.package("baseline", [(row(), PDF)])
        (archive[0] / "pdf/receipt-0.pdf").write_bytes(PDF.replace(b"Bexio", b"Xexio"))
        with self.assertRaisesRegex(InvalidArchive, "original_hash_mismatch"):
            self.load(archive)

    def test_source_identifiers_remain_scoped_to_document_kind(self):
        rows = [(row(), PDF), (row(kind="supplier_bill"), PDF), (row(
            kind="credit_note", total_cents=-1900, outstanding_cents=-1900,
        ), PDF)]
        before = self.package("baseline", rows)
        after = self.package("later", list(reversed(rows)), newer=True)
        self.assertEqual(3, len(self.load(before)[1]))
        self.assertEqual([], delta(self.load(before), self.load(after)))

    def test_reopened_or_inconsistent_state_and_snapshot_order(self):
        before = self.package("baseline", [(row(status="cancelled", outstanding_cents=20), PDF)])
        after = self.package("later", [(row(modified="2026-12-17T10:00:00Z"), PDF)], newer=True)
        self.assertEqual([
            {"baseline_row": 1, "current_row": 1, "reasons": [
                "status_or_balance_changed", "inconsistent_status_and_balance", "previously_closed_document_reopened",
            ]},
        ], delta(self.load(before), self.load(after)))
        with self.assertRaisesRegex(InvalidArchive, "snapshot_order_or_cutoff_mismatch"):
            delta(self.load(after), self.load(before))

    def test_cli_return_codes_and_private_row_references(self):
        before = self.package("baseline", [(row(), PDF)])
        after = self.package("later", [(row(outstanding_cents=0, status="paid", modified="2026-12-16T10:00:00Z"), PDF)], newer=True)
        args = ["bexio_archive_verify", str(before[0]), str(after[0]), "--baseline-sha256", before[1],
                "--current-sha256", after[1], "--tenant", "7", "--company", COMPANY]
        report = io.StringIO()
        with patch("sys.argv", args), contextlib.redirect_stdout(report):
            self.assertEqual(1, main())
        output = report.getvalue()
        self.assertNotIn("00042", output)
        self.assertNotIn(COMPANY, output)
        self.assertEqual({"status_or_balance_changed": 1}, json.loads(output)["reason_counts"])
        with patch("sys.argv", [*args[:-1], "Wrong tenant"]), contextlib.redirect_stdout(io.StringIO()):
            self.assertEqual(2, main())


if __name__ == "__main__":
    unittest.main()
