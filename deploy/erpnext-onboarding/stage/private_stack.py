"""Start isolated TLS backend and run probes. Never binds a host port."""
import json, os, shutil, subprocess, sys
from pathlib import Path
from prepare import IMAGE

ROOT=Path("/opt/clubunio-erp-stage-264")
PROJECT="clubunio-erp-stage-264"
HOST="erp-264-stage.clubunio.com"
AUTH="auth-264.stage.internal"
BASE="/home/frappe/frappe-bench"
NET=PROJECT+"_default"


def cmd(*args):
    return subprocess.run(args,check=True)


def write(path,data):
    temp=path.with_suffix(".tmp")
    temp.write_text(json.dumps(data))
    os.replace(temp,path)


def main(action):
    os.umask(0o077)
    if Path.cwd()!=ROOT or subprocess.check_output(["docker","network","inspect",NET,"--format","{{.Internal}}"]).strip()!=b"true":
        raise ValueError("Stage acceptance only")
    job=json.loads(Path("secrets/job.json").read_text())
    if job["tenant"]!=264 or job["request"]!="6cb48bac-5be5-4fec-9156-b7161920c40f":
        raise ValueError("wrong job")
    identity=Path("identity")
    realm=json.loads((identity/"realm.json").read_text())
    oidc=realm["clients"][0]
    sub=realm["users"][0]["id"]
    cfg=Path("runtime")
    cfg.mkdir(exist_ok=True)
    app=Path("operator/frappe-app/clubunio_accounting")
    for file in ["annual.py","acceptance.py"]:
        shutil.copyfile(file,"operator/"+file)
    client=dict(tenant=264,site=job["request"],issuer="https://"+AUTH+":8443/realms/stage-264",
        clientId=oidc["clientId"],secret=oidc["secret"],redirect=oidc["redirectUris"][0])
    write(cfg/"client.json",client)
    for f,target in [(AUTH+".crt","auth.crt"),(HOST+".key","erp.key"),(HOST+".crt","erp.crt")]:
        shutil.copyfile(identity/f,cfg/target)
    base=["docker","run","--network",NET,"--memory","1100m","--pull","never","--entrypoint",BASE+"/env/bin/python",
        "-e","PYTHONDONTWRITEBYTECODE=1","-e","PYTHONPATH=/opt/clubunio/frappe-app","-e","CLUBUNIO_ERP_POOL="+PROJECT]
    operator=["-v",PROJECT+"_sites:"+BASE+"/sites","-v",str(ROOT/"operator")+":/opt/clubunio:ro"]
    if action in ("annual","grant","revoke","check","invoice"):
        grants=cfg/"grants.json"
        if action=="revoke":
            write(grants,{})
        cmd(*base,"--rm",*operator,"-v",str(ROOT/"secrets")+":/run/clubunio-finance-secrets",IMAGE,
            "/opt/clubunio/acceptance.py",action)
        if action=="grant":
            import secrets
            write(grants,{sub:dict(version=secrets.token_hex(12),user="acceptance-264@example.invalid",role="cu264-office")})
    elif action=="serve":
        shutil.copyfile("sso.py",app/"sso.py")
        hooks=app/"hooks.py"
        if "auth_hooks" not in hooks.read_text():
            with hooks.open("a") as f:
                f.write('auth_hooks=["clubunio_accounting.sso.guard"]\n')
        site="club-"+job["request"].replace("-","")+".erp-stage.internal"
        (app/"web.py").write_text("from frappe.app import application as backend\n"
            "def application(env,start):\n"
            "    env['HTTP_X_FRAPPE_SITE_NAME']="+repr(site)+"\n"
            "    return backend(env,start)\n")
        cmd(*base,"-d","--name",PROJECT+"-web","--network-alias",HOST,*operator,
            "-v",str(ROOT/cfg)+":/run/erp-stage:ro",IMAGE,"-m","gunicorn","--chdir",BASE+"/sites",
            "--bind","0.0.0.0:443","--workers","1","--timeout","90","--certfile","/run/erp-stage/erp.crt",
            "--keyfile","/run/erp-stage/erp.key","clubunio_accounting.web:application")
    elif action in ("login","deny","discovery","cookie","replay"):
        cmd(*base,"--rm","-v",str(ROOT/"probe.py")+":/probe.py:ro","-v",str(ROOT/cfg)+":/run/erp-stage:ro",
            "-v",str(ROOT/identity/"realm.json")+":/test.json:ro","-v",str(ROOT/identity)+":/probe",IMAGE,"/probe.py",action)
    else:
        raise ValueError("invalid operation")


if __name__=="__main__":
    main(sys.argv[1])
