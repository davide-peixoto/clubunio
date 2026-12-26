"""Additive Issue lookups for the shared DEV/Stage owner site.

The caller owns the transaction. Roll back on any exception. After commit
keep the records (including translations) to preserve linked Issues.
"""

SITE = "erp-dev.clubunio.com"

# The Link control for Issue Type shows the raw identifier on this site.
# Keep searchable, locale-independent keys and a bilingual description.
TYPES = {
    "CU-S01-SUPPORT": ("Allgemeine Supportanfrage", "General support"),
    "CU-S02-LOGIN": ("Anmeldung und Benutzerverwaltung", "Sign-in and user management"),
    "CU-S03-MEMBERS": ("Mitgliederverwaltung", "Member management"),
    "CU-S04-TEAMS": ("Mannschaften und Spielbetrieb", "Teams and matches"),
    "CU-S05-FINANCE": ("Finanzen und Buchhaltung", "Finance and accounting"),
    "CU-S06-APP": ("Mobile App", "Mobile app"),
    "CU-S07-CMS": ("Website und CMS", "Website and CMS"),
    "CU-S08-API": ("Schnittstellen und Integrationen", "Interfaces and integrations"),
    "CU-S09-INCIDENT": ("Technische Störung", "Technical incident"),
    "CU-S10-SECURITY": ("Datenschutz und Sicherheit", "Privacy and security"),
    "CU-S11-FEATURE": ("Erweiterungswunsch", "Feature request"),
    "CU-S12-ONBOARDING": ("Einführung und Migration", "Onboarding and migration"),
    "CU-S13-BILLING": ("Vertrag und Abrechnung", "Contracts and billing"),
}
PRIORITIES = {
    "CU-P1": ("Kritisch", "Critical"),
    "CU-P2": ("Hoch", "High"),
    "CU-P3": ("Normal", "Normal"),
    "CU-P4": ("Niedrig", "Low"),
}


def _guard(frappe):
    if frappe.local.site != SITE:
        raise RuntimeError("Unexpected support site")
    for env in ("dev", "stage"):
        if not frappe.db.get_value("User", f"owner-interface-{env}@example.invalid", "enabled"):
            raise RuntimeError("Missing DEV/Stage owner interface")
    issue = frappe.get_meta("Issue")
    for field, target in (("issue_type", "Issue Type"), ("priority", "Issue Priority")):
        link = issue.get_field(field)
        meta = frappe.get_meta(target)
        if not link or link.fieldtype != "Link" or link.options != target:
            raise RuntimeError(f"Unexpected Issue link: {field}")
        if meta.autoname.lower() != "prompt" or not meta.has_field("description"):
            raise RuntimeError(f"Unexpected lookup schema: {target}")


def _missing(frappe):
    pending = []
    labels = {}
    for doctype, catalogue in (("Issue Type", TYPES), ("Issue Priority", PRIORITIES)):
        expected = {}
        for key, (de, en) in catalogue.items():
            expected[key] = f"{de} / {en}"
            labels[key, "de"] = f"{key} · {de}"
            labels[key, "en"] = f"{key} · {en}"
        rows = frappe.get_all(doctype, filters={"name": ["in", list(catalogue)]},
                              fields=["name", "description"])
        for row in rows:
            if row.name not in expected or expected.pop(row.name) != row.description:
                raise RuntimeError(f"Conflicting {doctype} record")
        for name, description in expected.items():
            pending.append({"doctype": doctype, "name": name, "description": description})

    rows = frappe.get_all("Translation", filters={
        "source_text": ["in", [*TYPES, *PRIORITIES]], "language": ["in", ["de", "en"]]
    }, fields=["source_text", "language", "translated_text", "context"])
    for row in rows:
        key = (row.source_text, row.language)
        if row.context or key not in labels or labels.pop(key) != row.translated_text:
            raise RuntimeError("Conflicting or duplicate support translation")
    for (source, language), value in labels.items():
        pending.append({"doctype": "Translation", "source_text": source,
                        "language": language, "translated_text": value})
    return pending


def run(frappe, mode):
    if mode not in ("check", "apply", "verify"):
        raise ValueError("Unknown support mode")
    _guard(frappe)
    pending = _missing(frappe)
    inserted = 0
    if mode == "apply" and pending:
        for row in pending:
            frappe.get_doc(row).insert()
            inserted += 1
        pending = _missing(frappe)
    if mode != "check" and pending:
        raise RuntimeError("Incomplete support catalogue")
    return {"issue_types": len(TYPES), "priorities": len(PRIORITIES),
            "translations": 2 * (len(TYPES) + len(PRIORITIES)),
            "missing": len(pending), "inserted": inserted}
