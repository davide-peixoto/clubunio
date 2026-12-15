import hashlib
import json
import unittest
from types import SimpleNamespace
from unittest.mock import Mock

from bexio_opening_import import (
    InvalidPlan, expected_bookings, journal_payload, load_plan, matched_advance_invoice, metadata,
    native_cents, reconcile_unapplied_cash, validate_frappe_target,
)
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


def supplier_advance_plan():
    value = plan()
    advance = value["open_item_recipes"][1]
    advance.update(kind="payable", document_type="unapplied_cash", due_date=None, target_party="Supplier-1",
                   journal_lines=[
                       {"account": "Creditors", "party": "Supplier-1", "signed_cents": 200},
                       {"account": "Clearing", "signed_cents": -200},
                   ])
    value["opening_journal"]["lines"][0]["signed_cents"] = -1700
    value["opening_journal"]["lines"][1]["signed_cents"] = 1700
    return value, advance


class TestOpeningImport(unittest.TestCase):
    def test_positive_and_credit_open_items_retain_all_original_references(self):
        parsed = read(plan())
        self.assertEqual(3, len(expected_bookings(parsed)))
        original, credit = parsed["open_item_recipes"]
        self.assertEqual("0003", json.loads(metadata(parsed, "pin", original))["source_id"])
        self.assertEqual("000012", json.loads(metadata(parsed, "pin", original))["payment_reference"])
        self.assertEqual(-200, json.loads(metadata(parsed, "pin", credit))["outstanding_cents"])

    def test_advance_match_requires_exact_valid_reference_party_and_control_account(self):
        value = plan()
        invoice, advance = value["open_item_recipes"]
        invoice.update(document_type="invoice", payment_reference="21000 0000003139471430009017")
        advance.update(document_type="unapplied_cash", payment_reference="210000000003139471430009017")
        self.assertIs(matched_advance_invoice(value, advance), invoice)

        for field, invalid in [("source_party", "0987"), ("target_party", "Customer-2"), ("outstanding_cents", -5000)]:
            with self.subTest(field=field), self.assertRaisesRegex(InvalidPlan, "advance_invoice_incompatible"):
                matched_advance_invoice(value, {**advance, field: invalid})
        wrong_account = [{**advance["journal_lines"][0], "account": "Other Debtors"}, advance["journal_lines"][1]]
        with self.assertRaisesRegex(InvalidPlan, "advance_invoice_incompatible"):
            matched_advance_invoice(value, {**advance, "journal_lines": wrong_account})
        with self.assertRaisesRegex(InvalidPlan, "advance_reference_unconfirmed"):
            matched_advance_invoice(value, {**advance, "payment_reference": "1234"})
        with self.assertRaisesRegex(InvalidPlan, "invalid_qr_reference"):
            matched_advance_invoice(value, {**advance, "payment_reference": "210000000003139471430009018"})

    def test_advance_match_never_picks_the_first_of_multiple_invoices(self):
        value = plan()
        invoice, advance = value["open_item_recipes"]
        invoice.update(document_type="invoice", payment_reference="210000000003139471430009017")
        advance.update(document_type="unapplied_cash", payment_reference="210000000003139471430009017")
        value["open_item_recipes"].append({**invoice, "reference": reference("f"), "source_id": "0005"})
        with self.assertRaisesRegex(InvalidPlan, "advance_invoice_ambiguous"):
            matched_advance_invoice(value, advance)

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
        invoice, cash = value["open_item_recipes"]
        invoice["payment_reference"] = cash["payment_reference"] = "210000000003139471430009017"
        cash["document_type"] = "unapplied_cash"
        cash["source_id"] = invoice["source_id"]
        cash["due_date"] = None
        parsed = read(value)
        self.assertIn(("Journal Entry", cash["reference"]), expected_bookings(parsed))
        self.assertNotIn(("Sales Invoice", cash["reference"]), expected_bookings(parsed))
        posting = journal_payload(parsed, "pin", "Main", cash)
        self.assertEqual("Yes", posting["is_opening"])
        self.assertEqual(["Debtors", "Clearing"], [row["account"] for row in posting["accounts"]])
        self.assertEqual("2.00", posting["accounts"][0]["credit_in_account_currency"])
        self.assertEqual("Yes", posting["accounts"][0]["is_advance"])
        self.assertEqual(cash["payment_reference"], json.loads(posting["user_remark"])["payment_reference"])
        self.assertIsNone(json.loads(posting["user_remark"])["due_date"])
        self.assertEqual(-400, json.loads(posting["user_remark"])["original_total_cents"])

    def test_only_negative_cash_is_supported_as_advance(self):
        value = plan()
        value["open_item_recipes"][0]["document_type"] = "unapplied_cash"
        with self.assertRaisesRegex(InvalidPlan, "unsupported_open_item_document_type"):
            read(value)
    def test_supplier_advance_debits_payable_and_remains_an_opening_journal(self):
        value, credit = supplier_advance_plan()
        parsed = read(value)
        self.assertIn(("Journal Entry", credit["reference"]), expected_bookings(parsed))
        self.assertNotIn(("Purchase Invoice", credit["reference"]), expected_bookings(parsed))
        posting = journal_payload(parsed, "pin", "Main", credit)
        self.assertEqual("Supplier", posting["accounts"][0]["party_type"])
        self.assertEqual("Supplier-1", posting["accounts"][0]["party"])
        self.assertEqual("Yes", posting["accounts"][0]["is_advance"])
        self.assertEqual("2.00", posting["accounts"][0]["debit_in_account_currency"])
        self.assertEqual("2.00", posting["accounts"][1]["credit_in_account_currency"])

    def test_supplier_advance_checks_party_account_and_payment_ledger(self):
        value, advance = supplier_advance_plan()
        validated = read(value)
        frappe = Mock()
        company = SimpleNamespace(name=COMPANY, default_currency="CHF", cost_center="Main")
        account_types = {"Clearing": "Temporary", "Debtors": "Receivable", "Creditors": "Payable"}

        def account(_doctype, name, _fields, as_dict):
            return SimpleNamespace(company=COMPANY, is_group=False, disabled=False,
                                   account_currency="CHF", report_type="Balance Sheet",
                                   account_type=account_types.get(name, "Equity"))

        frappe.get_all.return_value = [company]
        frappe.get_cached_value.side_effect = account
        frappe.db.exists.side_effect = lambda doctype, party: (doctype, party) in [
            ("Customer", "Customer-1"), ("Supplier", "Supplier-1"),
        ]
        frappe.db.get_value.return_value = False
        self.assertIs(company, validate_frappe_target(frappe, validated))
        account_types["Creditors"] = "Receivable"
        with self.assertRaisesRegex(InvalidPlan, "unexpected_erp_party"):
            validate_frappe_target(frappe, validated)

        row = SimpleNamespace(party_type="Supplier", party="Supplier-1", account="Creditors",
                              account_currency="CHF", is_advance="Yes", reference_type=None, reference_name=None)
        entry = SimpleNamespace(name=advance["reference"], docstatus=1, is_opening="Yes", voucher_type="Opening Entry",
                                user_remark=metadata(validated, "pin", advance),
                                accounts=[row, SimpleNamespace(party=None)])
        ledger = SimpleNamespace(posting_date=CUTOFF, against_voucher_type="Journal Entry",
                                 against_voucher_no=entry.name, amount_in_account_currency="-2.00")
        frappe.get_doc.return_value = entry
        frappe.get_all.return_value = [ledger]
        reconcile_unapplied_cash(frappe, validated, "pin", advance)
        self.assertEqual("Supplier", frappe.get_all.call_args.kwargs["filters"]["party_type"])
        ledger.amount_in_account_currency = "2.00"
        with self.assertRaisesRegex(InvalidPlan, "unapplied_cash_ledger_changed"):
            reconcile_unapplied_cash(frappe, validated, "pin", advance)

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
