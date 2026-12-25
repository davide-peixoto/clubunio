"""Run via the authorised Stage SSH operator. Secrets are piped directly, never printed."""
import argparse, hashlib, json, re, subprocess, uuid, sys
from prepare import IMAGE
from pathlib import Path

PI="admin@svs-pi-server"
VPS="root@vps.clubunio.com"
APP="/home/runcloud/webapps/ClubUnioStage"
WORKER="sudo -u clubunio-stage php /var/lib/cu-stage-253/setup-worker.php"


def ssh(host,command,data=b""):
    result=subprocess.run(["ssh","-T","-o","BatchMode=yes","-o","ServerAliveInterval=20",host,command],
        input=data,stdout=subprocess.PIPE,stderr=subprocess.PIPE)
    if result.returncode:
        raise RuntimeError("Stage operation failed on "+host+" ("+str(result.returncode)+")")
    return result.stdout


def stage(command,data=b""):
    return ssh(VPS,"cd "+APP+" && "+command,data)


def read(tenant,request,revision):
    key=str(uuid.UUID(request))
    if tenant<=0 or tenant==253 or revision<1:
        raise ValueError("invalid tenant or revision")
    job=json.loads(stage(WORKER+" read",json.dumps(dict(tenant=tenant,request=key,revision=revision)).encode()))
    if (job["tenant"],job["request"],job["revision"],job["managed"])!=(tenant,key,revision,False):
        raise ValueError("request mismatch")
    return job


def run(job,operation,digest=None):
    n=job["tenant"]
    if type(n) is not int or n<=253 or job["managed"] or job["template"]!="ch-club-v1":
        raise ValueError("new Stage club required")
    root=f"/opt/clubunio-erp-stage-{n}"
    def pi(command,data=b""):
        return ssh(PI,"cd "+root+" && "+command,data)
    if operation=="onboard":
        if job["stage"]!="site":
            raise ValueError("expected site step")
        for step in ("prepare","register","public","bind"):
            if read(n,job["request"],job["revision"])!=job:
                raise ValueError("wizard changed")
            run(job,step)
        return
    if operation!="prepare":
        original=json.loads(pi("cat secrets/job.json"))
        if any(original[k]!=job[k] for k in ("tenant","request","provider","name","template","data")):
            raise ValueError("Stage job changed")
    if operation=="prepare":
        ssh(PI,f"test -d {root} || sudo install -d -m 700 -o admin -g admin {root}")
        for filename in ("prepare.py","install.py","bundle.sha256","identity.py","register.py","public_stage.py","annual.py"):
            raw=Path(__file__).with_name(filename).read_bytes().replace(b"\r\n",b"\n")
            pi(f"umask 077;cat > {filename}.new && mv -T {filename}.new {filename}",raw)
        pi("umask 077;python3 prepare.py >site-install.log 2>&1",json.dumps(job).encode())
        return
    if operation in ("preview","apply"):
        if job["stage"]!="import" or operation=="apply" and not re.fullmatch("[0-9a-f]{64}",digest or ""):
            raise ValueError("import step and matching preview required")
        for name in ("annual.py","import_job.py"):
            pi(f"umask 077;cat > operator/{name}.new && mv -T operator/{name}.new operator/{name}",
                Path(__file__).with_name(name).read_bytes().replace(b"\r\n",b"\n"))
        data=sys.stdin.buffer.read(64*1024*1024+1)
        cmd=(f"CLUBUNIO_ERP_DEV_IMAGE={IMAGE} CLUBUNIO_ERP_DEV_SECRETS={root}/secrets "
             f"docker compose -p clubunio-erp-stage-{n} -f operator/compose.yaml run --rm --no-deps -T operator "
             f"/opt/clubunio/import_job.py {operation} {uuid.UUID(job['request'])}")
        receipt=json.loads(pi(cmd+(" "+digest if operation=="apply" else ""),data))
        print(json.dumps({k:v for k,v in receipt.items() if k!="balances"}))
        return
    if operation=="register":
        pi("python3 register.py")
        return
    if operation=="roles":
        import uuid as ids
        role=pi("cat secrets/role-service-secret").strip()
        client=json.loads(pi("cat secrets/keycloak-registration.json"))
        slug=stage("sudo -u clubunio-stage php /var/lib/cu-stage-264/slug.php "+str(n)).decode().strip()
        if (client["clientId"]!=f"clubunio-erp-stage-{n}" or client["request"]!=job["request"]
            or not re.fullmatch(b"[A-Za-z0-9_-]{24,128}",role) or not re.fullmatch("[a-z0-9-]{1,120}",slug)):
            raise ValueError("role service binding")
        worker=stage("cat /var/lib/cu-stage-253/access-keycloak.php")
        if hashlib.sha256(worker).hexdigest()!="ae5bdc0dd31945ecbe41f1f91c6ab4ab3fb89823d730d0bde1f0b7dc62d7db86":
            raise ValueError("review role worker")
        worker=worker.replace(b"stage-svs-253",b"stage-253").replace(b"253",str(n).encode()).replace(b"sv-sissach-erpnext-pilot",slug.encode())
        def install(path,data,mode):
            stage(f"if test -e {path};then cmp -s - {path};else install {mode} /dev/stdin {path};fi",data)
        base=f"/var/lib/cu-stage-{n}"
        env=f"CU{n}_ROLE_SECRET=".encode()+role+f"\nCU{n}_CLIENT_UUID={ids.UUID(client['id'])}\n".encode()
        install(f"/etc/clubunio-stage-{n}-roles.env",env,"-m 600")
        stage(f"install -d -o root -g clubunio-stage -m 750 {base}")
        install(base+"/access-keycloak.php",worker,"-g clubunio-stage -m 640")
        for ext in ("service","timer"):
            path="/etc/systemd/system/cu253-roles."+ext
            install(path.replace("253",str(n)),stage("cat "+path).replace(b"253",str(n).encode()),"-m 644")
        stage(f"systemctl daemon-reload && systemctl start cu{n}-roles.service && systemctl enable --now cu{n}-roles.timer")
        return
    if operation=="public":
        pi("umask 077;sudo cat /opt/clubunio-erp-stage-253/edge/pilot.conf > gateway.template && python3 public_stage.py")
        return
    site="club-"+uuid.UUID(job["request"]).hex+".erp-stage.internal"
    record=json.loads(pi("cat secrets/sites/"+site+".json"))
    result=record["result"]
    if result["company"]!=job["name"] or result["site_uuid"]!=job["request"] or result["site"]!=site or result["environment"]!="stage":
        raise ValueError("unexpected site")
    if operation=="bind":
        if job["stage"]!="site":
            raise ValueError("site step required")
        bridge=json.loads(pi("cat public-sso/"+site+".json"))
        if bridge["client_id"]!=f"clubunio-erp-stage-{n}":
            raise ValueError("unexpected client")
        keys=record["connector"]
        host=f"https://erp-{n}-stage.clubunio.com"
        slug=stage("sudo -u clubunio-stage php /var/lib/cu-stage-264/slug.php "+str(n)).decode().strip()
        if not re.fullmatch(r"[a-z0-9-]{1,120}",slug):
            raise ValueError("invalid slug")
        contract=dict(tenant=n,slug=slug,site=job["request"],company=job["name"],origin=host,
            bridge_hash=hashlib.sha256(bridge["authorization_bearer"].encode()).hexdigest(),
            credential_hash=hashlib.sha256((keys["api_key"]+"\0"+keys["api_secret"]).encode()).hexdigest())
        path=f".stage-erp-sites/{n}.json"
        stage("install -d -m 750 -o root -g clubunio-stage .stage-erp-sites && "
              f"if test -e {path};then cmp -s - {path};else install -m 640 -g clubunio-stage /dev/stdin {path};fi",
              json.dumps(contract,sort_keys=True).encode())
        cfg=dict(result["connection"],**keys,stage_tenant=n,stage_site=job["request"],origin=host)
        if stage("sudo -u clubunio-stage php /var/lib/cu-stage-264/bind.php",json.dumps(cfg).encode()).strip()!=b"bound":
            raise RuntimeError("binding incomplete")


if __name__=="__main__":
    parser=argparse.ArgumentParser()
    parser.add_argument("operation",choices=["onboard","prepare","register","roles","public","bind","preview","apply"])
    parser.add_argument("--fingerprint")
    parser.add_argument("tenant",type=int)
    parser.add_argument("request")
    parser.add_argument("revision",type=int)
    args=parser.parse_args()
    run(read(args.tenant,args.request,args.revision),args.operation,args.fingerprint)
    print("Stage",args.tenant,args.operation,"OK")
