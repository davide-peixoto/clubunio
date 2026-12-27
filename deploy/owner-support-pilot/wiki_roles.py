"""Run via the isolated Pi wiki bench. No real address, email or public sign-up."""
import json
import sys
from wiki_reader import ARTICLES, ROLE, connect, frappe, read_pages, require, username
from wiki.permissions import can_read_space

env, mode = sys.argv[1:]
require(mode in ("rehearse", "apply", "verify"))
principals = json.load(sys.stdin)
require(0 < len(principals) <= 10 and len(set(principals)) == len(principals))
users = [username(reader) for reader in principals]
connect(env)
try:
    frappe.set_user("Administrator")
    if mode != "verify":
        if not frappe.db.exists("Role", ROLE):
            frappe.get_doc(dict(doctype="Role", role_name=ROLE, desk_access=0)).insert()
        require(not frappe.db.get_value("Role", ROLE, "desk_access"))
        for route, _ in ARTICLES.values():
            name = frappe.db.get_value("Wiki Space", {"route": route})
            space = frappe.get_doc("Wiki Space", name)
            require(not space.is_published and not space.allow_contributions)
            roles = [(r.role, r.permission_level) for r in space.roles]
            if roles == [("Wiki Manager", "Write")]:
                space.append("roles", dict(role=ROLE, permission_level="Read"))
                space.save()
            else:
                require(roles == [("Wiki Manager", "Write"), (ROLE, "Read")])
            require(not can_read_space(name, "Guest"))
        for user in users:
            if not frappe.db.exists("User", user):
                frappe.get_doc(dict(doctype="User", email=user, first_name="ClubUnio",
                                    user_type="Website User", send_welcome_email=0,
                                    roles=[dict(role=ROLE)])).insert()
    require(set(frappe.get_all("Has Role", filters={"role": ROLE, "parenttype": "User"}, pluck="parent")) == set(users))
    for user in users:
        for locale in ("de", "en"):
            require(len(read_pages(user, locale)) == 2)
    require(not frappe.db.count("Email Queue") and not frappe.db.count("Email Account"))
    if mode == "apply":
        frappe.db.commit()
    print(json.dumps(dict(env=env, mode=mode, readers=len(users), pages=4, mail=0)))
finally:
    frappe.db.rollback()
    frappe.destroy()
