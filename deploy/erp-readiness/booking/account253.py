"""Stage 253 only. Prepare a reviewed SRBNB account. Does not commit."""
FIELD = "stock_received_but_not_billed"
TYPE = "Stock Received But Not Billed"
PARENT = "200 - Verbindlichkeiten aus Lieferungen und Leistungen - SVSP"


def require(ok, reason):
    if not ok:
        raise ValueError(reason)


def change(frappe, label, number=None, *, reverse=False):
    require(frappe.local.site == "sv-sissach-erp-pilot.stage.clubunio.com", "Stage host")
    require(str(frappe.conf.clubunio_stage_tenant) == "253", "Stage tenant")
    require(frappe.db.count("Company") == 1, "Company count")
    company = frappe.get_doc("Company", frappe.db.get_value("Company", {}, "name"), for_update=True)
    require(company.abbr == "SVSP" and company.default_currency == "CHF", "Company mismatch")
    require(company.enable_perpetual_inventory, "Inventory mode")
    require(label and label.strip() == label, "Reviewed account label required")
    require(not number or str(number).isdigit(), "Invalid number")
    parent = frappe.get_doc("Account", PARENT)
    require(parent.company == company.name and parent.is_group and not parent.disabled
            and parent.root_type == "Liability", "Parent changed")
    candidates = frappe.get_all("Account", filters={"account_type": TYPE}, pluck="name")
    if reverse:
        require(candidates == [company.get(FIELD)], "Binding changed")
        account = frappe.get_doc("Account", candidates[0], for_update=True)
        require(account.company == company.name and account.parent_account == PARENT
                and account.account_name == label and (account.account_number or None) == number,
                "Account changed")
        require(not frappe.db.exists("GL Entry", {"account": account.name}), "Account used")
        company.db_set(FIELD, "")
        frappe.delete_doc("Account", account.name)
    else:
        require(not candidates and not company.get(FIELD), "Existing SRBNB configuration")
        require(not frappe.db.exists("Account", {"account_name": label}), "Duplicate label")
        if number:
            require(not frappe.db.exists("Account", {"account_number": number}), "Duplicate number")
        account = frappe.get_doc(dict(doctype="Account", account_name=label, company=company.name,
            account_number=number, parent_account=PARENT, account_type=TYPE, account_currency="CHF")).insert()
        company.db_set(FIELD, account.name)
    frappe.clear_document_cache("Company", company.name)
    require((frappe.db.get_value("Company", company.name, FIELD) or "") ==
            ("" if reverse else account.name), "Binding verification failed")
    return account.name
