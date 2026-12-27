"""Create the private acceptance realm or emit the same OIDC client for a Stage registrar."""
from pathlib import Path
import json, os, secrets, subprocess, uuid

KC_IMAGE="sha256:7ffd007a957c14f968512e36a61ea99d4cda822f9a7a1a187a962b1da6765ad6"


def client(tenant,host):
    if type(tenant)!=int or tenant<=0 or tenant==253 or host!=f"erp-{tenant}-stage.clubunio.com":
        raise ValueError("invalid target")
    return dict(clientId=f"clubunio-erp-stage-{tenant}",protocol="openid-connect",enabled=True,
        publicClient=False,standardFlowEnabled=True,implicitFlowEnabled=False,directAccessGrantsEnabled=False,
        serviceAccountsEnabled=False,redirectUris=[f"https://{host}/api/method/clubunio_accounting.sso.callback"],
        webOrigins=[],attributes={"pkce.code.challenge.method":"S256"})


def run(*args):
    subprocess.run(args,check=True,stdout=subprocess.DEVNULL)


def private_realm():
    os.umask(0o077)
    job=json.loads(Path("secrets/job.json").read_text())
    n=job["tenant"]
    host=f"erp-{n}-stage.clubunio.com"
    oidc=client(n,host)
    project=f"clubunio-erp-stage-{n}"
    if Path.cwd()!=Path("/opt")/project or job["managed"]:
        raise ValueError("wrong project")
    net=project+"_default"
    if subprocess.check_output(["docker","network","inspect",net,"--format","{{.Internal}}"]).strip()!=b"true":
        raise ValueError("private network required")
    p=Path("identity")
    p.mkdir(exist_ok=True)
    path=p/"realm.json"
    if not path.exists():
        oidc["secret"]=secrets.token_urlsafe(40)
        roles=[dict(name=f"cu{n}-{role}",composite=False) for role in ("office","bookkeeper","admin")]
        user=dict(id=str(uuid.uuid4()),username="acceptance",firstName="Stage",lastName="Test",
                  email="stage@example.invalid",emailVerified=True,enabled=True,
                  credentials=[dict(type="password",value=secrets.token_urlsafe(36),temporary=False)],
                  clientRoles={oidc["clientId"]:[roles[0]["name"]]})
        body=dict(realm=f"stage-{n}",enabled=True,sslRequired="all",registrationAllowed=False,
                  clients=[oidc],roles=dict(client={oidc["clientId"]:roles}),users=[user])
        with path.open("x") as stream:
            json.dump(body,stream)
    kc=f"auth-{n}.stage.internal"
    for dns in (kc,host):
        cert=p/(dns+".crt")
        if not cert.exists():
            run("openssl","req","-x509","-newkey","rsa:3072","-nodes","-subj","/CN="+dns,
                "-addext","subjectAltName=DNS:"+dns,"-days","30","-keyout",str(p/(dns+".key")),"-out",str(cert))
    name=project+"-identity"
    if subprocess.run(["docker","inspect",name],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL).returncode:
        run("docker","run","-d","--name",name,"--network",net,"--network-alias",kc,
            "--memory","1100m","--user","1000:0","-v",str(path.resolve())+f":/opt/keycloak/data/import/stage-{n}-realm.json:ro",
            "-v",str((p/(kc+".key")).resolve())+":/tmp/stage.key:ro",
            "-v",str((p/(kc+".crt")).resolve())+":/tmp/stage.crt:ro",KC_IMAGE,
            "start","--import-realm","--hostname=https://"+kc+":8443","--http-enabled=false",
            "--https-certificate-file=/tmp/stage.crt","--https-certificate-key-file=/tmp/stage.key",
            "--cache=local","--db=dev-file")
    print("private Stage identity",n)


if __name__=="__main__":
    private_realm()
