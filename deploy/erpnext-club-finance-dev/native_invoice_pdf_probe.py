"""Check native PDF rendering, QRR and authorization on the synthetic DEV site."""

import base64
import hashlib
from io import BytesIO
import json
import os
from unittest.mock import patch

import frappe
from bs4 import BeautifulSoup
from PyPDF4 import PdfFileReader
from swiss_accounting_software.qr_bill import mod10_recursive

from bexio_opening_import import ensure_site
from clubunio_accounting import invoice_print
from contract import POOL, SITE_SUFFIX
from native_bexio_opening_probe import COMPANY, CUTOFF, SITE_ID
from provision import SITES


def seeded_row(doctype, values):
    row = frappe.get_doc({"doctype": doctype, **values})
    row.db_insert()
    return row.name


def render(document, reference, qrr, language):
    result = invoice_print.invoice_pdf(document, reference, COMPANY, 8750, qrr, language)
    assert result["document"] == document and result["reference"] == reference
    return PdfFileReader(BytesIO(base64.b64decode(result["content"], validate=True))).getNumPages()


def main():
    if os.environ.get("CLUBUNIO_ERP_POOL") != POOL:
        raise ValueError("Use the dedicated synthetic finance pool")
    site = f"club-{SITE_ID.replace('-', '')}.{SITE_SUFFIX}"
    os.chdir(SITES)
    frappe.init(site)
    if ensure_site(frappe, SITE_ID) != COMPANY:
        raise ValueError("Unexpected synthetic company")
    frappe.connect()
    frappe.set_user("Administrator")
    try:
        customer = frappe.db.get_value("Customer", {"customer_name": "Bexio Probe Customer"}, "name")
        company_address = frappe.db.get_value("Address", {
            "custom_clubunio_reference": "clubunio-site-company-" + SITE_ID,
        }, "name")
        representative_name = "Synthetic Family & Representative"
        customer_address = frappe.get_doc({
            "doctype": "Address", "address_title": representative_name, "address_type": "Billing",
            "address_line1": "Musterweg", "address_line2": "2", "pincode": "4450", "city": "Sissach",
            "custom_clubunio_reference": "clubunio:dev:4242:recipient-" + "a" * 40 + ":1",
            "country": "Switzerland", "links": [{"link_doctype": "Customer", "link_name": customer}],
        }).insert().name
        bank = seeded_row("Bank Account", {"name": "ClubUnio synthetic PDF account", "account_name": "PDF test",
                                           "company": COMPANY, "is_company_account": 1, "iban": "CH4431999123000889012"})
        seeded_row("Swiss QR Bill Settings", {"name": COMPANY, "company": COMPANY, "bank_account": bank, "qr_code_type": "QRR"})
        reference = "clubunio:dev:4242:invoice:42000003"
        digits = "9" + str(int(hashlib.sha256(reference.encode()).hexdigest(), 16) % 10**25).zfill(25)
        qrr = digits + str(mod10_recursive(digits))
        invoice = frappe.get_doc({
            "doctype": "Sales Invoice", "company": COMPANY, "customer": customer, "set_posting_time": 1,
            "posting_date": CUTOFF, "due_date": "2026-07-15", "currency": "CHF", "disable_rounded_total": 1,
            "company_address": company_address, "customer_address": customer_address,
            "custom_clubunio_reference": reference, "custom_clubunio_qrr": qrr, "esr_reference_code": qrr,
            "items": [{"item_code": "CLU-CONTRIBUTION", "qty": 1, "rate": 87.50}],
        }).insert().submit()
        file_count = frappe.db.count("File")
        with patch.object(invoice_print, "site_context", return_value=(site, SITE_ID)), patch.object(
            frappe, "get_request_header", return_value="token synthetic-probe"
        ):
            try:
                render(invoice.name, reference, qrr, "de")
            except frappe.PermissionError:
                pass
            else:
                raise RuntimeError("Unbound actor read the invoice PDF")
            frappe.set_user("clubunio-connector@" + site)
            try:
                render(invoice.name, reference, "1" * 27, "en")
            except frappe.PermissionError:
                pass
            else:
                raise RuntimeError("Wrong QRR was accepted")
            pdf_renderer = invoice_print.get_pdf

            def inspect_standard_pdf(html, options):
                document = BeautifulSoup(html, "html.parser")
                text = document.get_text(" ", strip=True)
                assert representative_name in text and "Bexio Probe Customer" in text
                assert "Musterweg" in text and "4450" in text
                return pdf_renderer(html, options=options)

            with patch.object(invoice_print, "get_pdf", side_effect=inspect_standard_pdf):
                open_pages = {language: render(invoice.name, reference, qrr, language) for language in ("de", "en")}
            assert representative_name not in frappe.db.get_value("Sales Invoice", invoice.name, "address_display")
            frappe.db.set_value("Sales Invoice", invoice.name, "outstanding_amount", 0)
            paid_pages = {language: render(invoice.name, reference, qrr, language) for language in ("de", "en")}
            assert all(paid_pages[lang] >= 1 and open_pages[lang] == paid_pages[lang] + 1 for lang in open_pages), (
                open_pages, paid_pages,
            )
            assert frappe.db.count("File") == file_count
        print(json.dumps({"native_invoice_pdf": True, "open_pdf_pages": open_pages, "paid_pdf_pages": paid_pages,
                          "wrong_qrr_denied": True, "unbound_actor_denied": True, "files_created": False}))
    finally:
        frappe.db.rollback()
        frappe.destroy()


if __name__ == "__main__":
    main()
