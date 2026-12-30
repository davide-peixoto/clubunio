"""Least-privilege connector and personal accounting roles for a new isolated site."""

import re
import secrets


SERVICE_ROLE = "ClubUnio ERP Connector"
ADMIN_ROLE = "ClubUnio Finance Admin"
OFFICE_ROLE = "ClubUnio Finance Office"

MASTER_DOCTYPES = ("Customer", "Supplier", "Address", "Contact")
INVOICE_DOCTYPES = ("Sales Invoice", "Purchase Invoice")
LOOKUP_DOCTYPES = (
    "Company", "Account", "Cost Center", "Customer Group", "Supplier Group", "Item",
    "Item Group", "Territory", "Country", "Currency", "UOM", "Fiscal Year",
)


def ensure_roles(frappe):
    from frappe.permissions import add_permission, get_rights, update_permission_property

    drafts = {doctype: {"read", "select", "create", "write"} for doctype in (*MASTER_DOCTYPES, *INVOICE_DOCTYPES)}
    lookups = {doctype: {"read", "select"} for doctype in LOOKUP_DOCTYPES}
    matrix = {
        SERVICE_ROLE: {**drafts, **lookups},
        OFFICE_ROLE: {
            **lookups,
            **{doctype: {"read", "select"} for doctype in (*MASTER_DOCTYPES, *INVOICE_DOCTYPES)},
            "Bank Account": {"read", "select"},
        },
        ADMIN_ROLE: {
            **lookups, **drafts,
            **{doctype: {"read", "select", "create", "write", "print", "submit", "cancel"} for doctype in INVOICE_DOCTYPES},
            "Bank Account": {"read", "select"},
            "GL Entry": {"read", "report"}, "Journal Entry": {"read", "report"},
        },
    }
    for role, grants in matrix.items():
        if not frappe.db.exists("Role", role):
            frappe.get_doc({
                "doctype": "Role", "role_name": role, "desk_access": 1,
            }).insert(ignore_permissions=True)
        for doctype, actions in grants.items():
            filters = {"parent": doctype, "role": role, "permlevel": 0, "if_owner": 0}
            permission = frappe.db.get_value("Custom DocPerm", filters, "name")
            if not permission:
                permission = add_permission(doctype, role)
            if not permission:
                raise ValueError("Cannot establish accounting role permissions")
            existing = frappe.get_doc("Custom DocPerm", permission)
            for action in get_rights():
                desired = int(action in actions)
                if int(existing.get(action) or 0) != desired:
                    update_permission_property(doctype, role, 0, action, desired, validate=True)
            frappe.clear_cache(doctype=doctype)


def new_credentials():
    return {"api_key": secrets.token_hex(12), "api_secret": secrets.token_hex(24)}


def matches_api_secret(record, expected):
    # Frappe 16.69 stores a one-way value. Only the older API is reversible.
    from frappe.utils import password
    check = getattr(password, "check_api_secret", None)
    if check is not None:
        return check(record.name, expected)
    return secrets.compare_digest(record.get_password("api_secret"), expected)


def create_connector(frappe, site, company, credentials):
    from frappe.permissions import add_user_permission

    user = "clubunio-connector@" + site
    if not re.fullmatch(r"[a-f0-9]{24}", credentials["api_key"]) or not re.fullmatch(
        r"[a-f0-9]{48}", credentials["api_secret"]
    ):
        raise ValueError("Invalid connector credential format")
    if not frappe.db.exists("User", user):
        frappe.get_doc({
            "doctype": "User", "email": user, "first_name": "ClubUnio Connector",
            "enabled": 1, "user_type": "System User", "send_welcome_email": 0,
            "new_password": secrets.token_urlsafe(36),
            "api_key": credentials["api_key"], "api_secret": credentials["api_secret"],
            "roles": [{"role": SERVICE_ROLE}],
        }).insert(ignore_permissions=True)
    record = frappe.get_doc("User", user)
    if (
        record.api_key != credentials["api_key"]
        or not matches_api_secret(record, credentials["api_secret"])
        or not record.enabled
        or {role.role for role in record.roles} != {SERVICE_ROLE}
    ):
        raise ValueError("Unexpected connector account; review before enabling")
    add_user_permission("Company", company, user, is_default=1, hide_descendants=1)
    return user
