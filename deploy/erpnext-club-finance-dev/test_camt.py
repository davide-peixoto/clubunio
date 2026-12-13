import csv
import io
from pathlib import Path
import sys
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parent / "frappe-app"))

from clubunio_accounting.camt import CamtError, csv_preview


IBAN = "CH4431999123000889012"
QRR = "000000000000000000000000019"


def statement(family, entries, iban=IBAN):
    envelope, section = {
        "053": ("BkToCstmrStmt", "Stmt"),
        "054": ("BkToCstmrDbtCdtNtfctn", "Ntfctn"),
    }[family]
    return f"""<Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.{family}.001.08">
    <{envelope}><{section}><Acct><Id><IBAN>{iban}</IBAN></Id><Ccy>CHF</Ccy></Acct>
    {entries}</{section}></{envelope}></Document>""".encode()


def entry(details, *, amount="12.34", direction="CRDT", status="BOOK"):
    return f"""<Ntry><Amt Ccy="CHF">{amount}</Amt><CdtDbtInd>{direction}</CdtDbtInd>
    <Sts><Cd>{status}</Cd></Sts><BookgDt><DtTm>2026-12-13T10:00:00+01:00</DtTm></BookgDt>
    <NtryDtls>{details}</NtryDtls></Ntry>"""


def preview(payload):
    result = csv_preview(
        payload, iban=IBAN, currency="CHF", bank_account="Bank", company="Club",
        escape=lambda value: "'" + value if value.startswith("=") else value,
    )
    return list(csv.DictReader(io.StringIO(result.decode())))


class CamtPreviewTests(unittest.TestCase):
    def test_supported_formats_preserve_booking_date_creditor_reference_and_csv_escaping(self):
        transaction = f"""<TxDtls><RltdPties><Dbtr><Pty><Nm>=Name</Nm></Pty></Dbtr></RltdPties>
        <RmtInf><Strd><CdtrRefInf><Ref>{QRR}</Ref></CdtrRefInf></Strd></RmtInf></TxDtls>"""
        for family in ("053", "054"):
            with self.subTest(family=family):
                [row] = preview(statement(family, entry(transaction)))
                self.assertEqual(row, {
                    "Date": "2026-12-13", "Bank Account": "Bank", "Company": "Club",
                    "Deposit": "12.34", "Withdrawal": "", "Reference Number": QRR, "Description": "'=Name",
                })

    def test_grouped_debits_keep_individual_amounts_instead_of_repeating_entry_total(self):
        transactions = """
        <TxDtls><Refs><EndToEndId>1</EndToEndId></Refs><AmtDtls><TxAmt><Amt Ccy="CHF">10</Amt></TxAmt></AmtDtls></TxDtls>
        <TxDtls><Refs><EndToEndId>NOTPROVIDED</EndToEndId><AcctSvcrRef>2</AcctSvcrRef></Refs><Amt Ccy="CHF">2.34</Amt></TxDtls>"""
        rows = preview(statement("053", entry(transactions, direction="DBIT")))
        self.assertEqual([(row["Withdrawal"], row["Reference Number"]) for row in rows],
                         [("10.00", "1"), ("2.34", "2")])
        with self.assertRaises(CamtError):
            preview(statement("053", entry(transactions, amount="25", direction="DBIT")))

    def test_unbooked_entries_and_incompatible_account_or_currency_are_rejected(self):
        payload = statement("053", entry(""))
        for invalid in (
            statement("053", entry("", status="PDNG")),
            payload.replace(IBAN.encode(), b"CH9300762011623852957"),
            payload.replace(b'<Amt Ccy="CHF">', b'<Amt Ccy="EUR">'),
        ):
            with self.subTest():
                with self.assertRaises(CamtError):
                    preview(invalid)

    def test_entities_foreign_namespaces_and_unsupported_types_are_rejected(self):
        payload = statement("054", entry(""))
        for invalid in (
            b'<!DOCTYPE Document [<!ENTITY x "irrelevant">]>' + payload,
            payload.replace(b"<Ntry>", b'<Ntry xmlns="urn:example">'),
            payload.replace(b"camt.054", b"camt.052"),
        ):
            with self.subTest():
                with self.assertRaises(CamtError):
                    preview(invalid)

    def test_swiss_six_camt_054_namespace_is_accepted(self):
        payload = statement("054", entry("")).replace(
            b"urn:iso:std:iso:20022:tech:xsd:camt.054.001.08",
            b"http://www.six-interbank-clearing.com/de/camt.054.001.08.ch.02",
        )
        [row] = preview(payload)
        self.assertEqual(row["Deposit"], "12.34")
