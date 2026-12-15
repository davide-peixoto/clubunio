"""Verify pinned historical Bexio export inventories and compare cutover snapshots offline."""

import argparse
from collections import Counter
from contextlib import contextmanager
from datetime import datetime
import hashlib
import json
import os
from pathlib import Path
import re
import stat

from contract import date_field, text_field, unique_object


HASH = re.compile(r"[0-9a-f]{64}")
PDF_NAME = re.compile(r"[a-z0-9][a-z0-9_-]{0,95}\.pdf")
WINDOWS_DEVICE = re.compile(r"(?:con|prn|aux|nul|com[0-9]|lpt[0-9])")
KINDS = {"invoice", "credit_note", "supplier_bill"}
STATUSES = {"draft", "open", "part_paid", "paid", "cancelled", "unknown"}
HEADER_FIELDS = {"version", "provider", "tenant_id", "source_company", "cutoff", "observed_at", "counts", "documents"}
DOCUMENT_FIELDS = {
    "kind", "source_id", "number", "document_date", "modified_at", "currency",
    "status", "total_cents", "outstanding_cents", "original",
}
MAX_MANIFEST = 16 * 1024 * 1024
MAX_PDF = 32 * 1024 * 1024
MAX_ARCHIVE = 4 * 1024 * 1024 * 1024
MAX_DOCUMENTS = 30_000


class InvalidArchive(ValueError):
    pass


def require(condition, code):
    if not condition:
        raise InvalidArchive(code)


def safe_info(path, directory=False):
    info = path.lstat()
    mode = stat.S_ISDIR if directory else stat.S_ISREG
    reparse = getattr(stat, "FILE_ATTRIBUTE_REPARSE_POINT", 0)
    require(mode(info.st_mode) and not getattr(info, "st_file_attributes", 0) & reparse, "unsafe_archive_path")
    return info


def file_identity(info):
    return info.st_dev, info.st_ino, info.st_size, info.st_mtime_ns


@contextmanager
def read_file(path, maximum, expected_size=None):
    original = safe_info(path)
    require(0 < original.st_size <= maximum and (expected_size is None or original.st_size == expected_size)
            and original.st_nlink == 1, "bad_file_size_or_link")
    with path.open("rb") as content:
        require(file_identity(os.fstat(content.fileno())) == file_identity(original), "archive_file_changed")
        yield content
        require(file_identity(safe_info(path)) == file_identity(original), "archive_file_changed")


def timestamp(value):
    require(isinstance(value, str) and re.fullmatch(r"[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z", value),
            "bad_timestamp")
    try:
        return datetime.fromisoformat(value)
    except ValueError as error:
        raise InvalidArchive("bad_timestamp") from error


def pdf_digest(path, size):
    with read_file(path, MAX_PDF, size) as content:
        head = content.read(8)
        require(re.fullmatch(rb"%PDF-[12]\.[0-9]", head), "bad_pdf_header")
        digest = hashlib.sha256(head)
        length = len(head)
        tail = head
        while chunk := content.read(1024 * 1024):
            length += len(chunk)
            require(length <= size, "archive_file_changed")
            digest.update(chunk)
            tail = (tail + chunk)[-1024:]
        require(length == size and tail.rstrip().endswith(b"%%EOF"), "bad_pdf_end_or_size")
    return digest.hexdigest()


def read_document(row, observed):
    require(isinstance(row, dict) and set(row) == DOCUMENT_FIELDS, "bad_document_fields")
    require(isinstance(row["kind"], str) and row["kind"] in KINDS
            and isinstance(row["status"], str) and row["status"] in STATUSES, "bad_document_kind_or_status")
    text_field(row["source_id"], 140)
    text_field(row["number"], 140)
    require(date_field(row["document_date"]) <= observed.date() and timestamp(row["modified_at"]) <= observed,
            "document_after_observation")
    signed_total = row["total_cents"]
    balance = row["outstanding_cents"]
    sign = -1 if row["kind"] == "credit_note" else 1
    require(row["currency"] == "CHF" and type(signed_total) is int and 0 <= sign * signed_total <= 9_999_999_999_999,
            "bad_document_amount")
    require(balance is None or (type(balance) is int and 0 <= sign * balance <= sign * signed_total), "bad_document_balance")
    original = row["original"]
    require(isinstance(original, dict) and set(original) == {"name", "sha256", "bytes"}, "bad_original_metadata")
    name = original["name"]
    require(isinstance(name, str) and PDF_NAME.fullmatch(name) and not WINDOWS_DEVICE.fullmatch(name[:-4])
            and isinstance(original["sha256"], str) and HASH.fullmatch(original["sha256"])
            and type(original["bytes"]) is int and 0 < original["bytes"] <= MAX_PDF, "bad_original_metadata")
    return (row["kind"], row["source_id"]), original


def load_archive(directory, pin, tenant, company):
    require(isinstance(pin, str) and HASH.fullmatch(pin), "bad_manifest_pin")
    root = safe_info(directory, directory=True)
    resolved = directory.resolve(strict=True)
    documents_dir = directory / "pdf"
    pdf_dir = safe_info(documents_dir, directory=True)
    require({entry.name for entry in directory.iterdir()} == {"manifest.json", "pdf"}, "unexpected_archive_entries")
    with read_file(directory / "manifest.json", MAX_MANIFEST) as manifest:
        raw = manifest.read(MAX_MANIFEST + 1)
    require(len(raw) <= MAX_MANIFEST and hashlib.sha256(raw).hexdigest() == pin, "manifest_pin_mismatch")
    try:
        header = json.loads(raw.decode("utf-8"), object_pairs_hook=unique_object)
    except ValueError as error:
        raise InvalidArchive("bad_manifest_json") from error
    require(isinstance(header, dict) and set(header) == HEADER_FIELDS
            and type(header["version"]) is int and header["version"] == 1
            and header["provider"] == "bexio", "bad_manifest_fields")
    require(type(header["tenant_id"]) is int and header["tenant_id"] == tenant > 0
            and text_field(header["source_company"], 140) == company, "archive_scope_mismatch")
    observed = timestamp(header["observed_at"])
    require(date_field(header["cutoff"]) <= observed.date(), "snapshot_before_cutoff")
    rows = header["documents"]
    counts = header["counts"]
    require(isinstance(rows, list) and len(rows) <= MAX_DOCUMENTS and isinstance(counts, dict)
            and set(counts) == {"documents", "pdfs", "pdf_bytes"}
            and all(type(value) is int and value >= 0 for value in counts.values())
            and counts["documents"] == counts["pdfs"] == len(rows)
            and counts["pdf_bytes"] <= MAX_ARCHIVE, "manifest_count_mismatch")
    inventory, originals = {}, {}
    for line, row in enumerate(rows, start=1):
        identity, original = read_document(row, observed)
        require(identity not in inventory and original["name"] not in originals, "duplicate_document_or_original")
        inventory[identity] = (line, row)
        originals[original["name"]] = original
    require(sum(original["bytes"] for original in originals.values()) == counts["pdf_bytes"]
            and {entry.name for entry in documents_dir.iterdir()} == originals.keys(), "original_inventory_mismatch")
    for original in originals.values():
        require(file_identity(safe_info(directory, directory=True)) == file_identity(root)
                and file_identity(safe_info(documents_dir, directory=True)) == file_identity(pdf_dir)
                and documents_dir.resolve(strict=True) == resolved / "pdf", "archive_directory_changed")
        require(pdf_digest(documents_dir / original["name"], original["bytes"]) == original["sha256"], "original_hash_mismatch")
    require(file_identity(safe_info(directory, directory=True)) == file_identity(root)
            and file_identity(safe_info(documents_dir, directory=True)) == file_identity(pdf_dir), "archive_directory_changed")
    return header, inventory


def delta(before, after):
    baseline, prior = before
    current, latest = after
    require(baseline["cutoff"] == current["cutoff"] and baseline["observed_at"] < current["observed_at"],
            "snapshot_order_or_cutoff_mismatch")
    changes = []
    for identity in sorted(prior.keys() | latest.keys()):
        previous_line, old = prior.get(identity, (None, None))
        current_line, new = latest.get(identity, (None, None))
        reasons, document_changes = [], []
        if old is None:
            document_changes.append("added_before_cutoff" if new["document_date"] <= baseline["cutoff"] else "added_after_cutoff")
        elif new is None:
            reasons.append("missing_from_latest_export")
        else:
            if old["original"]["sha256"] != new["original"]["sha256"]:
                reasons.append("original_bytes_changed")
            if any(old[key] != new[key] for key in ("number", "document_date", "total_cents")):
                document_changes.append("document_identity_or_terms_changed")
            if any(old[key] != new[key] for key in ("status", "outstanding_cents")):
                document_changes.append("status_or_balance_changed")
            if not document_changes and old["modified_at"] != new["modified_at"]:
                document_changes.append("unexplained_provider_modification")
        reasons.extend(document_changes)
        if new and document_changes and new["modified_at"] <= baseline["observed_at"]:
            reasons.append("unconfirmed_change_time")
        if any(row and (row["status"] == "unknown" or row["outstanding_cents"] is None) for row in (old, new)):
            reasons.append("unknown_status_or_balance")
        if any(row and row["status"] in ("paid", "cancelled", "draft") and row["outstanding_cents"] not in (0, None)
               for row in (old, new)):
            reasons.append("inconsistent_status_and_balance")
        if old and new and old["status"] in ("paid", "cancelled") and new["status"] in ("draft", "open", "part_paid"):
            reasons.append("previously_closed_document_reopened")
        if reasons:
            changes.append({"baseline_row": previous_line, "current_row": current_line, "reasons": reasons})
    return changes


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("baseline", type=Path)
    parser.add_argument("current", type=Path)
    parser.add_argument("--baseline-sha256", required=True)
    parser.add_argument("--current-sha256", required=True)
    parser.add_argument("--tenant", type=int, required=True)
    parser.add_argument("--company", required=True)
    args = parser.parse_args()
    try:
        before = load_archive(args.baseline, args.baseline_sha256, args.tenant, args.company)
        after = load_archive(args.current, args.current_sha256, args.tenant, args.company)
        changes = delta(before, after)
    except InvalidArchive as error:
        print(json.dumps({"verified": False, "error": str(error)}))
        return 2
    except (ValueError, OSError, RecursionError):
        print(json.dumps({"verified": False, "error": "unreadable_or_invalid_archive"}))
        return 2
    print(json.dumps({
        "verified": True, "requires_review": bool(changes), "baseline_documents": len(before[1]),
        "current_documents": len(after[1]), "reason_counts": dict(sorted(Counter(
            reason for change in changes for reason in change["reasons"]
        ).items())), "changes": changes,
    }))
    return int(bool(changes))


if __name__ == "__main__":
    raise SystemExit(main())
