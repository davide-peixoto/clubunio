"""Exercise the private Unix socket, including replay and conflict. Commits no text changes."""
import http.client
import json
import os
from pathlib import Path
import secrets
import socket
import sys
import time

from nacl.secret import SecretBox

sys.path.insert(0, "/srv")
from wiki_editor import connect, frappe, page, require, review, save, username, version

env = os.environ["CU_WIKI_ENV"]
box = SecretBox(Path("/run/editor.key").read_bytes())
editors = json.load(sys.stdin)
require(env in ("dev", "stage") and editors)


def post(raw, status):
    sock = socket.socket(socket.AF_UNIX)
    sock.settimeout(10)
    sock.connect("/run/editor/app.sock")
    client = http.client.HTTPConnection("localhost")
    client.sock = sock
    try:
        client.request("POST", "/clubunio-kb/edit-" + env, raw, {"Content-Type":"application/octet-stream"})
        reply = client.getresponse()
        data = reply.read()
        require(reply.status == status)
        if status == 200:
            return json.loads(box.decrypt(data))
        require(not data)
    finally:
        client.close()


def encrypted(request):
    return bytes(box.encrypt(json.dumps(request, ensure_ascii=False).encode()))


for editor in editors:
    for locale in ("de", "en"):
        connect(env)
        try:
            user = username(editor)
            doc, space = page(user, "club_staff", locale)
            candidate = dict(env=env, editor=editor, id=secrets.token_hex(16), time=int(time.time()),
                             locale=locale, scope="club_staff", action="review", version=version(doc.title, doc.content))
            expected_status = 403 if doc.modified_by == user else 200
            before = doc.modified, space.main_revision
        finally:
            frappe.db.rollback()
            frappe.destroy()
        raw = encrypted(candidate)
        result = post(raw, expected_status)
        if expected_status == 200:
            require(result == {k:candidate[k] for k in ("id","env","locale","scope","version","action")})
        post(raw, 403)
        for overrides, expected in (({"version":"0"*64},409), ({"scope":"platform"},403),
                                    ({"title":"Mixed"},403), ({"action":"approve"},403)):
            post(encrypted({**candidate, "id":secrets.token_hex(16), **overrides}), expected)
        connect(env)
        try:
            doc, space = page(user, "club_staff", locale)
            require(before == (doc.modified, space.main_revision))
            changed = save(user, dict(candidate, title=doc.title, body=doc.content + "\n\nReview probe."))
            try:
                review(user, dict(candidate, version=changed))
            except ValueError:
                pass
            else:
                raise RuntimeError("Self-review accepted")
            for peer in editors:
                if peer != editor:
                    require(review(username(peer), dict(candidate, version=changed)) == changed)
        finally:
            frappe.db.rollback()
            frappe.destroy()

    connect(env)
    try:
        doc, space = page(username(editor), "platform", "de")
        req = dict(env=env, editor=editor, id=secrets.token_hex(16), time=int(time.time()), locale="de",
                   scope="platform", title=doc.title, body=doc.content, version=version(doc.title, doc.content))
        modified = doc.modified
        revision = space.main_revision
        require(frappe.db.get_value("User", username(editor), "user_type") == "Website User")
    finally:
        frappe.db.rollback()
        frappe.destroy()

    raw = encrypted(req)
    require(post(raw, 200) == {k:req[k] for k in ("id","env","locale","scope","version")})
    post(raw, 403)
    for overrides, expected in (({"version":"0"*64},409),({"editor":"0"*64},403),
                                ({"env":"dev" if env=="stage" else "stage"},403),({"scope":"other"},403)):
        post(encrypted({**req, "id":secrets.token_hex(16), **overrides}), expected)

    connect(env)
    try:
        doc, space = page(username(editor), "platform", "de")
        require(doc.modified == modified and space.main_revision == revision)
        require(not frappe.db.count("Email Queue") and not frappe.db.count("Email Account"))
        # The save path also works with the isolated editor's read-only site mount.
        require(save(username(editor), dict(req, body=req["body"] + "\n\nProbe.")) != req["version"])
    finally:
        frappe.db.rollback()
        frappe.destroy()
print(env, "editor probes OK", len(editors))
