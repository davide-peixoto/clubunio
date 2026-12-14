"""Private, idempotent receipt attachment for a bound DEV Purchase Invoice."""

from hashlib import sha256
import hmac
import re

import frappe
from frappe.utils.file_manager import get_content_hash

from clubunio_accounting.finance import has_settlement, lock_invoice
from clubunio_accounting.sso import AccessDenied, deny


MAX_FILES = 10
MAX_FILE_BYTES = 10 * 1024 * 1024
MAX_TOTAL_BYTES = 20 * 1024 * 1024
FORMATS = {
    "application/pdf": ("pdf", b"%PDF-"),
    "image/jpeg": ("jpg", b"\xff\xd8\xff"),
    "image/png": ("png", b"\x89PNG\r\n\x1a\n"),
}


def receipt_error():
    frappe.throw(frappe._("The expense receipt could not be verified or exceeds the attachment limits."))


def verify_file(file, document, digest, size):
    if (not file.is_private or file.attached_to_doctype != "Purchase Invoice" or file.attached_to_name != document
        or not re.fullmatch(r"/private/files/[^/]+", file.file_url or "") or file.file_size != size
    ):
        receipt_error()
    content = file.get_content()
    if not isinstance(content, bytes) or not hmac.compare_digest(sha256(content).hexdigest(), digest):
        receipt_error()


@frappe.whitelist(methods=["POST"])
def attach(document, reference, company, total_cents, supplier_reference, expense_account, digest):
    try:
        if not isinstance(total_cents, str) or not re.fullmatch(r"[1-9][0-9]{0,14}", total_cents):
            raise AccessDenied
        invoice = lock_invoice("Purchase Invoice", "expense", document, reference, company, int(total_cents),
                               supplier_reference, expense_account)
        invoice.check_permission("read")
        if invoice.docstatus not in (0, 1) or (invoice.docstatus == 1 and has_settlement(invoice)):
            raise AccessDenied

        upload = frappe.request.files.get("receipt")
        if upload is None or upload.mimetype not in FORMATS or not isinstance(digest, str) or not re.fullmatch(r"[a-f0-9]{64}", digest):
            receipt_error()
        extension, magic = FORMATS[upload.mimetype]
        content = upload.stream.read(MAX_FILE_BYTES + 1)
        if len(content) > MAX_FILE_BYTES or not content.startswith(magic) or not hmac.compare_digest(sha256(content).hexdigest(), digest):
            receipt_error()

        binding = {"attached_to_doctype": invoice.doctype, "attached_to_name": document, "is_private": 1}
        existing = frappe.db.get_value("File", {**binding, "content_hash": get_content_hash(content)}, "name")
        if existing:
            file = frappe.get_doc("File", existing)
        else:
            attachments = frappe.get_all("File", filters=binding, fields=["file_size"], limit=MAX_FILES + 1)
            if len(attachments) >= MAX_FILES or sum(row.file_size or 0 for row in attachments) + len(content) > MAX_TOTAL_BYTES:
                receipt_error()
            expense_id = reference.rsplit(":", 1)[-1]
            file = frappe.get_doc({"doctype": "File", **binding, "content": content,
                                   "file_name": f"Spesen-{expense_id}-{digest[:16]}.{extension}"})
            file.insert(ignore_permissions=True)
        verify_file(file, document, digest, len(content))
        return {"document": document, "reference": reference, "sha256": digest, "private": True}
    except AccessDenied:
        deny()
