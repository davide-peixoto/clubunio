"""Private Stage acceptance endpoint. No passwords, bearer tokens or role input from ClubUnio URLs."""
import base64, hashlib, json, secrets
from pathlib import Path
from urllib.parse import urlencode
import frappe, jwt, requests

ROOT=Path("/run/erp-stage")


def config():
    c=json.loads((ROOT/"client.json").read_text())
    n=c["tenant"]
    if (n==253 or frappe.conf.clubunio_stage_tenant!=n or frappe.conf.clubunio_finance_site_uuid!=c["site"]
            or frappe.conf.clubunio_finance_pool!=f"clubunio-erp-stage-{n}"
            or frappe.local.request.host!=f"erp-{n}-stage.clubunio.com"):
        raise frappe.PermissionError()
    return c


def redirect(url):
    frappe.local.response.update(type="redirect",location=url)


@frappe.whitelist(allow_guest=True,methods=["GET"])
def start():
    c=config()
    state,nonce,pkce=[secrets.token_urlsafe(48) for _ in range(3)]
    frappe.cache.set_value("erp-stage:"+state,[nonce,pkce],expires_in_sec=120)
    frappe.local.cookie_manager.set_cookie("erp_state",state,secure=True,httponly=True,samesite="Lax")
    challenge=base64.urlsafe_b64encode(hashlib.sha256(pkce.encode()).digest()).decode().rstrip("=")
    redirect(c["issuer"]+"/protocol/openid-connect/auth?"+urlencode(dict(client_id=c["clientId"],
        response_type="code",scope="openid",state=state,nonce=nonce,redirect_uri=c["redirect"],
        code_challenge=challenge,code_challenge_method="S256")))


@frappe.whitelist(allow_guest=True,methods=["GET"])
def callback(code=None,state=None,**kwargs):
    c=config()
    if not code or not state or not secrets.compare_digest(state,frappe.local.request.cookies.get("erp_state","")):
        raise frappe.PermissionError()
    with frappe.cache.lock("erp-stage-lock:"+state,timeout=10):
        tx=frappe.cache.get_value("erp-stage:"+state)
        frappe.cache.delete_value("erp-stage:"+state)
    if not tx:
        raise frappe.PermissionError()
    url=c["issuer"]+"/protocol/openid-connect/"
    opts=dict(verify=str(ROOT/"auth.crt"),timeout=8,allow_redirects=False)
    r=requests.post(url+"token",auth=(c["clientId"],c["secret"]),data=dict(grant_type="authorization_code",
        code=code,redirect_uri=c["redirect"],code_verifier=tx[1]),**opts)
    r.raise_for_status()
    tokens=r.json()
    keys=jwt.PyJWKSet.from_dict(requests.get(url+"certs",**opts).json())
    def verify(t,audience):
        key=keys[jwt.get_unverified_header(t)["kid"]]
        return jwt.decode(t,key.key,algorithms=["RS256"],issuer=c["issuer"],audience=audience,
            options={"require":["exp","iat","iss","sub"],"verify_aud":audience is not None})
    identity=verify(tokens["id_token"],c["clientId"])
    claims=verify(tokens["access_token"],None)
    if (identity["nonce"]!=tx[0] or claims["sub"]!=identity["sub"] or claims["azp"]!=c["clientId"]
            or claims["typ"]!="Bearer"):
        raise frappe.PermissionError()
    roles=claims.get("resource_access",{}).get(c["clientId"],{}).get("roles",[])
    expected=granted(c,identity["sub"])
    if not expected or roles!=[expected["role"]]:
        raise frappe.PermissionError()
    email=expected["user"]
    if not frappe.db.get_value("User",email,"enabled"):
        raise frappe.PermissionError()
    frappe.local.login_manager.login_as(email)
    frappe.cache.set_value("erp-stage-session:"+frappe.session.sid,[identity["sub"],expected["version"]],expires_in_sec=1800)
    redirect("/app")


def granted(c,sub):
    return json.loads((ROOT/"grants.json").read_text()).get(sub)


def guard():
    c=config()
    if frappe.session.user=="Guest":
        if frappe.local.request.path not in ("/api/method/clubunio_accounting.sso.start","/api/method/clubunio_accounting.sso.callback"):
            raise frappe.PermissionError()
        return
    binding=frappe.cache.get_value("erp-stage-session:"+frappe.session.sid)
    grant=granted(c,binding[0]) if binding else None
    if not grant or grant["version"]!=binding[1] or grant["user"]!=frappe.session.user:
        raise frappe.PermissionError()
