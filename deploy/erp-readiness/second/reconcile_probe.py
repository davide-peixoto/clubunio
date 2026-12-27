"""Exercise the 264 timer locally in a rolled-back Frappe transaction, without Keycloak access."""
import secrets
import sys
from unittest.mock import patch
import frappe

sys.path.insert(0, "/opt/clubunio/frappe-app")
import access264 as sync

if not __debug__:
    raise RuntimeError("Assertions required")

frappe.init(site=sync.SITE)
frappe.connect()
sync.binding()
subject = "reconcile-test-" + secrets.token_hex(16)
user = sync.sso.local_user(sync.HOST, subject)
assert not frappe.db.exists("User", user)
row = dict(subject=subject, profile="office", roles=["sales","purchase"], state="pending")
try:
    with patch.object(frappe.db, "commit", return_value=None):
        assert sync.reconcile(row) == "lazy"
        assert not frappe.db.exists("User",user)
        frappe.get_doc(dict(doctype="User",email=user,first_name="Test",send_welcome_email=0,
            enabled=1,user_type="System User",roles=[dict(role="ClubUnio Finance Office")])).insert(ignore_permissions=True)
        assert sync.reconcile(row) == "active"
        assert {r.role for r in frappe.get_doc("User",user).roles} == sync.policy.expected(row)
        assert sync.reconcile(row) == "active"
        row.update(profile="none",roles=[],state="active")
        assert sync.reconcile(row) == "disabled"
        assert not frappe.db.get_value("User",user,"enabled")
        assert not frappe.db.exists("Has Role",{"parenttype":"User","parent":user})
        row.update(state="disabled")
        assert sync.reconcile(row) == "disabled"
finally:
    frappe.db.rollback()
    assert not frappe.db.exists("User",user)
    frappe.clear_cache(user=user)
    frappe.destroy()
print("PASS 264: lazy, combined roles, replay, revocation, replay, rollback")
