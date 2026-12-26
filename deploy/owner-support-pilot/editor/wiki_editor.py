"""Only edit four private draft pages through an authenticated server request."""
import hashlib
import json
import os
from pathlib import Path
import re
import time

import frappe
from nacl.secret import SecretBox
from wiki.permissions import can_read_space, can_write_space
from wiki.api.wiki_space import flush_pending_revision_syncs, lock_wiki_space

ROLE = "ClubUnio Wiki Editor"
ARTICLES = {"platform": ("cu-platform", "owner-issue-reply"), "club_staff": ("cu-club", "club-escalation")}
LEVELS = [("Wiki Manager", "Write"), ("ClubUnio Wiki Reader", "Read"), (ROLE, "Write")]


class Conflict(Exception):
    pass


def require(ok):
    if not ok:
        raise ValueError("Access denied")


def username(editor):
    require(isinstance(editor, str) and re.fullmatch("[0-9a-f]{64}", editor))
    return "cu-edit-" + editor[:40] + "@example.invalid"


def connect(env):
    require(env in ("dev", "stage"))
    os.chdir("/home/frappe/frappe-bench/sites")
    frappe.init(site=f"kb-{env}.clubunio.invalid", sites_path=".")
    frappe.connect()
    require(frappe.conf.db_name == "cu_kb_" + env and frappe.conf.mute_emails
            and frappe.conf.pause_scheduler and set(frappe.get_installed_apps()) == {"wiki", "frappe"})
    frappe.flags.mute_emails = True


def version(title, body):
    return hashlib.sha256((title + "\0" + body).encode()).hexdigest()


def page(user, scope, locale):
    require(locale in ("de", "en") and scope in ARTICLES)
    require(frappe.db.get_value("User", user, "enabled") and ROLE in frappe.get_roles(user)
            and not frappe.db.get_value("Role", ROLE, "disabled")
            and not ({"Wiki Manager", "System Manager", "ClubUnio Wiki Reader"} & set(frappe.get_roles(user))))
    frappe.set_user(user)
    route, prefix = ARTICLES[scope]
    name = frappe.db.get_value("Wiki Space", {"route": route})
    require(name)
    lock_wiki_space(name)
    space = frappe.get_doc("Wiki Space", name, for_update=True)
    require(space.route == route and not space.is_published and not space.git_synced
            and not space.allow_contributions and space.root_group
            and [(r.role, r.permission_level) for r in space.roles] == LEVELS
            and can_write_space(name, user) and not can_read_space(name, "Guest"))
    slug = f"{prefix}-{locale}"
    rows = frappe.get_all("Wiki Document", filters={"parent_wiki_document": space.root_group, "slug": slug},
                          pluck="name", limit=2)
    require(len(rows) == 1)
    doc = frappe.get_doc("Wiki Document", rows[0], for_update=True)
    require(doc.wiki_space == name and doc.slug == slug and doc.route == route + "/" + slug
            and doc.parent_wiki_document == space.root_group and not doc.is_published
            and doc.document_kind() == "page" and frappe.has_permission("Wiki Document", "write", doc=doc, user=user))
    return doc, space


def save(user, req):
    title, body = req["title"], req["body"]
    require(isinstance(title, str) and title.strip() and len(title) <= 160
            and isinstance(body, str) and body.strip() and len(body) <= 10000
            and not re.search(r"[\x00-\x1f\x7f]", title)
            and not re.search(r"[\x00-\x08\x0b-\x1f\x7f]", body)
            and re.fullmatch("[0-9a-f]{64}", req["version"]))
    doc, space = page(user, req["scope"], req["locale"])
    if req["version"] != version(doc.title, doc.content):
        raise Conflict
    new = version(title, body)
    if new != req["version"]:
        doc.title, doc.content = title, body
        doc.save()
        flush_pending_revision_syncs()
        updated, changed_space = page(user, req["scope"], req["locale"])
        require(updated.name == doc.name and updated.modified_by == user
                and updated.title == title and updated.content == body
                and changed_space.main_revision and changed_space.main_revision != space.main_revision)
    require(not frappe.db.count("Email Queue") and not frappe.db.count("Email Account"))
    return new


def review(user, req):
    require(req["scope"] == "club_staff" and re.fullmatch("[0-9a-f]{64}", req["version"]))
    doc, _ = page(user, req["scope"], req["locale"])
    if req["version"] != version(doc.title, doc.content):
        raise Conflict
    require(doc.modified_by and doc.modified_by != user)
    return req["version"]


def response(env, raw, secret):
    box = SecretBox(secret)
    req = json.loads(box.decrypt(raw))
    reviewing = req.get("action") == "review"
    fields = {"action"} if reviewing else {"title", "body"}
    require(set(req) == ({"id", "time", "env", "locale", "editor", "scope", "version"} | fields)
            and req["env"] == env and re.fullmatch("[0-9a-f]{32}", req["id"])
            and isinstance(req["time"], int) and abs(time.time() - req["time"]) <= 30)
    user = username(req["editor"])
    try:
        connect(env)
        require(frappe.cache.set("cu-kb:edit:" + env + ":" + req["id"], "1", nx=True, ex=90))
        new = review(user, req) if reviewing else save(user, req)
        result = dict(id=req["id"], env=env, locale=req["locale"], scope=req["scope"], version=new)
        if reviewing:
            result["action"] = "review"
        data = bytes(box.encrypt(json.dumps(result).encode()))
        if not reviewing:
            frappe.db.commit()
        return data
    finally:
        if getattr(frappe.local, "db", None):
            frappe.db.rollback()
        frappe.destroy()


def application(environ, start_response):
    headers = [("Cache-Control", "no-store"), ("Content-Type", "application/octet-stream")]
    try:
        env = os.environ["CU_WIKI_ENV"]
        require(environ["REQUEST_METHOD"] == "POST" and environ["PATH_INFO"] == "/clubunio-kb/edit-" + env
                and not environ["QUERY_STRING"] and environ["CONTENT_TYPE"] == "application/octet-stream")
        length = int(environ["CONTENT_LENGTH"])
        require(40 < length <= 65536)
        body = response(env, environ["wsgi.input"].read(length), Path("/run/editor.key").read_bytes())
    except Conflict:
        start_response("409 Conflict", headers)
        return [b""]
    except Exception:
        start_response("403 Forbidden", headers)
        return [b""]
    start_response("200 OK", headers)
    return [body]
