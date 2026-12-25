"""Prepare the reviewed public Stage SSO stack without publishing DNS or ports."""
import json, os, hashlib, uuid, secrets, shutil, subprocess
from pathlib import Path
from prepare import IMAGE,BASE


def checked(path,digest):
    raw=path.read_bytes()
    if hashlib.sha256(raw).hexdigest()!=digest:
        raise ValueError("review operator dependency "+path.name)
    return raw.decode()


def public():
    os.umask(0o077)
    root=Path.cwd()
    job=json.loads(Path("secrets/job.json").read_text())
    tenant=job["tenant"]
    if type(tenant)!=int or tenant<=0 or tenant==253 or root!=Path(f"/opt/clubunio-erp-stage-{tenant}"):
        raise ValueError("wrong tenant")
    project=root.name
    site="club-"+uuid.UUID(job["request"]).hex+".erp-stage.internal"
    host=f"erp-{tenant}-stage.clubunio.com"
    receipt=json.loads(Path("secrets/keycloak-registration.json").read_text())
    if receipt["clientId"]!=f"clubunio-erp-stage-{tenant}" or receipt["request"]!=job["request"]:
        raise ValueError("wrong client")
    sso=Path("public-sso")
    sso.mkdir(exist_ok=True)
    credentials=sso/(site+".json")
    if not credentials.exists():
        with credentials.open("x") as f:
            json.dump(dict(client_id=receipt["clientId"],client_secret=receipt["secret"],authorization_bearer=secrets.token_hex(32)),f)
    account=Path("public-app/clubunio_accounting")
    account.mkdir(parents=True,exist_ok=True)
    for name in ("__init__.py","modules.txt"):
        shutil.copyfile(Path("operator/frappe-app/clubunio_accounting")/name,account/name)
    (account/"clubunio_accounting").mkdir(exist_ok=True)
    (account/"clubunio_accounting/__init__.py").touch()
    (account/"hooks.py").write_text('app_name="clubunio_accounting"\napp_title="ClubUnio Accounting"\n'
        'app_description="Stage accounting"\napp_email="stage@example.invalid"\napp_publisher="ClubUnio"\napp_license="GPL-3.0"\n'
        'auth_hooks=["clubunio_accounting.sso.authorize_erp_request"]\n'
        'persistent_cache_keys=["clubunio:erp-oidc:session:","clubunio:erp-oidc:state:"]\n')
    source=checked(BASE/"frappe-app/clubunio_accounting/sso.py","c912b13cfc4c640e14d156fa5a46e656f83526ebec5609bddd22f2ec19444d47")
    policy=checked(BASE/"frappe-app/clubunio_accounting/policy253.py","808caf1cc6eb0eb23d3270011d57583ab69d32251aad32fd2fe9a278d60c49ef")
    policy=policy.replace("253",str(tenant)).replace("sv-sissach-erp-pilot.stage.clubunio.com",site)
    policy=policy.replace("ClubUnio Stage Finance Office","ClubUnio Finance Office")
    policy="\n".join("COMPANY = "+repr(job["name"]) if line.startswith("COMPANY = ") else line for line in policy.splitlines())
    (account/"stage_policy.py").write_text(policy+"\n")
    source=source.replace("policy253 as policy","stage_policy as policy").replace("cu253_roles",f"cu{tenant}_roles")
    source=source.replace("sv-sissach-erp-pilot.stage.clubunio.com",site).replace("sv-sissach-erp-pilot-stage.clubunio.com",host)
    source=source.replace("clubunio-erp-stage-svs-253",receipt["clientId"]).replace("clubunio-erp-stage-253",project)
    source=source.replace("!= 253","!= "+str(tenant)).replace("erpnext-pilot/authorize",f"erp-sites/{tenant}/authorize")
    source=source.replace('json={"issuer": ISSUER','json={"site": site_uuid, "issuer": ISSUER')
    source=source.replace("ClubUnio Stage Finance Office","ClubUnio Finance Office")
    source=source.replace('        if not user.startswith("clubunio-oidc-")', '''        if (user=="clubunio-connector@"+STAGE_SITE and path.startswith("/api/resource/")
                and frappe.request.headers.get("Authorization","").startswith("token ")):
            return
        if not user.startswith("clubunio-oidc-")''')
    if "sv-sissach" in source or "stage-253" in source or "site_uuid, \"issuer\"" not in source:
        raise ValueError("invalid derived hook")
    compile(source,"sso.py","exec")
    (account/"sso.py").write_text(source)
    gateway=checked(Path("gateway.template"),"de1dcb9c1e472ec6c7d7eb9cb51a3a62eb82d23ee5a8901b089fc1da4aca3d54")
    gateway=gateway.replace("sv-sissach-erp-pilot-stage.clubunio.com",host).replace("clubunio-erp-stage-253",project)
    gateway=gateway.replace("https://stage.clubunio.com/integrations/erpnext/stage-pilot","https://"+host+"/")
    gateway=gateway.replace('    location /assets/', '''    location ^~ /api/resource/ {
        if ($http_authorization !~ "^token [A-Za-z0-9_-]+:[A-Za-z0-9_-]+$") { return 403; }
        if ($arg_cmd != "") { return 403; }
        limit_except GET POST PUT { deny all; }
        proxy_set_header Cookie "";
        proxy_set_header Host $host;
        proxy_set_header Authorization $http_authorization;
        proxy_set_header X-Forwarded-Proto https;
        proxy_set_header X-Frappe-Site-Name "";
        proxy_set_header X-Frappe-CMD "";
        proxy_set_header X-HTTP-Method-Override "";
        proxy_pass $pilot;
    }
    location /assets/''')
    Path("gateway.conf").write_text(gateway)
    compose=checked(BASE/"stage-web-compose.yaml","e9b741823d215d6a57079ba6385b7327d4da8c99edd3b5792e269abf63a83d08")
    compose=compose.replace("sv-sissach-erp-pilot.stage.clubunio.com",site).replace("./frappe-app:",str(root/"public-app")+":")
    compose=compose.replace('    ports:\n      - "127.0.0.1:18085:8080"','')
    compose=compose.replace("    external: true\n    name: clubunio-erp-stage-253-auth-egress","    driver: bridge")
    if "253" in compose or "ports:" in compose:
        raise ValueError("unexpected shared network")
    Path("operator/web.yaml").write_text(compose)
    env=dict(os.environ,CLUBUNIO_ERP_DEV_IMAGE=IMAGE,CLUBUNIO_ERP_DEV_SSO=str(root/sso),
             CLUBUNIO_ERP_DEV_SECRETS=str(root/"secrets"))
    subprocess.run(["docker","compose","-p",project,"-f","operator/compose.yaml","-f","operator/web.yaml",
                    "up","-d","--pull","never","--no-deps","web","realtime","frontdoor"],check=True,env=env)
    gw=project+"-gateway"
    if subprocess.run(["docker","inspect",gw],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL).returncode:
        subprocess.run(["docker","run","-d","--name",gw,"--restart","unless-stopped",
            "--network",project+"_stage-private-edge","--memory","120m",
            "-v",str(root/"gateway.conf")+":/etc/nginx/conf.d/default.conf:ro",
            "sha256:83cc137be6094da4a311e2882a048eb15d463ff06250f4c05dd611d27468bdce"],check=True)


if __name__=="__main__":
    public()
