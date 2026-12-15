"""Render a verified ClubUnio invoice and its Swiss payment slip without storing files."""

import base64
from html import escape
from io import BytesIO
from pathlib import Path
import re

from bs4 import BeautifulSoup
import frappe
from frappe.utils.pdf import get_pdf

from clubunio_accounting.finance import cents
from clubunio_accounting.fiscal import validate_fiscal
from clubunio_accounting.sso import AccessDenied, deny, site_context


def render_invoice(invoice):
    address_display = invoice.address_display
    if invoice.customer_address and invoice.customer:
        address = frappe.db.get_value("Address", invoice.customer_address,
                                      ["address_title", "custom_clubunio_reference"], as_dict=True)
        scope = invoice.custom_clubunio_reference.rsplit(":invoice:", 1)[0]
        if (address and address.address_title and re.fullmatch(
            re.escape(scope) + r":recipient-[a-f0-9]{40}:[1-9][0-9]*", address.custom_clubunio_reference or ""
        ) and frappe.db.exists("Dynamic Link", {
            "parenttype": "Address", "parentfield": "links", "parent": invoice.customer_address,
            "link_doctype": "Customer", "link_name": invoice.customer,
        })):
            invoice.address_display = escape(address.address_title) + "<br>" + (address_display or "")
    try:
        html = frappe.get_print("Sales Invoice", invoice.name, print_format="Standard", doc=invoice, no_letterhead=1)
    finally:
        invoice.address_display = address_display
    document = BeautifulSoup(html, "html.parser")
    for resource in document.find_all(["link", "script", "img", "iframe", "object", "embed"]):
        resource.decompose()
    # Inline the compiled stylesheet from the pinned Frappe image. The
    # renderer uses installed fonts and no remote assets.
    bundles = list(Path(frappe.get_app_path("frappe", "public", "dist", "css")).glob("print.bundle.*.css"))
    if len(bundles) == 1 and document.head is not None:
        style = document.new_tag("style")
        style.string = re.sub(r"url\([^)]*\)", "none", bundles[0].read_text(encoding="utf-8"))
        document.head.insert(0, style)
    return get_pdf(str(document), options={"proxy": "http://127.0.0.1:1", "load-error-handling": "ignore",
                                           "load-media-error-handling": "ignore"})


@frappe.whitelist(methods=["POST"])
def invoice_pdf(document, reference, company, total_cents, qr_reference, language, fiscal=None):
    from swiss_accounting_software.attach_pdf import merge_pdf
    from swiss_accounting_software.qr_bill import generate_qr_slip_pdfs, get_payment_reference, get_qr_bill_entries

    try:
        site, _ = site_context()
        if (frappe.session.user != "clubunio-connector@" + site
            or not frappe.get_request_header("Authorization", "").startswith("token ")
            or not isinstance(document, str) or not re.fullmatch(r"[A-Za-z0-9_.-]{1,140}", document)
            or not isinstance(reference, str) or not re.fullmatch(
                r"clubunio:[A-Za-z0-9-]{1,32}:[1-9][0-9]*:(?:invoice|sponsor-invoice):[1-9][0-9]*", reference
            ) or not isinstance(qr_reference, str) or not re.fullmatch(r"[0-9]{27}", qr_reference)
            or type(total_cents) is not int or total_cents <= 0 or language not in ("de", "en")
        ):
            raise AccessDenied
        invoice = frappe.get_doc("Sales Invoice", document)
        invoice.check_permission("read")
        if (invoice.company != company or invoice.custom_clubunio_reference != reference
            or int(invoice.docstatus) != 1 or invoice.currency != "CHF" or invoice.is_return
            or invoice.is_opening == "Yes" or not invoice.disable_rounded_total
            or cents(invoice.grand_total) != total_cents
            or invoice.custom_clubunio_qrr != qr_reference or invoice.esr_reference_code != qr_reference
        ):
            raise AccessDenied
        validate_fiscal(invoice, fiscal)
        outstanding = cents(invoice.outstanding_amount)
        if not 0 <= outstanding <= total_cents:
            raise AccessDenied
        if outstanding and (get_payment_reference(invoice) != qr_reference
                            or sum(cents(row["amount"]) for row in get_qr_bill_entries(invoice)) != outstanding):
            frappe.throw(frappe._("Configure the Swiss QR bill for this company before printing."))

        previous_language = frappe.local.lang
        previous_permission = frappe.flags.ignore_print_permissions
        try:
            frappe.local.lang = invoice.language = language
            # The connector's normal Print permission remains disabled. Only
            # this route has verified the requested document and payment data.
            frappe.flags.ignore_print_permissions = True
            pdf = render_invoice(invoice)
            if outstanding:
                pdf = merge_pdf([BytesIO(part) for part in [pdf, *generate_qr_slip_pdfs(invoice)]])
        finally:
            frappe.flags.ignore_print_permissions = previous_permission
            frappe.local.lang = previous_language
        if not pdf.startswith(b"%PDF-") or len(pdf) > 20_000_000:
            frappe.throw(frappe._("The invoice PDF could not be verified."))
        return {"document": document, "reference": reference, "content": base64.b64encode(pdf).decode("ascii")}
    except AccessDenied:
        deny()
