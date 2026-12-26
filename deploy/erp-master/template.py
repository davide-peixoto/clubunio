"""Idempotent native setup for the CHF non-VAT ClubUnio isolated profile."""

import json
from pathlib import Path

from contract import request_hash


REFERENCE_FIELD = "custom_clubunio_reference"
REFERENCE_DOCTYPES = ("Customer", "Supplier", "Contact", "Address", "Sales Invoice", "Purchase Invoice")
CHART_PATH = Path(__file__).with_name("ch-club-v1.json")


def ensure_record(frappe, doctype, filters, values):
    matches = frappe.get_all(doctype, filters=filters, pluck="name", limit_page_length=2)
    if len(matches) > 1:
        raise ValueError(f"Ambiguous {doctype}")
    if matches:
        return matches[0]
    return frappe.get_doc({"doctype": doctype, **values}).insert(ignore_permissions=True).name


def seed_company(frappe, data):
    from erpnext.setup.setup_wizard.setup_wizard import setup_complete

    company = data["legal_name"]
    existing = frappe.get_all("Company", fields=["name", "abbr", "default_currency", "country"])
    if existing and existing != [{
        "name": company, "abbr": data["company_abbr"], "default_currency": "CHF", "country": "Switzerland",
    }]:
        raise ValueError("Unexpected existing company in this site")
    started = frappe.db.get_default("clubunio_finance_template_started")
    if existing and started != request_hash(data):
        raise ValueError("Unmanaged company setup")
    if not existing:
        frappe.db.set_default("clubunio_finance_template_started", request_hash(data))
        setup_complete(frappe._dict(
            company_name=company,
            company_abbr=data["company_abbr"],
            country="Switzerland",
            currency="CHF",
            language="en",
            fy_start_date=data["fiscal_year_start"],
            fy_end_date=data["fiscal_year_end"],
            chart_of_accounts="Standard",
            domain="",
        ))
    return company


def seed_chart(frappe, company, language):
    mappings = {}
    for account in json.loads(CHART_PATH.read_text(encoding="utf-8"))["accounts"]:
        candidates = frappe.db.sql(
            "SELECT name FROM tabAccount WHERE company=%s AND root_type=%s "
            "AND is_group=1 AND COALESCE(parent_account,'')=''",
            (company, account["root_type"]), as_list=True,
        )
        if len(candidates) != 1:
            raise ValueError("Could not resolve chart root")
        filters = {"company": company, "account_number": account["number"]}
        name = ensure_record(frappe, "Account", filters, {
            **filters,
            "account_name": account["label"][language],
            "parent_account": candidates[0][0],
            "is_group": 0,
            "account_currency": "CHF",
            "root_type": account["root_type"],
        })
        if frappe.db.get_value("Account", name, "root_type") != account["root_type"]:
            raise ValueError("Account number points to a different account class")
        mappings[account["purpose"]] = name
    return mappings


def add_reference_fields(frappe):
    from frappe.custom.doctype.custom_field.custom_field import create_custom_fields

    additions = {}
    for doctype in REFERENCE_DOCTYPES:
        existing = frappe.get_meta(doctype).get_field(REFERENCE_FIELD)
        if existing and (existing.fieldtype != "Data" or existing.unique != 1 or existing.no_copy != 1):
            raise ValueError("Existing reference field differs from the ClubUnio contract")
        if not existing:
            additions[doctype] = [{
                "fieldname": REFERENCE_FIELD,
                "label": "ClubUnio Reference",
                "fieldtype": "Data",
                "length": 140,
                "no_copy": 1,
                "unique": 1,
                "read_only": 1,
                "set_only_once": 1,
            }]
    sales_invoice = frappe.get_meta("Sales Invoice")
    if not sales_invoice.has_field("esr_reference_code"):
        raise ValueError("Swiss invoice reference field missing")
    qrr = sales_invoice.get_field("custom_clubunio_qrr")
    if qrr and (qrr.fieldtype != "Data" or qrr.unique != 1 or qrr.no_copy != 1):
        raise ValueError("Existing QR reference field differs from the ClubUnio contract")
    if not qrr:
        additions.setdefault("Sales Invoice", []).append({
            "fieldname": "custom_clubunio_qrr",
            "label": "ClubUnio QR Reference",
            "fieldtype": "Data",
            "length": 27,
            "insert_after": "esr_reference_code",
            "no_copy": 1,
            "unique": 1,
            "read_only": 1,
            "set_only_once": 1,
        })
    if additions:
        create_custom_fields(additions, update=False)


def ensure_swiss_budget_dimension(frappe):
    """Fill the ERPNext v16 Budget column omitted by the pinned ONFUSE fixture."""
    from frappe.custom.doctype.custom_field.custom_field import create_custom_field
    from frappe.custom.doctype.property_setter.property_setter import make_property_setter

    dimension = frappe.get_doc("Accounting Dimension", "Steuerziffer CH")
    if dimension.fieldname != "steuerziffer_ch" or dimension.document_type != "Steuerziffer CH":
        raise ValueError("Unexpected Swiss accounting dimension")
    budget = frappe.get_meta("Budget", cached=False)
    field = budget.get_field(dimension.fieldname)
    if field and (field.fieldtype != "Link" or field.options != dimension.document_type):
        raise ValueError("Existing Budget field differs from the Swiss accounting dimension")
    if not field:
        create_custom_field("Budget", {
            "fieldname": dimension.fieldname,
            "label": dimension.label,
            "fieldtype": "Link",
            "options": dimension.document_type,
            "insert_after": "cost_center",
            "depends_on": "eval:doc.budget_against == 'Steuerziffer CH'",
        }, ignore_validate=True)
    options = budget.get_field("budget_against").options.splitlines()
    if dimension.document_type not in options:
        make_property_setter("Budget", "budget_against", "options", "\n".join([*options, dimension.document_type]),
                             "Text", validate_fields_for_doctype=False)
    if not frappe.db.has_column("Budget", dimension.fieldname):
        raise ValueError("Swiss accounting dimension column missing in Budget")


def ensure_service_item(frappe, code, label, account_key, account, company, group):
    item = ensure_record(frappe, "Item", {"item_code": code}, {
        "item_code": code, "item_name": label, "item_group": group,
        "stock_uom": "Nos", "is_stock_item": 0,
        "item_defaults": [{"company": company, account_key: account}],
    })
    defaults = frappe.get_doc("Item", item).item_defaults
    if not any(row.company == company and row.get(account_key) == account for row in defaults):
        raise ValueError("Existing template article has unexpected accounting defaults")
    return item


def apply_template(frappe, data):
    if not frappe.conf.get("mute_emails") or not frappe.conf.get("pause_scheduler"):
        raise ValueError("Template requires muted email and a paused scheduler")
    add_reference_fields(frappe)
    ensure_swiss_budget_dimension(frappe)
    company = seed_company(frappe, data)
    chart = seed_chart(frappe, company, data["language"])
    group = frappe.db.get_value("Item Group", {"name": "Services"}, "name")
    if not group:
        raise ValueError("Missing standard non-stock item group")
    customer_root = frappe.db.get_value("Customer Group", {"is_group": 1, "lft": 1}, "name")
    supplier_root = frappe.db.get_value("Supplier Group", {"is_group": 1, "lft": 1}, "name")
    territory_root = frappe.db.get_value("Territory", {"is_group": 1, "lft": 1}, "name")
    if not customer_root or not supplier_root or not territory_root:
        raise ValueError("Missing accounting party classification roots")
    customer = ensure_record(frappe, "Customer Group", {"customer_group_name": "ClubUnio Customers"}, {
        "customer_group_name": "ClubUnio Customers", "parent_customer_group": customer_root, "is_group": 0,
    })
    supplier = ensure_record(frappe, "Supplier Group", {"supplier_group_name": "ClubUnio Suppliers"}, {
        "supplier_group_name": "ClubUnio Suppliers", "parent_supplier_group": supplier_root, "is_group": 0,
    })
    territory = ensure_record(frappe, "Territory", {"territory_name": "Switzerland"}, {
        "territory_name": "Switzerland", "parent_territory": territory_root, "is_group": 0,
    })
    address_id = "clubunio-site-company-" + data["site_uuid"]
    address = ensure_record(frappe, "Address", {REFERENCE_FIELD: address_id}, {
        "address_title": company, "address_type": "Billing", "address_line1": data["address"]["street"],
        "address_line2": data["address"]["house_number"], "pincode": data["address"]["postal_code"],
        "city": data["address"]["city"], "country": "Switzerland", REFERENCE_FIELD: address_id,
        "links": [{"link_doctype": "Company", "link_name": company}],
    })
    ad = frappe.get_doc("Address", address)
    if not any(link.link_doctype == "Company" and link.link_name == company for link in ad.links):
        raise ValueError("Company address is linked to a different party")
    lang = data["language"]
    income_item = ensure_service_item(
        frappe, "CLU-CONTRIBUTION", "Mitgliederbeitrag" if lang == "de" else "Membership fee",
        "income_account", chart["membership_fees"], company, group,
    )
    expense_item = ensure_service_item(
        frappe, "CLU-EXPENSE", "Spesen" if lang == "de" else "Expenses",
        "expense_account", chart["operating_expense"], company, group,
    )
    settings = frappe.get_doc("System Settings")
    if settings.language != lang or settings.time_zone != "Europe/Zurich":
        settings.language = lang
        settings.time_zone = "Europe/Zurich"
        settings.save()
    website = frappe.get_doc("Website Settings")
    if not website.disable_signup:
        website.disable_signup = 1
        website.save()
    return {
        "company": company, "company_address": address, "territory": territory,
        "customer_group": customer, "item_code": income_item, "income_account": chart["membership_fees"],
        "supplier_group": supplier, "expense_item_code": expense_item,
        "expense_account": chart["operating_expense"], "due_days": 30,
    }
