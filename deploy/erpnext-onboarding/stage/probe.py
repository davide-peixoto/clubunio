"""HTTPS OIDC acceptance probe. Test credentials and cookies stay inside the acceptance network."""
import json,os,sys
from pathlib import Path
from urllib.parse import urlsplit,urljoin
from bs4 import BeautifulSoup
import requests

os.umask(0o077)
root=Path("/run/erp-stage")
c=json.loads((root/"client.json").read_text())
user=json.loads(Path("/test.json").read_text())["users"][0]
mode=sys.argv[1]
s=requests.Session()
s.trust_env=False
erp="https://erp-264-stage.clubunio.com"
auth="https://auth-264.stage.internal:8443"
certs={erp:str(root/"erp.crt"),auth:str(root/"auth.crt")}
jar=Path("/probe/cookies.json")


def call(url,post=None):
    u=urlsplit(url)
    origin=u.scheme+"://"+u.netloc
    if origin not in certs or (post and origin!=auth):
        raise ValueError("rejected destination")
    return s.request("POST" if post else "GET",url,data=post,timeout=45,verify=certs[origin],allow_redirects=False)


def require(ok,msg):
    if not ok:
        raise RuntimeError(msg)


discovery=call(c["issuer"]+"/.well-known/openid-configuration")
require(discovery.status_code==200 and discovery.json()["issuer"]==c["issuer"],"issuer")
if mode=="discovery":
    print("issuer and TLS verified")
    sys.exit()
if mode in ("cookie","replay"):
    for v in json.loads(jar.read_text()):
        s.cookies.set(v["name"],v["value"],domain=v["domain"],path=v["path"],secure=True)
if mode!="replay":
    url=erp+"/api/method/clubunio_accounting.sso.start"
    for i in range(10):
        r=call(url)
        if r.status_code==200 and url.startswith(auth+"/"):
            require(mode!="cookie","existing Keycloak cookie failed")
            form=BeautifulSoup(r.content,"html.parser").find("form",id="kc-form-login")
            require(form is not None,"expected login form")
            r=call(form["action"],dict(username=user["username"],password=user["credentials"][0]["value"]))
        if url.startswith(c["redirect"]+"?"):
            if mode=="deny":
                require(r.status_code==403,"callback not blocked: "+str(r.status_code))
                print("revoked login denied")
                sys.exit()
            require(r.status_code in (302,303) and r.headers["Location"].endswith("/app"),"callback "+str(r.status_code))
            break
        require(r.status_code in (302,303),"unexpected response "+str(r.status_code)+" "+urlsplit(url).path)
        url=urljoin(url,r.headers["Location"])
    else:
        raise ValueError("redirect loop")
r=call(erp+"/api/method/frappe.auth.get_logged_user")
if mode=="replay":
    require(r.status_code==401 and r.json().get("exc_type")=="SessionExpired"
            and "message" not in r.json(),"expected expired session, status "+str(r.status_code))
    jar.unlink()
    print("old ERPNext cookie denied")
else:
    require(r.status_code==200 and r.json()["message"]=="acceptance-264@example.invalid","session "+str(r.status_code))
    jar.write_text(json.dumps([dict(name=x.name,value=x.value,domain=x.domain,path=x.path) for x in s.cookies]))
    print("ERPNext identity verified",mode)
