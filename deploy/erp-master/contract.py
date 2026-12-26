"""Input contract for the isolated ERPNext isolated pool."""

import os, base64
import hashlib
import hmac
import json
import re
from datetime import date
from uuid import UUID


POOL = os.environ["CLUBUNIO_ERP_POOL"]
if not re.fullmatch(r"cu-erp-(stage|prod)-[1-9][0-9]{0,15}", POOL):
    raise ValueError("pool")
ENV = POOL.split("-")[2]
SITE_SUFFIX = "erp-" + ENV + ".internal"
TEMPLATE = "ch-club-v1"
REQUIRED = {
    "environment", "site_uuid", "template_version", "legal_name", "company_abbr",
    "language", "fiscal_year_start", "fiscal_year_end", "address", "tax_profile",
}
ADDRESS = {"street", "house_number", "postal_code", "city"}


def unique_object(items):
    result = {}
    for key, value in items:
        if key in result:
            raise ValueError("Duplicate request field")
        result[key] = value
    return result


def text_field(value, maximum):
    if (
        not isinstance(value, str)
        or not 1 <= len(value) <= maximum
        or value.strip() != value
        or any(ord(char) < 32 or ord(char) == 127 for char in value)
    ):
        raise ValueError("Invalid text field")
    return value


def date_field(value):
    if not isinstance(value, str) or not re.fullmatch(r"[0-9]{4}-[0-9]{2}-[0-9]{2}", value):
        raise ValueError("Expected ISO date")
    return date.fromisoformat(value)


def parse_request(raw):
    data = json.loads(raw, object_pairs_hook=unique_object)
    if not isinstance(data, dict) or set(data) != REQUIRED:
        raise ValueError("Invalid provisioning request fields")
    if data["environment"] != ENV or data["template_version"] != TEMPLATE:
        raise ValueError("This package is limited to the isolated template")
    tenant = UUID(text_field(data["site_uuid"], 36))
    if tenant.version != 4 or str(tenant) != data["site_uuid"]:
        raise ValueError("Expected canonical UUIDv4")
    text_field(data["legal_name"], 100)
    if not re.fullmatch(r"[A-Z]{2,5}", text_field(data["company_abbr"], 5)):
        raise ValueError("Expected an uppercase abbreviation")
    if data["language"] not in ("de", "en") or data["tax_profile"] != "non_vat":
        raise ValueError("Unsupported language or tax profile")
    start = date_field(data["fiscal_year_start"])
    end = date_field(data["fiscal_year_end"])
    if not 1 <= (end - start).days <= 366:
        raise ValueError("Invalid fiscal year duration")
    address = data["address"]
    if not isinstance(address, dict) or set(address) != ADDRESS:
        raise ValueError("Invalid address fields")
    text_field(address["street"], 70)
    text_field(address["house_number"], 16)
    text_field(address["city"], 35)
    if not re.fullmatch(r"[1-9][0-9]{3}", text_field(address["postal_code"], 4)):
        raise ValueError("Expected Swiss postal code")
    return data


def authenticated_request(raw, key):
    if len(raw) > 8192 or len(key) < 32:
        raise ValueError("Invalid request or key length")
    envelope = json.loads(raw, object_pairs_hook=unique_object)
    if not isinstance(envelope, dict) or set(envelope) != {"payload", "signature"}:
        raise ValueError("Invalid request envelope")
    payload = base64.b64decode(text_field(envelope["payload"], 6144), validate=True)
    signature = text_field(envelope["signature"], 64)
    if not re.fullmatch(r"[0-9a-f]{64}", signature):
        raise ValueError("Invalid signature encoding")
    expected = hmac.new(key, payload, hashlib.sha256).hexdigest()
    if not hmac.compare_digest(expected, signature):
        raise ValueError("Invalid request signature")
    return parse_request(payload)


def technical_site(data):
    return f"club-{UUID(data['site_uuid']).hex}.{SITE_SUFFIX}"


def request_hash(data):
    encoded = json.dumps(data, sort_keys=True, separators=(",", ":"), ensure_ascii=True).encode()
    return hashlib.sha256(encoded).hexdigest()
