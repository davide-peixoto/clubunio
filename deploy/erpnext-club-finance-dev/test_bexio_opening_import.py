import hashlib
import json
import unittest

from bexio_opening_import import InvalidPlan, expected_bookings, load_plan, metadata, native_cents
from native_bexio_opening_probe import COMPANY, CUTOFF, SITE_ID


def reference(code):
    return f"clubunio-bexio-{code * 64}"


def plan():
    receivable = {"account": "Debtors", "party": "Customer-1", "signed_cents": 1500}
    clearing = {"account": "Clearing", "signed_cents": -1500}
    original = {
        "kind": "receivable", "reference": reference("a"), "source_id": "0003", "source_party": "0183",
        "target_party": "Customer-1", "document_number": "RE-012", "document_date": "2026-06-01",
        "due_date": "2026-07-14", "payment_reference": "000012",
        "original_total_cents": 3500, "outstanding_cents": 1500, "journal_lines": [receivable, clearing],
    }
    credit = {
        **original, "reference": reference("b"), "source_id": "0004", "document_number": "GU-014", "document_type": "credit_note",
        "original_total_cents": -400, "outstanding_cents": -200,
        "journal_lines": [{**receivable, "signed_cents": -200}, {**clearing, "signed_cents": 200}],
    }
    return {
        "mode": "offline_opening_plan", "version": 1, "matched": True, "difference_count": 0, "differences": [],
        "tenant_id": 12, "source_company": "Synthetic Bexio", "target_site": SITE_ID, "target_company": COMPANY,
        "cutoff": CUTOFF, "currency": "CHF", "clearing_account": "Clearing", "clearing_final_cents": 0,
        "opening_journal": {"reference": reference("c"), "posting_date": CUTOFF, "lines": [
            {"account": "Opening Equity", "signed_cents": -1300}, {"account": "Clearing", "signed_cents": 1300},
        ]},
        "open_item_recipes": [original, credit],
    }


def read(value, site=SITE_ID, company=COMPANY):
    raw = json.dumps(value).encode()
    return load_plan(raw, hashlib.sha256(raw).hexdigest(), site, company, 12)


class TestOpeningImport(unittest.TestCase):
    def test_positive_and_credit_open_items_retain_all_original_references(self):
        parsed = read(plan())
        self.assertEqual(3, len(expected_bookings(parsed)))
        original, credit = parsed["open_item_recipes"]
        self.assertEqual("0003", json.loads(metadata(parsed, "pin", original))["source_id"])
        self.assertEqual("000012", json.loads(metadata(parsed, "pin", original))["payment_reference"])
        self.assertEqual(-200, json.loads(metadata(parsed, "pin", credit))["outstanding_cents"])

    def test_tampering_and_cross_site_plan_are_rejected(self):
        raw = json.dumps(plan()).encode()
        with self.assertRaisesRegex(InvalidPlan, "plan_hash_mismatch"):
            load_plan(raw + b" ", hashlib.sha256(raw).hexdigest(), SITE_ID, COMPANY, 12)
        with self.assertRaisesRegex(InvalidPlan, "plan_target_mismatch"):
            read(plan(), site="91bae131-e7a5-40e6-b252-8f29a84fa415")
        with self.assertRaisesRegex(InvalidPlan, "plan_target_mismatch"):
            read(plan(), company="Other company")
        duplicate = b'{"version":1,"version":1}'
        with self.assertRaisesRegex(InvalidPlan, "invalid_plan_json"):
            load_plan(duplicate, hashlib.sha256(duplicate).hexdigest(), SITE_ID, COMPANY, 12)
        with self.assertRaisesRegex(InvalidPlan, "plan_not_confirmed"):
            load_plan(raw, hashlib.sha256(raw).hexdigest(), SITE_ID, COMPANY, 99)

    def test_duplicate_deterministic_key_and_duplicate_source_are_rejected(self):
        for key in ("reference", "source_id"):
            with self.subTest(key=key):
                value = plan()
                value["open_item_recipes"][1][key] = value["open_item_recipes"][0][key]
                with self.assertRaisesRegex(InvalidPlan, "duplicate_open_item"):
                    read(value)

    def test_posted_amounts_and_clearing_must_match_the_reviewed_plan(self):
        value = plan()
        value["opening_journal"]["lines"][1]["signed_cents"] += 100
        with self.assertRaisesRegex(InvalidPlan, "opening_journal_unbalanced"):
            read(value)
        value["opening_journal"]["lines"][0]["signed_cents"] -= 100
        with self.assertRaisesRegex(InvalidPlan, "nonzero_clearing_balance"):
            read(value)
        value = plan()
        value["open_item_recipes"][0]["journal_lines"][1]["signed_cents"] += 100
        with self.assertRaisesRegex(InvalidPlan, "open_item_booking_changed"):
            read(value)

    def test_sign_mismatch_and_fractional_amounts_rejected(self):
        value = plan()
        value["open_item_recipes"][1]["original_total_cents"] *= -1
        with self.assertRaisesRegex(InvalidPlan, "inconsistent_open_item"):
            read(value)
        with self.assertRaisesRegex(InvalidPlan, "non_cent_erp_amount"):
            native_cents("0.001")
        self.assertEqual(100012, native_cents("1000.12"))

    def test_unapplied_cash_never_becomes_a_credit_note(self):
        value = plan()
        value["open_item_recipes"][1]["document_type"] = "unapplied_cash"
        with self.assertRaisesRegex(InvalidPlan, "unsupported_open_item_document_type"):
            read(value)

    def test_overdue_invoice_retains_maturity_and_rejects_due_date_before_its_issue(self):
        value = plan()
        value["open_item_recipes"][0]["due_date"] = "2026-06-17"
        parsed = read(value)
        self.assertEqual(CUTOFF, parsed["opening_journal"]["posting_date"])
        self.assertEqual("2026-06-17", parsed["open_item_recipes"][0]["due_date"])
        value["open_item_recipes"][0]["due_date"] = "2026-05-31"
        with self.assertRaisesRegex(InvalidPlan, "invalid_open_item_dates"):
            read(value)


if __name__ == "__main__":
    unittest.main()
