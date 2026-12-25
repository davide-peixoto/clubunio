"""Access policy for the isolated ERPNext Stage 264 site."""
import frappe

SITE = "club-6cb48bac5be54fec9156b7161920c40f.erp-stage.internal"
COMPANY = 'FC Auenblick Stage'
PROFILES = {
    "office": ("Accounts", "accounting", ["CU264 Read Only"]),
    "bookkeeper": ("Accounts", "accounting", ["Accounts User"]),
    "admin": ("Accounts", "accounting", ["Accounts Manager"]),
    "sales": ("Selling", "selling", ["Sales User", "CU264 Sales"]),
    "purchase": ("Buying", "buying", ["Purchase User", "CU264 Purchase"]),
    "stock": ("Stock", "stock", ["Stock User"]),
    "projects": ("Projects", "projects", ["Projects User"]),
    "manufacturing": ("Manufacturing", "manufacturing", ["Manufacturing User"]),
    "quality": ("Quality", "quality", ["Quality Manager"]),
    "assets": ("Assets", "assets", ["CU264 Assets"]),
}
MANAGERS = {"Sales Manager", "Purchase Manager", "Stock Manager", "Projects Manager",
            "Manufacturing Manager", "Item Manager", "CU264 ERP Admin"}
MANAGED = MANAGERS | {r for _, _, roles in PROFILES.values() for r in roles} | {"ClubUnio Finance Admin", "ClubUnio Finance Office"}


def verify_company():
    if (frappe.local.site != SITE or frappe.conf.clubunio_stage_tenant != 264
            or frappe.get_all("Company", pluck="name", limit_page_length=2) != [COMPANY]):
        raise frappe.PermissionError


def selected(row):
    keys = row.get("roles", [row.get("profile", row.get("role"))])
    if not isinstance(keys, list) or not keys or any(
        not isinstance(k, str) or (k not in PROFILES and k != "erp_admin") for k in keys
    ):
        raise frappe.PermissionError
    return keys


def verify_reader():
    """Fail closed on grants from operator reruns or local Role Manager edits."""
    role = PROFILES["office"][2][0]
    denied = ("create","write","delete","submit","cancel","amend","share","import","export","email","report")
    required = {"Company","Sales Invoice","Purchase Invoice","Payment Entry","Journal Entry","GL Entry"}
    for table in ("Custom DocPerm","DocPerm"):
        for grant in frappe.get_all(table, filters={"role":role}, fields=["*"]):
            if any(grant.get(k) for k in denied):
                raise frappe.PermissionError
            if table=="Custom DocPerm" and grant.read and not grant.permlevel:
                required.discard(grant.parent)
    if required:
        raise frappe.PermissionError
    for grant in frappe.get_all("Custom DocPerm", filters={"role":"All","parent":["in",["Address","Contact"]]},
                                fields=["*"]):
        if any(grant.get(k) for k in denied):
            raise frappe.PermissionError


def expected(row):
    keys = selected(row)
    if "office" in keys or "erp_admin" in keys:
        verify_reader()
    if "erp_admin" in keys:
        return MANAGERS | {r for _, _, roles in PROFILES.values() for r in roles}
    return {role for key in keys for role in PROFILES[key][2]}


def landing(row):
    keys = selected(row)
    if "erp_admin" in keys:
        return "/desk/setup/home"
    for key, (shell, workspace, _) in PROFILES.items():
        if key in keys:
            return f"/desk/{shell.lower()}/{workspace}"
    raise frappe.PermissionError


def allowed(keys):
    if "erp_admin" in keys:
        return {"Setup", "Swiss Finance"} | {v[0] for v in PROFILES.values()}
    result = {PROFILES[k][0] for k in keys}
    if {"admin", "bookkeeper"}.intersection(keys):
        result.add("Swiss Finance")
    return result


def boot(info):
    if not frappe.session.user.startswith("clubunio-oidc-"):
        return
    verify_company()
    keys = frappe.local.cu264_roles
    visible = allowed(keys)
    info.module_sidebars = {k: v for k, v in info.module_sidebars.items() if k in visible}
    def filter_rows(rows):
        return [i for i in rows if i.get("link_type") == "Sidebar" and i.get("link_to") in visible]
    info.dock = {k: filter_rows(rows) for k, rows in info.dock.items()}
    for app in info.app_data:
        app["dock"] = filter_rows(app.get("dock") or [])
        if app["app_name"] == "erpnext":
            app["app_route"] = landing({"roles": keys})
        elif app["app_name"] != "swiss_accounting_software" or "Swiss Finance" not in visible:
            app["on_apps_screen"] = False
    if info.home_shell not in visible:
        info.home_shell = next((x for x in info.module_sidebars if x != "Swiss Finance"), None)
    info.entity_module = {k: v for k, v in info.entity_module.items() if v in visible}


def company_guard(doc, method=None, *args, **kwargs):
    if frappe.local.site == SITE and (doc.name != COMPANY or doc.is_new() or method in ("on_trash", "before_rename")):
        raise frappe.PermissionError


def setup_permission(doc, user=None, ptype=None, **kwargs):
    user = user or frappe.session.user
    if user.startswith("clubunio-oidc-") and "CU264 ERP Admin" not in frappe.get_roles(user):
        if doc.doctype == "Company" and ptype in ("read", "select"):
            return True
        return False
    return True
