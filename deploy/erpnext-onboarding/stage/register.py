"""Keycloak dynamic registration, only with a dedicated Stage initial access token."""
import json, os, secrets, stat, sys
from pathlib import Path
from urllib.request import Request, HTTPRedirectHandler, build_opener
from urllib.error import HTTPError
from identity import client

ISSUER="https://auth.clubunio.com/realms/clubunio"
ACR="clubunio-mobile-mfa"
FLOW="b22f51e8-819d-4735-b3f1-13f3577d9fa5"


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs):
        return None


def payload(job,secret):
    if job["managed"] or job["template"]!="ch-club-v1" or job["stage"] not in ("site","access"):
        raise ValueError("not a pending Stage job")
    n=job["tenant"]
    host=f"erp-{n}-stage.clubunio.com"
    result=client(n,host)
    result.update(rootUrl="https://"+host,baseUrl="https://"+host+"/app",fullScopeAllowed=False,
        clientAuthenticatorType="client-secret",secret=secret,defaultClientScopes=["basic","acr"],
        optionalClientScopes=[],authenticationFlowBindingOverrides={"browser":FLOW})
    result["attributes"].update({"acr.loa.map":json.dumps({ACR:"2"}),"default.acr.values":ACR,"minimum.acr.value":ACR})
    return result


def private(path):
    if not stat.S_ISREG(path.lstat().st_mode) or path.stat().st_mode & 0o077 or path.stat().st_uid!=os.getuid():
        raise ValueError("private Stage file required")
    return path.read_text().strip()


def service_payload(job,secret):
    data=payload(job,secret)
    data.update(clientId=f"clubunio-stage-{job['tenant']}-role-sync",redirectUris=[],
                standardFlowEnabled=False,serviceAccountsEnabled=True,attributes={},
                defaultClientScopes=["basic","kc-admin-api"],authenticationFlowBindingOverrides={})
    del data["rootUrl"],data["baseUrl"]
    return data


def register(service=False):
    os.umask(0o077)
    job=json.loads(private(Path("secrets/job.json")))
    if Path.cwd()!=Path("/opt")/("clubunio-erp-stage-"+str(job["tenant"])):
        raise ValueError("wrong Stage host directory")
    build=service_payload if service else payload
    receipt=Path("secrets/keycloak-service.json" if service else "secrets/keycloak-registration.json")
    if receipt.exists():
        saved=json.loads(private(receipt))
        if saved["request"]!=job["request"] or saved["clientId"]!=build(job,saved["secret"])["clientId"]:
            raise ValueError("mismatched client")
        print("registered previously")
        return
    grant=Path("secrets/stage-initial-access")
    token=private(grant)
    data=build(job,secrets.token_urlsafe(40))
    pending=Path("secrets/registration.pending")
    with pending.open("x") as f:
        json.dump({"request":job["request"],"clientId":data["clientId"],"secret":data["secret"]},f)
    req=Request(ISSUER+"/clients-registrations/default",json.dumps(data).encode(),
        {"Authorization":"Bearer "+token,"Content-Type":"application/json","Accept":"application/json"},method="POST")
    try:
        with build_opener(NoRedirect()).open(req,timeout=15) as response:
            if response.status!=201:
                raise ValueError("unexpected registration status")
            body=json.load(response)
    except HTTPError as e:
        raise SystemExit("registration rejected "+str(e.code)) from None
    keys=("clientId","redirectUris","publicClient","implicitFlowEnabled","directAccessGrantsEnabled",
          "serviceAccountsEnabled","authenticationFlowBindingOverrides","standardFlowEnabled","fullScopeAllowed")
    if (any(body.get(k,data[k] if data[k] in ({},[]) else None)!=data[k] for k in keys) or body.get("webOrigins")
        or not secrets.compare_digest(body.get("secret",""),data["secret"])
        or any(body.get("attributes",{}).get(k)!=v for k,v in data["attributes"].items())):
        raise ValueError("review Keycloak response before activation")
    with receipt.open("x") as f:
        json.dump(dict(request=job["request"],clientId=data["clientId"],secret=data["secret"],id=body["id"],
                       registrationAccessToken=body.get("registrationAccessToken")),f)
    pending.unlink()
    grant.unlink()
    print("registered",data["clientId"])


if __name__=="__main__":
    register(sys.argv[1:]==["--role-service"])
