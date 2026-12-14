"""Test the private receipt endpoint through native Frappe HTTP on the synthetic pool."""

from hashlib import sha256
from io import BytesIO
import json
import os
import secrets

import frappe
from frappe.app import application
from frappe.core.doctype.file.file import has_permission
from PIL import Image
from pypdf import PdfWriter
from werkzeug.test import Client
from werkzeug.wrappers import Response

from bexio_opening_import import ensure_site
from clubunio_accounting.expense_attachments import MAX_FILE_BYTES
from contract import POOL, SITE_SUFFIX
from native_bexio_opening_probe import COMPANY, CUTOFF, SITE_ID
from provision import SITES


PATH = "/api/method/clubunio_accounting.expense_attachments.attach"


def create_fixture(site):
    frappe.init(site)
    if ensure_site(frappe, SITE_ID) != COMPANY:
        raise ValueError("Unexpected synthetic site")
    frappe.connect()
    frappe.set_user("Administrator")
    try:
        serial = secrets.randbelow(900_000_000) + 100_000_000
        reference = f"clubunio:dev:4242:expense:{serial}"
        supplier_reference = f"clubunio:dev:4242:supplier:{serial}"
        supplier = frappe.get_doc({
            "doctype": "Supplier", "supplier_name": "ClubUnio receipt probe " + str(serial),
            "supplier_type": "Individual", "supplier_group": "ClubUnio Suppliers",
            "custom_clubunio_reference": supplier_reference,
        }).insert()
        expense = frappe.get_doc({
            "doctype": "Purchase Invoice", "company": COMPANY, "supplier": supplier.name,
            "posting_date": CUTOFF, "bill_date": CUTOFF, "due_date": "2026-07-15", "currency": "CHF",
            "disable_rounded_total": 1, "custom_clubunio_reference": reference, "bill_no": reference,
            "items": [{"item_code": "CLU-EXPENSE", "qty": 1, "rate": 20.23}],
        }).insert()
        connector = frappe.get_doc("User", "clubunio-connector@" + site)
        headers = {"Authorization": "token " + connector.api_key + ":" + connector.get_password("api_secret")}
        arguments = {"document": expense.name, "reference": reference, "company": COMPANY, "total_cents": "2023",
                     "supplier_reference": supplier_reference, "expense_account": expense.items[0].expense_account}
        frappe.db.commit()
        return headers, arguments, supplier.name
    finally:
        frappe.destroy()


def read_proof_and_cleanup(site, document, supplier, contents, should_exist):
    frappe.init(site)
    frappe.connect()
    frappe.set_user("Administrator")
    try:
        files = frappe.get_all("File", filters={"attached_to_doctype": "Purchase Invoice", "attached_to_name": document}, pluck="name")
        try:
            if should_exist:
                assert len(files) == len(contents)
                actual = set()
                for name in files:
                    file = frappe.get_doc("File", name)
                    assert file.is_private and file.file_url.startswith("/private/files/")
                    actual.add(sha256(file.get_content()).hexdigest())
                    assert not has_permission(file, "read", user="Guest")
                assert actual == {sha256(content).hexdigest() for content in contents}
                assert frappe.db.get_value("Purchase Invoice", document, "docstatus") == 0
                assert not frappe.db.exists("GL Entry", {"voucher_type": "Purchase Invoice", "voucher_no": document})
                assert not frappe.db.exists("Payment Entry Reference", {"reference_doctype": "Purchase Invoice", "reference_name": document})
        finally:
            for name in files:
                frappe.delete_doc("File", name)
            frappe.delete_doc("Purchase Invoice", document)
            frappe.delete_doc("Supplier", supplier)
            frappe.db.commit()
    finally:
        frappe.destroy()


def main():
    if os.environ.get("CLUBUNIO_ERP_POOL") != POOL:
        raise ValueError("Use the dedicated synthetic finance pool")
    site = f"club-{SITE_ID.replace('-', '')}.{SITE_SUFFIX}"
    os.chdir(SITES)
    headers, arguments, supplier = create_fixture(site)
    writer = PdfWriter()
    writer.add_blank_page(width=100, height=100)
    pdf = BytesIO()
    writer.write(pdf)
    samples = [("receipt.pdf", "application/pdf", pdf.getvalue())]
    for image_format, extension in (("JPEG", "jpg"), ("PNG", "png")):
        encoded = BytesIO()
        Image.new("RGB", (40, 20), "white").save(encoded, image_format)
        samples.append(("receipt." + extension, "image/" + image_format.lower(), encoded.getvalue()))
    padded = pdf.getvalue() + b"\n%"
    padded = padded.ljust(MAX_FILE_BYTES, b" ")
    samples.append(("maximum.pdf", "application/pdf", padded))
    client = Client(application, Response)

    def send(payload, request_headers, sample):
        filename, mime, content = sample
        return client.post(PATH, base_url="https://" + site, headers=request_headers,
                           data={**payload, "receipt": (BytesIO(content), filename, mime)})

    verified = False
    try:
        portable_document = samples[0]
        digest = sha256(portable_document[2]).hexdigest()
        data = {**arguments, "digest": digest}
        assert send(data, {}, portable_document).status_code in (401, 403)
        assert send({**data, "supplier_reference": "clubunio:dev:4242:supplier:3"}, headers, portable_document).status_code == 403
        assert send(data, headers, ("receipt.html", "text/html", portable_document[2])).status_code == 417
        assert send({**data, "digest": "1" * 64}, headers, portable_document).status_code == 417
        oversized = padded + b" "
        too_large = send({**data, "digest": sha256(oversized).hexdigest()}, headers,
                         ("oversized.pdf", "application/pdf", oversized))
        assert too_large.status_code in (413, 417)
        for sample in samples:
            digest = sha256(sample[2]).hexdigest()
            for _ in range(2):
                result = send({**arguments, "digest": digest}, headers, sample)
                assert result.status_code == 200, (result.status_code, result.json.get("exc_type") if result.is_json else None)
                assert result.json["message"] == {"document": arguments["document"], "reference": arguments["reference"],
                                                  "sha256": digest, "private": True}
        verified = True
    finally:
        read_proof_and_cleanup(site, arguments["document"], supplier, [sample[2] for sample in samples], verified)
    print(json.dumps({"native_http": True, "private_files_after_replay": len(samples), "no_guest_access": True,
                      "invalid_requests_denied": True, "file_bytes_preserved": True, "bookings_or_payments": 0}))


if __name__ == "__main__":
    main()
