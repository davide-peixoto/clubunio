"""Frappe v16 Stage-only navigation. Resolve both source and active language labels."""
import json

import frappe


def restricted():
    return (frappe.session.user.startswith("clubunio-oidc-")
            and not any(role in frappe.get_roles() for role in ("CU253 ERP Admin","CU264 ERP Admin")))


def filter_sidebar(rows):
    labels = {"Setup", frappe._("Setup")}
    skip = False
    for row in rows:
        if not row.get("child"):
            skip = row.get("type") == "Section Break" and row.get("label") in labels
        if not skip:
            yield row


def boot(info):
    if not restricted():
        return
    for sidebar in info.module_sidebars.values():
        sidebar["items"] = list(filter_sidebar(sidebar.get("items") or []))
    workspaces = info.get("workspaces") or {}
    for page in workspaces.get("pages", []):
        raw = page.get("content")
        if not page.get("public") or not raw:
            continue
        rows = json.loads(raw) if isinstance(raw, str) else raw
        kept = [r for r in rows if not (r.get("type") == "card" and
                (r.get("data") or {}).get("card_name") == "Setup")]
        page["content"] = json.dumps(kept) if isinstance(raw,str) else kept


@frappe.whitelist()
@frappe.read_only()
def desktop(page: str):
    from frappe.desk.desktop import get_desktop_page
    config = get_desktop_page(page)
    if restricted() and json.loads(page).get("public") and config.get("cards"):
        config["cards"]["items"] = [card for card in config["cards"]["items"]
                                   if card.get("label") not in {"Setup",frappe._("Setup")}]
    return config
