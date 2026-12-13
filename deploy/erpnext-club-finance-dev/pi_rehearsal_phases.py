"""Read, replace and test extensions inside a restored, disconnected DEV finance bench."""

import csv
import hashlib
import importlib.metadata
import io
import json
import os
from pathlib import Path
import re
import sys
import tarfile
from tempfile import TemporaryDirectory
from types import SimpleNamespace

import frappe
from frappe.installer import install_app, remove_from_installed_apps
from frappe.migrate import SiteMigration

from contract import POOL
from permissions import OFFICE_ROLE, ensure_roles
from swiss_reference import create_snapshot, transfer
from template import ensure_swiss_budget_dimension


WORK = Path("/work")
LEGACY = "erpnextswiss"
NEW = "swiss_accounting_software"
CLUBUNIO = "clubunio_accounting"
BASE = ["frappe", "erpnext"]
QRR = "210000000003139471430009017"
DOCUMENTS = {
    "Company": ("name", "company_name", "abbr", "default_currency"),
    "Account": ("name", "company", "account_name", "account_type", "parent_account", "account_number"),
    "Bank Account": ("name", "bank", "company", "account", "iban", "is_company_account", "disabled"),
    "Customer": ("name", "customer_name", "customer_type", "disabled"),
    "Supplier": ("name", "supplier_name", "supplier_type", "disabled"),
    "Sales Invoice": ("name", "company", "docstatus", "customer", "currency", "posting_date", "grand_total", "outstanding_amount"),
    "Purchase Invoice": ("name", "company", "docstatus", "supplier", "currency", "posting_date", "grand_total", "outstanding_amount"),
    "Sales Invoice Item": ("name", "parent", "item_code", "qty", "rate", "amount", "idx"),
    "Purchase Invoice Item": ("name", "parent", "item_code", "qty", "rate", "amount", "idx"),
    "Payment Entry": ("name", "company", "docstatus", "party", "posting_date", "paid_amount", "received_amount", "reference_no"),
    "GL Entry": ("name", "company", "account", "posting_date", "debit", "credit", "voucher_type", "voucher_no", "is_cancelled"),
    "Payment Ledger Entry": ("name", "company", "account", "posting_date", "amount", "voucher_type", "voucher_no", "delinked"),
    "Bank Transaction": ("name", "company", "bank_account", "date", "deposit", "withdrawal", "reference_number", "status"),
    "File": ("name", "file_name", "file_url", "content_hash", "is_private", "attached_to_name", "attached_to_doctype"),
}


def attach(site):
    if not re.fullmatch(r"(migration|rollback)-[0-9a-f]{32}\.localhost", site):
        raise ValueError("Unexpected rehearsal site name")
    frappe.init(site)
    if (frappe.conf.get("clubunio_finance_pool") != POOL or frappe.conf.get("db_host") != "db"
        or not frappe.conf.get("pause_scheduler") or not frappe.conf.get("mute_emails")
        or not re.fullmatch(r"probe_[0-9a-f]{20}", frappe.conf.db_name)):
        raise ValueError("Refusing non-isolated ERP database")
    frappe.connect()
    frappe.set_user("Administrator")


def restore_files(site):
    with tarfile.open("/rehearsal/site-files.tar.gz") as archive:
        for member in archive.getmembers():
            if not (member.isdir() or member.isreg()):
                raise ValueError("Unexpected non-regular file in source attachment backup")
            if not (member.name in {"public", "private", "public/files", "private/files"}
                    or member.name.startswith(("public/files/", "private/files/"))):
                raise ValueError("Unexpected attachment backup path")
        archive.extractall(site, filter="data")


def doc_proof(doctype, fields):
    rows = frappe.get_all(doctype, fields=list(fields), order_by="name asc", limit_page_length=0)
    payload = json.dumps(rows, default=str, sort_keys=True, ensure_ascii=True, separators=(",", ":")).encode()
    return {"rows": len(rows), "sha256": hashlib.sha256(payload).hexdigest()}


def business_proof():
    return {doctype: doc_proof(doctype, fields) for doctype, fields in DOCUMENTS.items()}


def file_proof(site):
    result = {}
    for base in ("public/files", "private/files"):
        for path in sorted((Path(site) / base).rglob("*")):
            if path.is_file():
                with path.open("rb") as handle:
                    result[str(path.relative_to(site))] = hashlib.file_digest(handle, "sha256").hexdigest()
    return result


def legacy_tables():
    modules = frappe.get_all("Module Def", filters={"app_name": LEGACY}, pluck="name")
    doctypes = frappe.get_all("DocType", filters={"module": ["in", modules], "issingle": 0}, pluck="name")
    return sorted(doctype for doctype in doctypes
                  if re.fullmatch(r"[a-zA-Z0-9 _-]{1,140}", doctype) and frappe.db.table_exists(doctype))


def legacy_proof(names):
    return {doctype: frappe.db.count(doctype) for doctype in names}


def before(forward, rollback):
    common = {}
    for site in (forward, rollback):
        restore_files(site)
        attach(site)
        try:
            if set(frappe.get_installed_apps()) != set(BASE + [LEGACY]):
                raise ValueError("Live source app inventory differs from approved snapshot")
            current = business_proof(), file_proof(site)
            if not common:
                common = current
                legacy = legacy_proof(legacy_tables())
            elif common != current:
                raise ValueError("Independent rollback restoration differs at baseline")
        finally:
            frappe.destroy()
    attach(forward)
    try:
        qr = create_snapshot(frappe, WORK / "references.json")
        if qr["conflicts"]:
            raise ValueError("Swiss reference snapshot contains a conflict requiring review")
        # Removes app hooks and installed-app registration without dropping legacy data.
        remove_from_installed_apps(LEGACY)
        if frappe.get_installed_apps() != BASE or legacy_proof(legacy) != legacy:
            raise ValueError("Legacy deregistration changed application data")
    finally:
        frappe.destroy()
    (WORK / "baseline.json").write_text(json.dumps({
        "documents": common[0], "files": common[1], "legacy": legacy, "references": qr
    }))


def create_row(doctype, name, **fields):
    record = frappe.get_doc({"doctype": doctype, "name": name, **fields})
    record.db_insert()
    return record


def qr_fixture():
    from swiss_accounting_software.qr_bill import generate_qr_slip_pdf, get_payment_reference

    token = frappe.generate_hash(length=12)
    club, payer, account = f"QR Proof {token}", f"QR Payer {token}", f"QR Account {token}"
    create_row("Company", club, company_name=club, abbr=token[:4], default_currency="CHF", country="Switzerland")
    create_row("Address", club, address_type="Billing", address_line1="Musterstrasse", address_line2="1",
               city="Basel", pincode="4000", country="Switzerland")
    create_row("Address", payer, address_type="Billing", address_line1="Musterweg", address_line2="2",
               city="Sissach", pincode="4450", country="Switzerland")
    create_row("Bank Account", account, account_name=account, company=club, is_company_account=1, iban="CH4431999123000889012")
    create_row("Swiss QR Bill Settings", club, company=club, bank_account=account, qr_code_type="QRR")
    invoice = frappe.get_doc({
        "doctype": "Sales Invoice", "name": "QRPROOF-" + token, "company": club, "company_address": club,
        "customer": payer, "customer_name": payer, "customer_address": payer,
        "posting_date": "2026-12-13", "currency": "CHF", "outstanding_amount": "123.45",
        "esr_reference_code": QRR,
    })
    if get_payment_reference(invoice) != QRR:
        raise ValueError("Generated QR bill did not use the migrated reference")
    sizes = {}
    for language in ("de", "en"):
        invoice.language = language
        result = generate_qr_slip_pdf(invoice)
        if not result.startswith(b"%PDF-") or len(result) < 500:
            raise ValueError("Native QR output was not a nonempty PDF")
        sizes[language] = len(result)
    return sizes


def office_camt_preview(workspace, bank, statement):
    from frappe.handler import execute_cmd
    from frappe.permissions import add_user_permission

    email = f"{frappe.generate_hash(length=12)}@preview.localhost"
    frappe.get_doc({
        "doctype": "User", "email": email, "first_name": "CAMT Probe",
        "enabled": 1, "user_type": "System User", "send_welcome_email": 0,
        "roles": [{"role": OFFICE_ROLE}],
    }).insert(ignore_permissions=True)
    add_user_permission("Company", bank.company, email, is_default=1, hide_descendants=1)
    outside_company = frappe.db.get_value("Company", {"name": ["!=", bank.company]}, "name")
    outside_bank = create_row("Bank Account", bank.name + "-other", company=outside_company,
                              is_company_account=1, account=bank.account, iban=bank.iban)
    method = "clubunio_accounting.camt_endpoint.preview_statement"
    start = "erpnext.accounts.doctype.bank_statement_import.bank_statement_import.form_start_import"
    tables = ("File", "Bank Statement Import", "Bank Transaction", "Payment Entry", "GL Entry")
    baseline = {kind: frappe.db.count(kind) for kind in tables}
    session_form = frappe.local.form_dict
    frappe.set_user(email)
    try:
        frappe.local.form_dict = frappe._dict(bank_account=bank.name, statement=statement)
        preview = execute_cmd(method)
        deny_requests = (
            (method, {"bank_account": outside_bank.name, "statement": statement}),
            (start, {"data_import": workspace.name}),
        )
        for blocked, arguments in deny_requests:
            frappe.local.form_dict = frappe._dict(arguments)
            try:
                execute_cmd(blocked)
            except frappe.PermissionError:
                pass
            else:
                raise ValueError("Finance Office accessed another company or started a native bank import")
        for doctype in ("Bank Account", "Bank Statement Import", "Bank Transaction", "Payment Entry"):
            if any(frappe.has_permission(doctype, action) for action in ("create", "write", "submit", "cancel")):
                raise ValueError("Finance Office has unexpected banking mutation permissions")
    finally:
        frappe.set_user("Administrator")
        frappe.local.form_dict = session_form
    if {kind: frappe.db.count(kind) for kind in tables} != baseline:
        raise ValueError("Office CAMT preview wrote a File or financial transaction")
    return next(csv.DictReader(io.StringIO(preview)))["Reference Number"] == QRR


def camt_fixture(family, *, stock=False):
    from frappe.handler import execute_cmd
    from frappe.utils.file_manager import save_file
    from swiss_accounting_software.camt_erpnext import bank_statement_import as target

    container, item = ("BkToCstmrDbtCdtNtfctn", "Ntfctn") if family == "054" else ("BkToCstmrStmt", "Stmt")
    content = f"""<Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.{family}.001.08">
    <{container}><{item}><Acct><Id><IBAN>CH4431999123000889012</IBAN></Id></Acct>
    <Ntry><Amt Ccy="CHF">123.45</Amt><CdtDbtInd>CRDT</CdtDbtInd><BookgDt><Dt>2026-12-13</Dt></BookgDt>
    <NtryDtls><TxDtls><Refs><AcctSvcrRef>REFERENCE</AcctSvcrRef></Refs><Amt Ccy="CHF">123.45</Amt>
    <CdtDbtInd>CRDT</CdtDbtInd><RltdPties><Dbtr><Pty><Nm>DEV Probe</Nm></Pty></Dbtr></RltdPties>
    <RmtInf><Strd><CdtrRefInf><Ref>{QRR}</Ref></CdtrRefInf></Strd></RmtInf>
    </TxDtls></NtryDtls></Ntry></{item}></{container}></Document>""".encode()
    token = "CAMT-Probe-" + frappe.generate_hash(length=12)
    company = create_row("Company", token, company_name=token, abbr=token[-5:], default_currency="CHF",
                         country="Switzerland")
    ledger = create_row("Account", token, company=company.name, account_name=token, account_currency="CHF",
                        account_type="Bank", root_type="Asset", report_type="Balance Sheet")
    institute = create_row("Bank", token, bank_name=token)
    bank = create_row("Bank Account", token, bank=institute.name, account_name=token, company=company.name,
                      is_company_account=1, disabled=0, account=ledger.name, iban="CH4431999123000889012")
    workspace = create_row("Bank Statement Import", token, bank=institute.name, bank_account=bank.name,
                           company=company.name, reference_doctype="Bank Transaction", import_type="Insert New Records",
                           template_options='{"column_to_field_map": {}}')
    original = save_file(f"{token}.xml", content, workspace.doctype, workspace.name, is_private=True)
    method = "swiss_accounting_software.camt_erpnext.bank_statement_import.convert_xml_to_csv"
    frappe.local.request = SimpleNamespace(method="POST")
    frappe.local.form_dict = frappe._dict(file=original.file_url, data_import=workspace.name)
    financial = {kind: frappe.db.count(kind) for kind in ("Bank Transaction", "Payment Entry", "GL Entry")}
    try:
        if not stock:
            frappe.set_user("Guest")
            try:
                execute_cmd(method)
            except frappe.PermissionError:
                pass
            else:
                raise ValueError("Guest was permitted to convert a private CAMT attachment")
            finally:
                frappe.set_user("Administrator")
                frappe.local.form_dict = frappe._dict(file=original.file_url, data_import=workspace.name)
        output = target.convert_xml_to_csv(**frappe.local.form_dict) if stock else execute_cmd(method)
        if not output.startswith("/private/files/"):
            raise ValueError("CAMT preview was not written privately")
        file_doc = frappe.get_doc("File", {"file_url": output, "attached_to_name": workspace.name})
        data = file_doc.get_content(encodings=())
        parsed = list(csv.DictReader(io.StringIO(data.decode() if isinstance(data, bytes) else data)))
        office_preview = False
        if not stock:
            columns = workspace.get_preview_from_template(output, None)["columns"]
            if "Bank Account" not in json.dumps(columns):
                raise ValueError("Native Bank Statement Import did not recognise the CAMT review CSV")
            if family == "054":
                office_preview = office_camt_preview(workspace, bank, content.decode())
                if not office_preview:
                    raise ValueError("Finance Office CAMT preview changed the payment reference")
        if {kind: frappe.db.count(kind) for kind in financial} != financial:
            raise ValueError("CAMT preview created financial transactions")
    finally:
        frappe.db.rollback()
    if not parsed:
        return {"rows": 0, "reference_intact": False}
    if len(parsed) != 1 or parsed[0]["Deposit"] != "123.45" or parsed[0]["Date"] != "2026-12-13":
        raise ValueError("Native CAMT fixture changed amount, date, or transaction count")
    return {"rows": 1, "reference_intact": parsed[0]["Reference Number"] == QRR,
            "native_preview": not stock, "guest_denied": not stock, "office_preview": office_preview}


def after(site):
    baseline = json.loads((WORK / "baseline.json").read_text())
    attach(site)
    try:
        if frappe.get_installed_apps() != BASE:
            raise ValueError("Legacy app was not deregistered in the forward copy")
        SiteMigration(skip_search_index=True).run(site)
    finally:
        frappe.destroy()
    attach(site)
    try:
        install_app(NEW)
        install_app(CLUBUNIO)
        if set(frappe.get_installed_apps()) != set(BASE + [NEW, CLUBUNIO]):
            raise ValueError("Unexpected migrated app list")
        budget_column_before = frappe.db.has_column("Budget", "steuerziffer_ch")
        ensure_swiss_budget_dimension(frappe)
        ensure_roles(frappe)
        first = transfer(frappe, WORK / "references.json", baseline["references"]["manifest_sha256"])
        repeat = transfer(frappe, WORK / "references.json", baseline["references"]["manifest_sha256"])
        if repeat["updated"]:
            raise ValueError("QR reference reassignment was not idempotent")
        frappe.db.commit()
        if business_proof() != baseline["documents"] or file_proof(site) != baseline["files"]:
            raise ValueError("Business documents or attachments changed during upgrade")
        if legacy_proof(baseline["legacy"]) != baseline["legacy"]:
            raise ValueError("Legacy module table counts changed during upgrade")
        proof = {
            "native_forward_restore": True, "independent_native_rollback_restore": True,
            "protected_document_counts": {doctype: value["rows"] for doctype, value in baseline["documents"].items()},
            "legacy_tables_retained": len(baseline["legacy"]), "attachment_files_retained": len(baseline["files"]),
            "reference_transfer": {"invoice_count": first["invoice_count"], "updated": first["updated"]},
            "reference_replay": {"invoice_count": repeat["invoice_count"], "updated": repeat["updated"]},
            "versions": {package: importlib.metadata.version(package) for package in BASE + [NEW]},
            "budget_steuerziffer_ch_before": budget_column_before,
            "budget_steuerziffer_ch_after": frappe.db.has_column("Budget", "steuerziffer_ch"),
        }
        proof["qr_pdf_de_en"] = qr_fixture()
        frappe.db.rollback()
        attachments = Path(site).resolve() / "private" / "files"
        with TemporaryDirectory(dir=attachments.parent) as isolated:
            original = Path(isolated) / "restored"
            attachments.rename(original)
            try:
                attachments.mkdir()
                proof["stock_camt_053"] = camt_fixture("053", stock=True)
                for family in ("053", "054"):
                    proof[f"camt_{family}"] = camt_fixture(family)
                    if not proof[f"camt_{family}"]["reference_intact"]:
                        raise ValueError("CAMT conversion failed to preserve the reference")
            finally:
                if attachments.exists():
                    attachments.rename(Path(isolated) / "fixtures")
                original.rename(attachments)
        changed = sorted(doctype for doctype, values in business_proof().items()
                         if values != baseline["documents"][doctype])
        if changed:
            raise ValueError(f"Synthetic QR/CAMT fixtures changed these tables: {', '.join(changed)}")
        if file_proof(site) != baseline["files"]:
            raise ValueError("Synthetic QR/CAMT fixtures changed site attachments")
        (WORK / "evidence.json").write_text(json.dumps(proof))
    finally:
        frappe.db.rollback()
        frappe.destroy()


if __name__ == "__main__":
    os.umask(0o077)
    if sys.argv[1] == "before":
        before(*sys.argv[2:])
    elif sys.argv[1] == "after":
        after(*sys.argv[2:])
    else:
        raise ValueError("Unknown rehearsal phase")
