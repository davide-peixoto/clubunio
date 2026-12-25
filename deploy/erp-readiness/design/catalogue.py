"""Audit / add missing Stage translations. Run with the bench Python in sites."""
import json
import re
import sys
from pathlib import Path

import frappe
from frappe.boot import get_module_sidebars
from frappe.translate import clear_cache, get_all_translations

SITES = {
    253: "sv-sissach-erp-pilot.stage.clubunio.com",
    264: "club-6cb48bac5be54fec9156b7161920c40f.erp-stage.internal",
}
MODULES = {
    "Setup", "Selling", "Buying", "Stock", "Accounts", "Assets", "Projects",
    "Manufacturing", "Quality", "Swiss Finance",
}
# Product names, abbreviations and terms that are also common in German.
SAME = {"QR-IBAN (Bexio)", "Design", "Revision", "frappectl", "CAMT",
        "Dashboard", "Budget", "POS", "CRM", "Bank", "IRS 1099"}
PARAM = re.compile(r"\{[^}]*\}|%[sd]|:\w+")


def require(flag, message):
    if not flag:
        raise ValueError(message)


def user_menus(messages):
    """Check literal Frappe translation calls, including the mobile profile island."""
    base = Path(frappe.get_app_path("frappe"))
    files = set((base / "desk/page/profile").rglob("*.vue"))
    ui = base / "public/js/frappe/ui"
    for folder in ["sidebar", "toolbar", "notifications"]:
        files.update((ui / folder).rglob("*.js"))
    files.update(ui / name for name in [
        "user_settings_dialog.js", "settings_dialog.js", "theme_switcher.js",
        "mobile_nav.js", "keyboard.js",
    ])
    keys = set()
    for path in files:
        keys.update(s for _, s in re.findall(r"""\b__\(\s*(["'])(.+?)\1""", path.read_text()))
    require({"My Settings", "View profile", "No New Notifications", "Manage Dock"} <= keys,
            "Frappe menu source changed")
    # Flow is the name of a Frappe product.
    missing = {s for s in keys if not messages.get(s)} - {"Flow"}
    print(json.dumps(dict(menu_files=len(files), menu_keys=len(keys),
                          my_settings=messages.get("My Settings"), missing_menu_keys=sorted(missing))))
    require(not missing, "Untranslated user menu")


def audit(messages):
    seen = set()
    fields = set()
    for module, data in get_module_sidebars().items():
        if module not in MODULES:
            continue
        for item in data["items"]:
            if item.get("label"):
                seen.add(item["label"])
            if item.get("link_type") == "DocType" and frappe.db.exists("DocType", item["link_to"]):
                for field in frappe.get_meta(item["link_to"]).fields:
                    if field.label and not field.hidden:
                        fields.add((field.label, item["link_to"]))
    for workspace in frappe.get_all("Workspace", filters={"standard": 1, "module": ["in", sorted(MODULES)]}, pluck="name"):
        doc = frappe.get_doc("Workspace", workspace)
        for name in ["shortcuts", "links", "number_cards", "charts", "quick_lists"]:
            seen.update(item.label for item in doc.get(name, []) if item.label)
    seen.update(frappe.get_all("Report", filters={"is_standard": "Yes", "module": ["in", sorted(MODULES)]}, pluck="name"))
    for dt, field in [("Dashboard Chart", "chart_name"), ("Number Card", "label")]:
        seen.update(v for v in frappe.get_all(dt, filters={"is_standard": 1}, pluck=field) if v)
    missing = {s for s in seen if not messages.get(s)}
    missing.update(s for s, dt in fields if not messages.get(s) and not messages.get(f"{s}:{dt}"))
    print(json.dumps(dict(menu_workspace_reports=len(seen), visible_fields=len(fields),
                          unchanged=sorted(missing & SAME), missing=len(missing-SAME))))
    require(not missing-SAME, "Untranslated metadata detected. Check the Stage catalogue.")


def translations(lang):
    # Frappe uses the request locale, not the catalogue argument, for country names.
    previous = frappe.local.lang
    try:
        frappe.local.lang = lang
        return get_all_translations(lang).copy()
    finally:
        frappe.local.lang = previous


def main(tenant, catalogue, write):
    site = SITES[tenant]
    terms = json.loads(Path(catalogue).read_text(encoding="utf-8-sig"))
    frappe.init(site=site)
    frappe.connect()
    try:
        require(frappe.local.site == site and frappe.conf.clubunio_stage_tenant == tenant, "Wrong site")
        if write:
            clear_cache()
        original = translations("de")
        before_en = translations("en")
        inserted = 0
        for key, target in terms.items():
            source, _, context = key.partition(":")
            require(target and sorted(PARAM.findall(source)) == sorted(PARAM.findall(target)), "Bad placeholders")
            if not write or original.get(key):
                continue
            row = dict(language="de", source_text=source, context=context or None)
            if frappe.db.exists("Translation", row):
                continue
            frappe.get_doc(dict(doctype="Translation", **row, translated_text=target)).insert()
            inserted += 1
        if write:
            clear_cache()
        de = translations("de")
        en = translations("en")
        require(before_en == en, "English changed")
        require(all(de.get(k) for k in terms), "German entries missing")
        require(all(de.get(k) == v for k,v in original.items()), "Existing value changed")
        require(all(en.get(k, k.split(":")[0]) == k.split(":")[0] for k in terms), "English fallback changed")
        user_menus(de)
        audit(de)
        print(json.dumps(dict(inserted=inserted, terms=len(terms), english_fallback=True)))
        if write:
            frappe.db.commit()
    except Exception:
        frappe.db.rollback()
        raise
    finally:
        if write:
            clear_cache()
        frappe.destroy()


if __name__ == "__main__":
    main(int(sys.argv[1]), sys.argv[2], sys.argv[3:] == ["--apply"])
