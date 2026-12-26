"""Root-private editor nomination only. No automatic account, login, mail or grant."""
import json
import os
from pathlib import Path
import re
import socket
import stat
import sys

ROOT = Path("/root/clubunio-releases/owner-rights-20261226")
SITE = "erp-dev.clubunio.com"
EDITOR = "ClubUnio Issue Editor"
NAMESPACES = {"dev": "clubunio-dev", "stage": "clubunio-stage"}


def require(condition):
    if not condition:
        raise RuntimeError("Invalid or unconfirmed operator reservation")


def nomination(email):
    require(isinstance(email, str) and re.fullmatch(r"[a-z0-9_.+-]+@clubunio\.com", email)
            and not email.startswith(("owner-interface", "administrator@", "guest@")))
    return {"site": SITE, "status": "pending_identity_and_cases", "editor": email,
            "role": EDITOR, "namespaces": list(NAMESPACES.values()), "approver": None}


def reserve(path, expected, create):
    if create and not path.exists():
        with path.open("x", encoding="utf-8") as handle:
            os.fchmod(handle.fileno(), 0o600)
            json.dump(expected, handle)
    meta = path.lstat()
    require(stat.S_ISREG(meta.st_mode) and stat.S_IMODE(meta.st_mode) == 0o600
            and meta.st_uid == os.geteuid() and meta.st_nlink == 1)
    require(json.loads(path.read_text("utf-8")) == expected)


def bind_confirmed_editor(frappe, case_scope, reservation, *, identity, env, issues):
    """For a future reviewed operator action only. No caller in the Pi runner.

    identity is a fresh independently verified platform owner + SSO assertion,
    never data from the nomination itself or an HTTP request. The operator must
    confirm the specific issues. The caller owns rollback, audit and commit.
    """
    require(frappe.local.site == SITE and env in NAMESPACES)
    user = reservation["editor"]
    require(reservation == nomination(user) and identity["email"] == user
            and identity["namespace"] == NAMESPACES[env] and identity["platform_owner"] is True
            and identity["login_confirmed"] is True and identity["email_verified"] is True
            and identity["role"] == EDITOR and identity["provider"] not in ("", "frappe")
            and identity["provider"] and identity["subject"])
    require(isinstance(issues, list) and issues and all(isinstance(i, str) and i.strip() for i in issues)
            and len(set(issues)) == len(issues) and identity["confirmed_issues"] == issues)
    account = frappe.get_doc("User", user, for_update=True)
    require(account.enabled and account.last_login and account.email == user and not account.api_key)
    require(any(s.provider == identity["provider"] and s.userid == identity["subject"]
                for s in account.social_logins))
    # Shared Pi site. Never silently replace earlier grants, even in the other namespace.
    require(not frappe.db.exists("User Permission", {"user": user, "allow": "Issue"}))
    case_scope(user, EDITOR, env, issues, approved={(user, env): EDITOR})


def main():
    require(os.geteuid() == 0 and socket.gethostname() == "svs-pi-server" and Path.cwd() == ROOT
            and ROOT.stat().st_uid == 0 and stat.S_IMODE(ROOT.stat().st_mode) == 0o700)
    require(sys.argv[1:] in (["reserve"], ["verify"]))
    os.umask(0o077)
    reserve(ROOT / "rights-reservation.json", nomination(sys.stdin.readline().strip()), sys.argv[1] == "reserve")
    print(json.dumps({"pending_namespaces": 2, "grants": 0, "approver": False, "mode": "0600"}))


if __name__ == "__main__":
    main()
