"""Preview CAMT.053 and CAMT.054 statements using the existing ONFUSE CSV import."""

import csv
from datetime import date
from decimal import Decimal
from io import StringIO
import re
from xml.etree import ElementTree


MAX_BYTES = 8 * 1024 * 1024
MAX_ROWS = 10000
COLUMNS = ("Date", "Bank Account", "Company", "Deposit", "Withdrawal", "Reference Number", "Description")
FORMATS = {"053": ("BkToCstmrStmt", "Stmt"), "054": ("BkToCstmrDbtCdtNtfctn", "Ntfctn")}
SWISS_CAMT_054 = "http://www.six-interbank-clearing.com/de/camt.054.001.08.ch.02"


class CamtError(ValueError):
    pass


def text(node, path):
    return (node.findtext(path) or "").strip()


def value(node):
    if node is None or not re.fullmatch(r"[0-9]{1,12}(\.[0-9]{1,2})?", node.text or ""):
        raise CamtError("Invalid amount")
    if node.get("Ccy") not in {"CHF", "EUR"}:
        raise CamtError("Currency outside DEV import contract")
    return Decimal(node.text), node.get("Ccy")


def parse_document(payload):
    if not isinstance(payload, bytes) or not 1 <= len(payload) <= MAX_BYTES or b"\x00" in payload:
        raise CamtError("Unsupported document size or encoding")
    try:
        decoded = payload.decode("utf-8-sig")
        if re.search(r"<!\s*(?:DOCTYPE|ENTITY)\b", decoded, flags=re.IGNORECASE):
            raise CamtError("XML declarations for entities are not allowed")
        root = ElementTree.fromstring(decoded)
    except (UnicodeDecodeError, ElementTree.ParseError) as error:
        raise CamtError("Invalid CAMT document") from error
    match = re.fullmatch(
        r"\{(urn:iso:std:iso:20022:tech:xsd:camt\.(053|054)\.[0-9]{3}\.[0-9]{2})\}Document", root.tag,
    )
    if match:
        namespace, family = match.groups()
    elif root.tag == f"{{{SWISS_CAMT_054}}}Document":
        namespace, family = SWISS_CAMT_054, "054"
    else:
        raise CamtError("Only CAMT.053 and CAMT.054 statements are supported")
    prefix = "{" + namespace + "}"
    for element in root.iter():
        if not element.tag.startswith(prefix):
            raise CamtError("Unexpected CAMT element namespace")
        element.tag = element.tag[len(prefix):]
    return root, family


def entry_date(entry):
    raw = text(entry, "BookgDt/Dt") or text(entry, "BookgDt/DtTm")
    if not re.fullmatch(r"[0-9]{4}-[0-9]{2}-[0-9]{2}(?:T[0-9:.+-]+Z?)?", raw):
        raise CamtError("Invalid CAMT booking date")
    try:
        return date.fromisoformat(raw[:10]).isoformat()
    except ValueError as error:
        raise CamtError("Invalid CAMT booking date") from error


def account_iban(value):
    return value.replace(" ", "").upper()


def reference(transaction, entry):
    references = {x.text.strip() for x in transaction.findall("RmtInf/Strd/CdtrRefInf/Ref") if x.text and x.text.strip()}
    if len(references) > 1:
        raise CamtError("More than one creditor reference in a transaction")
    end_to_end = text(transaction, "Refs/EndToEndId")
    if end_to_end == "NOTPROVIDED":
        end_to_end = ""
    result = (next(iter(references), "") or end_to_end
              or text(transaction, "Refs/AcctSvcrRef") or text(entry, "AcctSvcrRef"))
    if len(result) > 140 or any(ord(character) < 32 for character in result):
        raise CamtError("Invalid payment reference")
    return result


def transaction_amount(transaction, entry_amount, currency, count):
    explicit = transaction.find("Amt")
    if explicit is None:
        explicit = transaction.find("AmtDtls/TxAmt/Amt")
    if explicit is None:
        if count == 1:
            return entry_amount
        raise CamtError("A grouped transaction has no amount")
    amount, explicit_currency = value(explicit)
    if explicit_currency != currency:
        raise CamtError("Grouped transaction has a different currency")
    return amount


def rows(payload, expected_iban, currency):
    root, family = parse_document(payload)
    envelope_type, statement_type = FORMATS[family]
    envelope = root.find(envelope_type)
    statements = [] if envelope is None else envelope.findall(statement_type)
    if not statements or not re.fullmatch(r"[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}", expected_iban):
        raise CamtError("Missing statement or approved bank account")
    result = []
    for statement in statements:
        iban = account_iban(text(statement, "Acct/Id/IBAN"))
        if iban != expected_iban or text(statement, "Acct/Ccy") not in ("", currency):
            raise CamtError("CAMT statement does not belong to the selected bank account")
        for entry in statement.findall("Ntry"):
            if (text(entry, "Sts/Cd") or text(entry, "Sts")) not in ("", "BOOK"):
                raise CamtError("CAMT entry is not booked")
            book_date = entry_date(entry)
            amount, entry_currency = value(entry.find("Amt"))
            direction = text(entry, "CdtDbtInd")
            if direction not in {"CRDT", "DBIT"} or entry_currency != currency:
                raise CamtError("Unknown entry direction or mismatched account currency")
            transactions = entry.findall("NtryDtls/TxDtls") or [entry]
            captured = Decimal(0)
            for transaction in transactions:
                if text(transaction, "CdtDbtInd") not in ("", direction):
                    raise CamtError("Grouped transaction changes direction")
                detail_amount = transaction_amount(transaction, amount, currency, len(transactions))
                captured += detail_amount
                party_path = "RltdPties/Dbtr" if direction == "CRDT" else "RltdPties/Cdtr"
                narrative = (text(transaction, f"{party_path}/Pty/Nm") or text(transaction, f"{party_path}/Nm")
                             or text(transaction, "AddtlTxInf") or text(entry, "AddtlNtryInf"))[:500]
                result.append((
                    book_date, format(detail_amount, ".2f") if direction == "CRDT" else "",
                    format(detail_amount, ".2f") if direction == "DBIT" else "",
                    reference(transaction, entry), narrative,
                ))
                if len(result) > MAX_ROWS:
                    raise CamtError("CAMT statement has too many rows")
            if captured != amount:
                raise CamtError("Grouped transaction amounts do not reconcile with entry total")
    return result


def csv_preview(payload, *, iban, currency, bank_account, company, escape):
    result = StringIO(newline="")
    writer = csv.writer(result)
    writer.writerow(COLUMNS)
    for book_date, deposit, withdrawal, payment_reference, narrative in rows(payload, account_iban(iban), currency):
        writer.writerow([escape(v) for v in (book_date, bank_account, company, deposit, withdrawal, payment_reference, narrative)])
    return result.getvalue().encode("utf-8")
