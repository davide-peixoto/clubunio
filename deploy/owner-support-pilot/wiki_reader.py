"""Private, read-only Frappe access for the ClubUnio platform Keycloak session."""
import json
import os
from pathlib import Path
import re
import time

import frappe
from nacl.secret import SecretBox
from wiki.permissions import can_read_space, can_write_space, can_contribute_to_space

SITES = {"dev": "kb-dev.clubunio.invalid", "stage": "kb-stage.clubunio.invalid"}
ROLE = "ClubUnio Wiki Reader"
ARTICLES = {"platform": ("cu-platform", "owner-issue-reply"), "club_staff": ("cu-club", "club-escalation")}


def require(ok):
    if not ok:
        raise ValueError("Access denied")


def username(reader):
    require(isinstance(reader, str) and re.fullmatch("[0-9a-f]{64}", reader))
    return "cu-kb-" + reader[:40] + "@example.invalid"


def connect(env):
    os.chdir("/home/frappe/frappe-bench/sites")
    frappe.init(site=SITES[env], sites_path=".")
    frappe.connect()
    require(frappe.conf.db_name == "cu_kb_" + env and frappe.conf.mute_emails
            and frappe.conf.pause_scheduler and set(frappe.get_installed_apps()) == {"wiki", "frappe"})
    frappe.flags.mute_emails = True


def read_pages(user, locale):
    require(locale in ("de", "en"))
    require(frappe.db.get_value("User", user, "enabled"))
    frappe.set_user(user)
    require(ROLE in frappe.get_roles(user) and not frappe.db.get_value("Role", ROLE, "disabled"))
    pages = {}
    for audience, (route, prefix) in ARTICLES.items():
        name = frappe.db.get_value("Wiki Space", {"route": route})
        require(name)
        space = frappe.get_doc("Wiki Space", name)
        require(not space.is_published and not space.allow_contributions and space.root_group
                and not can_read_space(name, "Guest") and can_read_space(name, user)
                and not can_write_space(name, user) and not can_contribute_to_space(name, user))
        slug = f"{prefix}-{locale}"
        rows = frappe.get_all("Wiki Document", filters={"parent_wiki_document": space.root_group, "slug": slug},
                              fields=["name", "title", "content", "is_published", "route"], limit=2)
        require(len(rows) == 1 and not rows[0].is_published and rows[0].route == route + "/" + slug)
        doc = frappe.get_doc("Wiki Document", rows[0].name)
        require(frappe.has_permission("Wiki Document", "read", doc=doc, user=user))
        pages[audience] = {"title": doc.title, "body": doc.content}
    return pages


def response(env, raw, secret):
    box = SecretBox(secret)
    req = json.loads(box.decrypt(raw))
    require(set(req) == {"id", "time", "env", "locale", "reader"} and req["env"] == env
            and re.fullmatch("[0-9a-f]{32}", req["id"]) and abs(time.time() - req["time"]) <= 30)
    user = username(req["reader"])
    try:
        connect(env)
        require(frappe.cache.set("cu-kb:" + env + ":" + req["id"], "1", nx=True, ex=90))
        pages = read_pages(user, req["locale"])
        result = dict(id=req["id"], env=env, locale=req["locale"], pages=pages)
        return bytes(box.encrypt(json.dumps(result, ensure_ascii=False).encode()))
    finally:
        if getattr(frappe.local, "db", None):
            frappe.db.rollback()
        frappe.destroy()


def application(environ, start_response):
    headers = [("Cache-Control", "no-store"), ("Content-Type", "application/octet-stream")]
    try:
        env = os.environ["CU_WIKI_ENV"]
        require(environ["REQUEST_METHOD"] == "POST" and environ["PATH_INFO"] == "/clubunio-kb/" + env
                and not environ["QUERY_STRING"] and environ["CONTENT_TYPE"] == "application/octet-stream")
        length = int(environ["CONTENT_LENGTH"])
        require(40 < length <= 512)
        body = response(env, environ["wsgi.input"].read(length), Path("/run/reader.key").read_bytes())
    except Exception:
        start_response("403 Forbidden", headers)
        return [b""]
    start_response("200 OK", headers)
    return [body]
