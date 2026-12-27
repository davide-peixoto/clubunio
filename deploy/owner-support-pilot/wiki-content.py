"""Executed by wiki-init.py over stdin on the private wiki bench."""
import json
import os
import sys

import frappe
import requests
from wiki.permissions import can_read_space, can_write_space


def require(ok):
    if not ok:
        raise RuntimeError("Unexpected wiki pilot configuration")


def prepare(config):
    seed = config["mode"] == "seed"
    require(frappe.conf.db_name == config["database"] and frappe.conf.mute_emails
            and frappe.conf.pause_scheduler and set(frappe.get_installed_apps()) == {"frappe", "wiki"})
    frappe.set_user("Administrator")
    frappe.flags.mute_emails = True
    access = [{"role": "Wiki Manager", "permission_level": "Write"}]
    expected_roles = [("Wiki Manager", "Write")]
    if config["mode"] == "verify-readers":
        expected_roles.append(("ClubUnio Wiki Reader", "Read"))
    spaces = {}
    for scope, route in [("platform", "cu-platform"), ("club_staff", "cu-club")]:
        name = frappe.db.get_value("Wiki Space", {"route": route})
        if not name and seed:
            name = frappe.get_doc({"doctype": "Wiki Space", "route": route, "space_name": route,
                                   "roles": access, "allow_contributions": 0, "is_published": 0,
                                   "show_in_switcher": 0, "enable_feedback_collection": 0}).insert().name
        require(name)
        space = frappe.get_doc("Wiki Space", name)
        require(not space.is_published and not space.allow_contributions and space.root_group
                and [(r.role, r.permission_level) for r in space.roles] == expected_roles)
        require(not can_read_space(name, "Guest") and not can_write_space(name, "Guest")
                and can_read_space(name, "Administrator") and can_write_space(name, "Administrator"))
        spaces[scope] = space.root_group

    # Commit only empty, restricted spaces before testing with a transient user.
    # A full rollback also discards post-commit hooks from User.insert().
    if seed:
        frappe.db.commit()
    probe = "kb-reader@example.invalid"
    require(not frappe.db.exists("User", probe))
    frappe.get_doc({"doctype": "User", "email": probe, "first_name": "KB",
                    "send_welcome_email": 0, "user_type": "Website User"}).insert()
    for root in spaces.values():
        space_id = frappe.db.get_value("Wiki Space", {"root_group": root})
        require(not can_read_space(space_id, probe) and not can_write_space(space_id, probe))
    frappe.db.rollback()
    require(not frappe.db.exists("User", probe))

    expected = {"owner_issue_reply": "platform", "club_escalation": "club_staff"}
    seen = set()
    documents = []
    for article in config["articles"]:
        key, locale = article["key"], article["locale"]
        require(expected[key] == article["audience"] and locale in ("de", "en") and (key, locale) not in seen)
        seen.add((key, locale))
        fields = {"parent_wiki_document": spaces[expected[key]], "slug": key.replace("_", "-") + "-" + locale}
        matches = frappe.get_all("Wiki Document", filters=fields, pluck="name")
        if not matches and seed:
            doc = frappe.get_doc({"doctype": "Wiki Document", **fields, "title": article["title"],
                                  "content": article["body"], "is_published": 0}).insert()
            matches = [doc.name]
        require(len(matches) == 1)
        doc = frappe.get_doc("Wiki Document", matches[0])
        require(doc.content == article["body"] and doc.title == article["title"]
                and not doc.is_published and doc.parent_wiki_document == fields["parent_wiki_document"])
        documents.append(doc)
    require(len(seen) == 4)
    if seed:
        frappe.db.commit()
    if config["mode"] in ("verify", "verify-readers"):
        with requests.Session() as client:
            client.trust_env = False
            client.headers["Host"] = config["site"]
            base = "http://127.0.0.1:8000"
            response = client.get(base + "/api/method/ping", timeout=15, allow_redirects=False)
            require(response.status_code == 200 and response.json()["message"] == "pong")
            for doc in documents:
                require(doc.route and frappe.db.get_value("Wiki Space", {
                    "root_group": doc.parent_wiki_document
                }, "main_revision"))
                for path, status in [("/api/resource/Wiki%20Document/" + doc.name, 403),
                                     ("/" + doc.route, 404)]:
                    response = client.get(base + path, timeout=15, allow_redirects=False)
                    require(response.status_code == status)
                    require(all(a["title"] not in response.text and a["body"] not in response.text
                                for a in config["articles"]))


data = json.load(sys.stdin)
os.chdir("/home/frappe/frappe-bench/sites")
frappe.init(site=data["site"], sites_path=".")
frappe.connect()
try:
    prepare(data)
finally:
    frappe.db.rollback()
    frappe.destroy()
print("KB_SITE_OK")
