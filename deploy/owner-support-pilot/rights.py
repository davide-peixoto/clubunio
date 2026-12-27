"""Frappe v16 operator roles. The host runner owns the transaction. Never grants user roles."""
import re

import frappe
from frappe.permissions import setup_custom_perms

SITE = "erp-dev.clubunio.com"
API_ROLE = "ClubUnio Test Owner Interface"
EDITOR = "ClubUnio Issue Editor"
PUBLISHER = "ClubUnio Reply Approver"
REPLY = "ClubUnio Support Reply"
TITLES = {
    EDITOR: {"de": "ClubUnio Fallbearbeitung", "en": "ClubUnio issue editor"},
    PUBLISHER: {"de": "ClubUnio Antwortfreigabe", "en": "ClubUnio reply approver"},
}
POLICY = {
    "Issue": {EDITOR: {"read", "write"}, PUBLISHER: {"read"}},
    "Issue Type": {EDITOR: {"select"}},
    "Issue Priority": {EDITOR: {"select"}},
    REPLY: {EDITOR: {"read", "write", "create"}, PUBLISHER: {"read", "write", "submit"}},
}
FLAGS = set("if_owner select read write create delete submit cancel amend mask report export "
            "import share print email impersonate".split())


def require(ok, reason):
    if not ok:
        raise RuntimeError(reason)


def guard(probe):
    if probe:
        require(re.fullmatch(r"erp_owner_probe_[0-9a-f]{12}\.local", frappe.local.site)
                and frappe.conf.db_host == "qa-db" and frappe.conf.pause_scheduler, "Unexpected clone")
    else:
        require(frappe.local.site == SITE, "Unexpected owner site")
    require(frappe.session.user == "Administrator" and not frappe.db.count(
        "Email Account", {"enable_outgoing": 1}), "Expected mail-free Pi")
    frappe.flags.mute_emails = True
    for env in ("dev", "stage"):
        user = "owner-interface-" + env + "@example.invalid"
        require(frappe.db.get_value("User", user, "enabled") and API_ROLE in frappe.get_roles(user),
                "Missing owner account")
    link = frappe.get_meta(REPLY).get_field("issue")
    require(link and link.options == "Issue" and link.reqd and not link.ignore_user_permissions,
            "Issue scope is not inherited")
    for table in ("DocPerm", "Custom DocPerm"):
        require({f.fieldname for f in frappe.get_meta(table).fields if f.fieldtype == "Check"} == FLAGS,
                "Review permission fields")


def acl():
    return {name: sorted((p.role, p.permlevel or 0, tuple(sorted(k for k in FLAGS if p.get(k))))
                         for p in frappe.get_meta(name, cached=False).permissions)
            for name in POLICY}


def original(snapshot):
    return {dt: [row for row in records if row[0] not in TITLES] for dt, records in snapshot.items()}


def case_scope(user, role, env, cases, *, approved, probe=False):
    """Replace one person's complete case list. Only called on the isolated fixture.

    The caller must authenticate and authorise the person independently. The pilot
    runner has no live provisioning path. Never assign a bare role via Desk.
    """
    guard(probe)
    require(user not in {"Administrator", "Guest"} and role in TITLES and env in {"dev", "stage"},
            "Invalid assignment")
    account = frappe.get_doc("User", user, for_update=True)
    require(account.name == user and not account.api_key, "Technical account")
    current = set(frappe.get_roles(user)) - {"All", "Guest", "Desk User", "System User"}
    require(current in (set(), {role}), "Unexpected or conflicting roles")
    require(not frappe.db.exists("DocShare", {"share_doctype": ["in", ["Issue", REPLY]],
                                            "user": user}), "Conflicting shares")
    prior = frappe.get_all("User Permission", filters={"user": user, "allow": "Issue"},
                           fields=["name", "for_value", "apply_to_all_doctypes", "applicable_for"])
    require(bool(prior) == bool(current) and all(v.apply_to_all_doctypes and not v.applicable_for for v in prior),
            "Unmanaged role or scope")
    if cases:
        require(account.enabled and approved.get((user, env)) == role, "Missing owner approval")
        prefix = "clubunio:owner:clubunio-" + env + ":"
        for name in cases:
            doc = frappe.get_doc("Issue", name, for_update=True)
            ref = doc.custom_clubunio_tenant_reference
            require(doc.owner == "owner-interface-" + env + "@example.invalid", "Wrong issue author")
            require((doc.custom_clubunio_owner_reference or "").startswith(prefix + "ticket:"), "Wrong ticket")
            require((ref or "").startswith(prefix + "tenant:"), "Wrong tenant")
            require(doc.customer, "No customer")
            require(frappe.db.get_value("Customer", doc.customer, "custom_clubunio_owner_reference") == ref,
                    "Wrong customer")
    # When the last User Permission is removed, Frappe would grant all cases.
    # Remove the role first, or insert every replacement restriction first.
    if not cases and current:
        account.remove_roles(role)
    for name in set(cases) - {v.for_value for v in prior}:
        frappe.get_doc({"doctype": "User Permission", "user": user, "allow": "Issue",
                        "for_value": name, "apply_to_all_doctypes": 1}).insert()
    for v in prior:
        if v.for_value not in cases:
            frappe.delete_doc("User Permission", v.name)
    if cases and not current:
        account.add_roles(role)
    frappe.clear_cache(user=user)
    require((role in frappe.get_roles(user)) == bool(cases) and set(frappe.get_all(
        "User Permission", filters={"user": user, "allow": "Issue"}, pluck="for_value")) == set(cases),
        "Incomplete case binding")


def install(probe=False, verify=False):
    guard(probe)
    before = acl()
    require(not frappe.db.count("Has Role", {"role": ["in", list(TITLES)]}), "Personal binding needs review")
    present = {role for role in TITLES if frappe.db.exists("Role", role)}
    expected = sorted((dt, role, 0, tuple(sorted(grants)))
                      for dt, roles in POLICY.items() for role, grants in roles.items())
    found = sorted((dt, *row) for dt, records in before.items() for row in records if row[0] in TITLES)
    all_rules = frappe.db.count("Custom DocPerm", {"role": ["in", list(TITLES)]})
    require(not frappe.db.count("DocPerm", {"role": ["in", list(TITLES)]}), "Role collision")
    require((not present and not found and not all_rules and not verify)
            or (present == set(TITLES) and found == expected and all_rules == len(expected)),
            "Existing ACL differs from reviewed policy")
    if not present:
        for role in TITLES:
            frappe.get_doc({"doctype": "Role", "role_name": role, "desk_access": 1, "is_custom": 1}).insert()
        for dt, roles in POLICY.items():
            # A first Custom DocPerm replaces the entire default ACL in Frappe.
            # Preserve effective defaults before appending the two support roles.
            setup_custom_perms(dt)
            for role, grants in roles.items():
                frappe.get_doc({"doctype": "Custom DocPerm", "parent": dt, "parenttype": "DocType",
                                "parentfield": "permissions", "role": role, "permlevel": 0,
                                **{key: int(key in grants) for key in FLAGS}}).insert()
    for role, titles in TITLES.items():
        doc = frappe.get_doc("Role", role)
        require(doc.desk_access and doc.is_custom and not doc.disabled, "Unexpected role flags")
        for locale, title in titles.items():
            fields = {"source_text": role, "language": locale}
            translations = frappe.get_all("Translation", filters=fields, fields=["translated_text", "context"])
            if not translations and not present:
                frappe.get_doc({"doctype": "Translation", **fields, "translated_text": title}).insert()
            else:
                require(len(translations) == 1 and not translations[0].context
                        and translations[0].translated_text == title, "Translation conflict")
    after = acl()
    require(original(after) == original(before), "Existing grants changed")
    require(sorted((dt, *row) for dt, records in after.items() for row in records if row[0] in TITLES)
            == expected, "Role policy mismatch")
    for env in ("dev", "stage"):
        user = "owner-interface-" + env + "@example.invalid"
        require(frappe.has_permission("Issue", "write", user=user) and frappe.has_permission(REPLY, "read", user=user)
                and not any(frappe.has_permission(REPLY, p, user=user) for p in ("create", "write", "submit")),
                "Owner API permission drift")
    require(not frappe.db.count("Has Role", {"role": ["in", list(TITLES)]}), "Unexpected role assignment")
    return {"new_roles": 0 if present else len(TITLES), "new_rules": 0 if present else len(expected),
            "personal_assignments": 0, "effective_acl_preserved": True}
