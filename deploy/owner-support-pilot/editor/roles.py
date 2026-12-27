"""Execute via manage.py against the dedicated Wiki sites."""
import sys
import requests
from wiki_editor import *
from frappe.permissions import setup_custom_perms

env, mode = sys.argv[1:]
require(mode in ("rehearse", "apply", "verify"))
users = [username(p) for p in json.load(sys.stdin)]
require(0 < len(users) <= 10 and len(set(users)) == len(users))
connect(env)
try:
    frappe.set_user("Administrator")
    if mode != "verify":
        if not frappe.db.exists("Role", ROLE):
            frappe.get_doc(dict(doctype="Role", role_name=ROLE, desk_access=0)).insert()
            require(not frappe.db.count("Custom DocPerm", {"parent": "Wiki Document"}))
            setup_custom_perms("Wiki Document")
            frappe.get_doc({"doctype": "Custom DocPerm", "parent": "Wiki Document", "parenttype": "DocType",
                            "parentfield": "permissions", "role": ROLE, "read": 1, "write": 1}).insert()
            frappe.clear_cache(doctype="Wiki Document")
        for route, _ in ARTICLES.values():
            space = frappe.get_doc("Wiki Space", {"route": route})
            levels = [(r.role, r.permission_level) for r in space.roles]
            if levels == LEVELS[:2]:
                space.append("roles", dict(role=ROLE, permission_level="Write"))
                space.save()
            else:
                require(levels == LEVELS)
        for user in users:
            if not frappe.db.exists("User", user):
                frappe.get_doc(dict(doctype="User", email=user, first_name="ClubUnio",
                                    user_type="Website User", send_welcome_email=0,
                                    roles=[dict(role=ROLE)])).insert()
    require(set(frappe.get_all("Has Role", filters={"role": ROLE, "parenttype": "User"}, pluck="parent")) == set(users))
    readers = frappe.get_all("Has Role", filters={"role":"ClubUnio Wiki Reader", "parenttype":"User"}, pluck="parent")
    require(len(readers) == len(users) and not set(readers).intersection(users))
    for user in users:
        for scope in ARTICLES:
            for locale in ("de","en"):
                doc, space = page(user, scope, locale)
                if mode == "verify" and user == users[0]:
                    with requests.Session() as client:
                        client.trust_env = False
                        client.headers["Host"] = frappe.local.site
                        for path, status in [("/api/resource/Wiki%20Document/" + doc.name, 403),
                                             ("/" + doc.route, 404)]:
                            r = client.get("http://127.0.0.1:8000" + path, timeout=15, allow_redirects=False)
                            require(r.status_code == status and doc.content not in r.text)
                for reader in readers:
                    require(can_read_space(space.name, reader) and not can_write_space(space.name, reader))
                    require(not frappe.has_permission("Wiki Document", "write", doc=doc, user=reader))
                if mode == "rehearse":
                    req = dict(scope=scope, locale=locale, title=doc.title, body=doc.content + "\n\nDraft probe.",
                               version=version(doc.title, doc.content))
                    require(save(user, req) != req["version"])
                    try:
                        save(user, req)
                    except Conflict:
                        pass
                    else:
                        raise ValueError("Stale update was accepted")
    require(not frappe.db.count("Email Queue") and not frappe.db.count("Email Account"))
    if mode == "apply":
        frappe.db.commit()
    print(json.dumps(dict(env=env, mode=mode, editors=len(users), readers=len(readers), drafts=4, mail=0)))
finally:
    frappe.db.rollback()
    frappe.clear_cache(doctype="Wiki Document")
    frappe.destroy()
