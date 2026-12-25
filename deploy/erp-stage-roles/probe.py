"""Stage-only transaction test. Never issue sessions or save test identities."""
import frappe
import secrets
from unittest.mock import patch
from clubunio_accounting import policy253 as policy

frappe.init(site=policy.SITE)
frappe.connect()
policy.verify_company()
with patch.object(frappe, "get_all", return_value=[policy.COMPANY, "Other"]):
    try:
        policy.verify_company()
    except frappe.PermissionError:
        pass
    else:
        raise AssertionError("Second company accepted")
tests = {
    "sales": "Sales Invoice", "purchase": "Purchase Invoice", "bookkeeper": "Payment Entry",
    "stock": "Stock Entry", "projects": "Project", "manufacturing": "Work Order",
    "assets": "Asset", "quality": "Quality Inspection", "admin": "Sales Invoice",
    "erp_admin": "Sales Invoice", "sales,purchase": "Purchase Invoice", "office": None,
}
try:
    for key, dt in tests.items():
        keys = key.split(",")
        roles = policy.expected({"roles": keys})
        user = "clubunio-oidc-test-" + secrets.token_hex(8) + "@" + policy.SITE
        frappe.get_doc(dict(doctype="User",email=user,first_name="Test",enabled=1,
            send_welcome_email=0,user_type="System User",roles=[dict(role=r) for r in roles])).insert(ignore_permissions=True)
        frappe.set_user(user)
        frappe.local.cu253_roles = keys
        assert not ({"Administrator","System Manager"} & set(frappe.get_roles(user)))
        if dt:
            assert frappe.has_permission(dt,"create"),(key,dt)
        if "sales" in keys:
            assert frappe.has_permission("Sales Invoice","create")
        company=frappe.get_doc("Company",policy.COMPANY)
        if key in ("admin","erp_admin","sales","purchase"):
            assert frappe.has_permission("Company","read",doc=company),key
        if key != "erp_admin":
            assert not frappe.has_permission("Company","write",doc=company),key
        if key=="sales":
            assert not frappe.has_permission("Purchase Invoice","read")
        if key=="purchase":
            assert not frappe.has_permission("Sales Invoice","read")
        if key=="office":
            assert not frappe.has_permission("Sales Invoice","write")
        from frappe.boot import get_module_sidebars, get_app_data
        from frappe.desk.doctype.dock.dock import resolve_dock
        info=frappe._dict(module_sidebars=get_module_sidebars(),app_data=get_app_data(),dock=resolve_dock(),entity_module={})
        policy.boot(info)
        visible = set(info.module_sidebars)
        assert ("Setup" in visible)==(key=="erp_admin")
        assert policy.allowed(keys)-{"Swiss Finance"} <= visible,(key, visible)
        for code, shell, invoice in [("sales","Selling","Sales Invoice"),("purchase","Buying","Purchase Invoice")]:
            if code in keys:
                assert invoice in [x.get("link_to") for x in info.module_sidebars[shell]["items"]]
        print(key,sorted(visible),flush=True)
        frappe.set_user("Administrator")
finally:
    frappe.db.rollback()
    frappe.destroy()
