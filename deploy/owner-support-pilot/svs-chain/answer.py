"""Test-Pi only. Run in a single transaction, without externally reachable logins."""
import json
import os
import sys

import frappe

code, env, mode = json.load(sys.stdin)
scope = {}
exec(code, scope)
require = scope["require"]
cases = {
    "dev": (4, "ISS-2026-00001", "84cd9815-1548-4d0b-a300-6024d50061bf"),
    "stage": (3, "ISS-2026-00002", "0cda6b8a-82a5-4f8e-8636-908ee1590dcd")
}
tenant, issue, ticket = cases[env]
other = cases["dev" if env == "stage" else "stage"][1]
prefix = "clubunio:owner:clubunio-" + env + ":"
roles = [scope["EDITOR"], scope["PUBLISHER"]]
users = [f"cu-svs-{env}-{label}-20261226@example.invalid" for label in ("qa", "review")]
writer, reviewer = users
reply = scope["REPLY"]
answer = f"[TEST {env.upper()}] Übertragung bestätigt / Transfer confirmed."


def target():
    doc = frappe.get_doc("Issue", issue, for_update=True)
    require(doc.owner == "owner-interface-" + env + "@example.invalid"
            and doc.subject == f"[TEST {env.upper()} 20261226] SV Sissach / ClubUnio Support"
            and doc.custom_clubunio_tenant_reference == prefix + "tenant:" + str(tenant)
            and doc.custom_clubunio_owner_reference == prefix + "ticket:" + ticket
            and doc.customer == f"SV Sissach [ClubUnio {env.upper()}]"
            and frappe.db.get_value("Customer", doc.customer, "custom_clubunio_owner_reference")
            == doc.custom_clubunio_tenant_reference, "Unexpected ticket")
    posts = frappe.get_all("Comment", filters={"reference_doctype": "Issue", "reference_name": issue,
                           "comment_type": "Comment"}, pluck="content")
    require(len(posts) == 1 and "Verify support workflow." in posts[0] and "SVS-LOCAL-ONLY" not in posts[0],
            "Comment scope")
    return doc


def verified():
    row = target()
    responses = frappe.get_all(reply, filters={"issue": issue}, fields=["owner","body","docstatus","visible_to_club"])
    require(row.status == "Closed" and row.priority == "CU-P3" and row.issue_type == "CU-S01-SUPPORT"
            and len(responses) == 1 and responses[0].owner == writer and responses[0].body == answer
            and responses[0].docstatus == 1 and responses[0].visible_to_club, "Unexpected evidence")
    for user in users:
        require(frappe.db.get_value("User", user, "enabled") == 0
                and not frappe.db.exists("User Permission", {"user": user})
                and not frappe.db.exists("Has Role", {"parent": user, "role": ["in", roles]})
                and not frappe.db.exists("DocShare", {"user": user}), "Unexpected grant")
    require(not frappe.db.count("Email Queue"), "Email queued")


def execute():
    scope["guard"](False)
    require("cu_owner_issue" in frappe.get_installed_apps() and mode in ("rehearse","reply","inspect")
            and not frappe.db.count("Email Queue") and not frappe.db.count("Webhook", {"enabled":1})
            and not frappe.db.count("Notification", {"enabled":1, "document_type":["in", ["Issue",reply,"User"]]}),
            "Unexpected site")
    if mode == "inspect":
        verified()
        return
    case = target()
    require(case.status == "Open" and not case.priority and not case.issue_type
            and not frappe.db.exists(reply, {"issue": issue}), "Case already processed")
    approval = {(user, env): role for user, role in zip(users, roles)}
    for user, role in zip(users, roles):
        require(not frappe.db.exists("User",user), "Existing identity")
        frappe.get_doc(dict(doctype="User", email=user, first_name="SVS TEST "+env,
                            send_welcome_email=0, enabled=1)).insert()
        scope["case_scope"](user, role, env, [issue], approved=approval)
        frappe.set_user(user)
        require(frappe.get_list("Issue", pluck="name") == [issue]
                and not frappe.has_permission("Issue", "read", doc=frappe.get_doc("Issue", other))
                and not frappe.has_permission("Payment Entry", "create"), "Scope")
        frappe.set_user("Administrator")
    frappe.set_user(writer)
    case.priority = "CU-P3"
    case.issue_type = "CU-S01-SUPPORT"
    case.save()
    draft = frappe.get_doc(dict(doctype=reply, issue=issue, body=answer, visible_to_club=1)).insert()
    require(not frappe.has_permission(reply, "submit", doc=draft), "Self-approval")
    frappe.set_user(reviewer)
    require(not frappe.has_permission("Issue","write",doc=case)
            and not frappe.has_permission(reply,"create")
            and frappe.get_list(reply, pluck="name") == [draft.name], "Review scope")
    draft.submit()
    require(draft.docstatus == 1 and draft.owner == writer and draft.modified_by == reviewer, "Review")
    frappe.set_user(writer)
    case.reload()
    case.status = "Closed"
    case.save()
    frappe.set_user("Administrator")
    for user, role in zip(users, roles):
        scope["case_scope"](user, role, env, [], approved=approval)
        require(not frappe.has_permission("Issue","read",doc=case,user=user)
                and not frappe.has_permission(reply,"read",doc=draft,user=user), "Revocation")
        account = frappe.get_doc("User", user)
        account.enabled = 0
        account.save()
        for share in frappe.get_all("DocShare", filters={"user": user, "share_doctype": "User", "share_name": user}, pluck="name"):
            frappe.delete_doc("DocShare", share)
    verified()
    if mode == "reply":
        frappe.db.commit()


os.chdir("sites")
frappe.init(site="erp-dev.clubunio.com", sites_path=".")
frappe.connect()
try:
    execute()
    print(env, mode, issue, "OK")
except Exception as exc:
    import traceback
    print(type(exc).__name__,[(frame.name, frame.lineno) for frame in traceback.extract_tb(exc.__traceback__)][-10:])
    sys.exit(1)
finally:
    frappe.db.rollback()
    frappe.destroy()
