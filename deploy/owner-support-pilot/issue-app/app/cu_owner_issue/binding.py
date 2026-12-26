"""Pin the caller, namespace, Issue and Customer before ERPNext resets portal fields."""
import re
from uuid import UUID

import frappe

ORIGINS = {
    "owner-interface-dev@example.invalid": ("dev", "https://dev.clubunio.ch"),
    "owner-interface-stage@example.invalid": ("stage", "https://stage.clubunio.com"),
}


def require(condition):
    if not condition:
        frappe.throw(frappe._("Invalid ClubUnio support link"), frappe.PermissionError)


def preserve(doc, method):
    user = frappe.session.user
    if user not in ORIGINS or not doc.is_new():
        return

    env, origin = ORIGINS[user]
    request = frappe.local.request
    require(frappe.local.site == "erp-dev.clubunio.com"
            and doc.doctype == "Issue" and user == doc.owner
            and "ClubUnio Test Owner Interface" in frappe.get_roles(user)
            and not frappe.flags.in_web_form and not doc.via_customer_portal
            and request and request.method == "POST" and request.path == "/api/resource/Issue"
            and request.headers.get("Authorization", "").startswith("token "))
    prefix = f"clubunio:owner:clubunio-{env}:"
    issue = doc.custom_clubunio_owner_reference or ""
    tenant = doc.custom_clubunio_tenant_reference or ""
    ticket = issue.removeprefix(prefix + "ticket:")
    require(issue == prefix + "ticket:" + ticket and re.fullmatch(r"[0-9a-f-]{36}", ticket))
    try:
        canonical = str(UUID(ticket))
    except ValueError:
        canonical = None
    require(ticket == canonical and doc.custom_clubunio_platform_url == origin + "/platform/support?ticket=" + ticket
            and re.fullmatch(prefix + r"tenant:[1-9][0-9]*", tenant))

    if method == "before_validate":
        require(doc.customer and not doc.get("contact") and not doc.get("lead")
                and doc.status in (None, "", "Open") and doc.raised_by in (None, "", user))
        customer = frappe.get_doc("Customer", doc.customer, for_update=True)
        customer.check_permission("read")
        require(customer.custom_clubunio_owner_reference == tenant and not customer.disabled)
        frappe.local.cu_owner_checked = (doc, customer.name, tenant, issue, user)
    elif method == "before_save":
        checked = getattr(frappe.local, "cu_owner_checked", None)
        require(checked and checked[0] is doc and checked[2:] == (tenant, issue, user)
                and doc.customer in (None, "", checked[1]) and doc.raised_by == user and doc.status == "Open")
        doc.customer = checked[1]
        frappe.local.cu_owner_checked = None
