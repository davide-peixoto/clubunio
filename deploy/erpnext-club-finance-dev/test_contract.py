import base64
import copy
import hashlib
import hmac
import json
import tempfile
import unittest
from pathlib import Path

from contract import authenticated_request, parse_request, request_hash, technical_site
from swiss_reference import create_snapshot, normalize, reference_plan, transfer


REQUEST = {
    "environment": "dev",
    "site_uuid": "91bae131-e7a5-40e6-b252-8f29a84fa414",
    "template_version": "ch-club-v1",
    "legal_name": "ClubUnio DEV Probe",
    "company_abbr": "CDP",
    "language": "de",
    "fiscal_year_start": "2026-07-01",
    "fiscal_year_end": "2027-06-30",
    "address": {"street": "Teststrasse", "house_number": "1", "postal_code": "4000", "city": "Basel"},
    "tax_profile": "non_vat",
}
QRR = "210000000003139471430009017"
SCOR = "RF18539007547034"
KEY = bytes(range(32))


def signed(payload):
    return json.dumps({
        "payload": base64.b64encode(payload).decode(),
        "signature": hmac.new(KEY, payload, hashlib.sha256).hexdigest(),
    }).encode()


class ProvisioningTest(unittest.TestCase):
    def test_valid_signed_request_yields_only_generated_dev_host(self):
        payload = authenticated_request(signed(json.dumps(REQUEST).encode()), KEY)
        self.assertEqual(technical_site(payload), "club-91bae131e7a540e6b2528f29a84fa414.clubs.erp-dev.clubunio.com")
        self.assertEqual(request_hash(payload), request_hash(dict(reversed(list(payload.items())))))

    def test_signed_host_override_and_wrong_environment_are_rejected(self):
        for data in (
            dict(REQUEST, host="erp.clubunio.com"),
            dict(REQUEST, environment="stage"),
            dict(REQUEST, site_uuid="./finance-stage"),
            dict(REQUEST, fiscal_year_end="2026-01-01"),
            dict(REQUEST, tax_profile="unreviewed"),
        ):
            with self.subTest(data=data), self.assertRaises(ValueError):
                authenticated_request(signed(json.dumps(data).encode()), KEY)

    def test_unsigned_changes_and_duplicate_fields_are_rejected(self):
        original = json.dumps(REQUEST).encode()
        signed_request = signed(original)
        tampered = json.loads(signed_request)
        tampered["payload"] = base64.b64encode(original.replace(b"Probe", b"TAMPERED")).decode()
        with self.assertRaises(ValueError):
            authenticated_request(json.dumps(tampered).encode(), KEY)
        with self.assertRaises(ValueError):
            authenticated_request(signed(original.replace(b'"dev"', b'"stage", "environment": "dev"')), KEY)

    def test_address_validation(self):
        payload = copy.deepcopy(REQUEST)
        payload["address"]["postal_code"] = "abcd"
        with self.assertRaises(ValueError):
            parse_request(json.dumps(payload))


class ReferenceTest(unittest.TestCase):
    def test_issued_references_keep_leading_zeroes_and_remove_visual_spacing(self):
        self.assertEqual(normalize(QRR[:10] + " " + QRR[10:]), QRR)
        self.assertEqual(normalize("rf18 5390 0754 7034"), SCOR)
        self.assertEqual(normalize("0" * 27), "0" * 27)
        self.assertIsNone(normalize(""))
        with self.assertRaises(ValueError):
            normalize(QRR[:-1] + "9")

    def test_plan_keeps_matching_refs_and_blocks_mismatch_or_duplicates(self):
        result = reference_plan([
            {"name": "a", "esr_reference": QRR, "custom_clubunio_qrr": QRR},
            {"name": "b", "esr_reference": QRR},
            {"name": "c", "esr_reference": SCOR, "esr_reference_code": QRR},
            {"name": "d", "esr_reference": "invalid"},
            {"name": "e"},
        ])
        self.assertEqual(result, {
            "mapping": {"a": QRR},
            "conflicts": [
                {"invoice": "b", "reason": "reference_already_assigned"},
                {"invoice": "c", "reason": "different_references"},
                {"invoice": "d", "reason": "invalid_reference"},
            ],
            "invoice_count": 5,
        })

    def test_transfer_requires_pinned_manifest_and_unchanged_invoice_and_repeats_cleanly(self):
        class InvoiceFixture:
            row = {
                "name": "SI-1", "company": "Probe", "customer": "Customer 1",
                "docstatus": 1, "posting_date": "2026-12-01", "currency": "CHF",
                "grand_total": "123.45", "esr_reference": QRR, "esr_reference_code": None,
            }
            edits = []

            @property
            def db(self):
                return self

            def get_meta(self, _doctype):
                return self

            def has_field(self, field):
                return field in self.row

            def get_all(self, _doctype, *, fields, **_kwargs):
                return [{field: self.row[field] for field in fields}]

            def set_value(self, doctype, name, field, value, *, update_modified):
                self.edits.append((doctype, name, field, value, update_modified))
                self.row[field] = value

        app = InvoiceFixture()
        with tempfile.TemporaryDirectory() as directory:
            manifest = Path(directory) / "manifest.json"
            pin = create_snapshot(app, manifest)["manifest_sha256"]
            with self.assertRaisesRegex(ValueError, "manifest differs"):
                transfer(app, manifest, "0" * 64)
            app.row["grand_total"] = "999.99"
            with self.assertRaisesRegex(ValueError, "financial fields changed"):
                transfer(app, manifest, pin)
            self.assertFalse(app.edits)
            app.row["grand_total"] = "123.45"
            self.assertEqual(transfer(app, manifest, pin)["updated"], 1)
            self.assertEqual(transfer(app, manifest, pin)["updated"], 0)
            self.assertEqual(app.edits, [("Sales Invoice", "SI-1", "esr_reference_code", QRR, False)])


if __name__ == "__main__":
    unittest.main()
