"""Permission-checked DEV override of the ONFUSE preview conversion."""

import frappe
from frappe.utils.csvutils import escape_formula_injection
from frappe.utils import cint
from frappe.utils.file_manager import save_file
from swiss_accounting_software.camt_erpnext.bank_statement_import import _readable_xml_file

from clubunio_accounting.camt import MAX_BYTES, CamtError, csv_preview


@frappe.whitelist(methods=["POST"])
def convert_xml_to_csv(file, data_import):
    if frappe.conf.get("clubunio_finance_pool") != "clubunio-club-finance-dev":
        frappe.throw(frappe._("CAMT conversion is unavailable for this site."), frappe.PermissionError)
    import_doc = frappe.get_doc("Bank Statement Import", data_import)
    import_doc.check_permission("write")
    attachment = _readable_xml_file(file)
    if not 1 <= cint(attachment.file_size) <= MAX_BYTES:
        frappe.throw(frappe._("The CAMT attachment exceeds the configured size limit."))
    bank = frappe.get_doc("Bank Account", import_doc.bank_account)
    bank.check_permission("read")
    if not bank.is_company_account or bank.disabled or bank.company != import_doc.company or not bank.iban:
        frappe.throw(frappe._("Select an active bank account for this company."))
    currency = frappe.db.get_value("Account", bank.account, "account_currency")
    payload = attachment.get_content(encodings=())
    if isinstance(payload, str):
        payload = payload.encode("utf-8")
    try:
        preview = csv_preview(payload, iban=bank.iban, currency=currency, bank_account=bank.name,
                              company=bank.company, escape=escape_formula_injection)
    except CamtError:
        frappe.throw(frappe._("The selected CAMT statement could not be reconciled with this bank account."))
    # Keep ONFUSE's explicit three-step workflow: convert, review the CSV, then start native import.
    saved = save_file(f"camt-{frappe.generate_hash(length=10)}.csv", preview,
                      import_doc.doctype, import_doc.name, is_private=True, df="import_file")
    return saved.file_url
