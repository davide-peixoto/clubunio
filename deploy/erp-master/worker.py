"""Private, single-site operator. No host ports, no outgoing mail, no public binding."""
import base64, fcntl, hashlib, hmac, json, os, secrets, socket, subprocess, sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent
PINS = {
    "stage": ("svs-pi-server", "b1d6ea530584648368aa4bfeda933225e40ee44403f50002c464e753db5da454",
              "d36f18d65a0459510b8b0f643b226a6d299e3206486e2b64ff20754a6d291707"),
    "prod": ("vps", "005eca39dadd1598ae5adbf29b182dfd39b52d415073d3da2b6339ad8f2f7b3e",
             "f9c8e1499321d4fef75cd16828bfa6e64a108710ab50c27a27e27812f22afc24"),
}


def operate(env, tenant, raw, home, task="provision"):
    if type(tenant) is not int or not 0 < tenant < 10**16 or tenant == 253:
        raise ValueError("invalid target")
    host, erp, maria = PINS[env]
    if socket.gethostname().split(".")[0] != host or not sys.flags.dont_write_bytecode:
        raise ValueError("wrong host or interpreter flags")
    pool = f"cu-erp-{env}-{tenant}"
    os.environ["CLUBUNIO_ERP_POOL"] = pool
    from contract import parse_request, POOL
    if POOL != pool or len(raw) > 4608:
        raise ValueError("invalid job")
    data = parse_request(raw)
    if env == "prod" and (os.geteuid() != 0 or home != Path("/var/lib/clubunio-erp-sites")):
        raise ValueError("production operator required")
    os.umask(0o077)
    private = home / pool
    if private.resolve() != private:
        raise ValueError("path")
    private.mkdir(mode=0o700, parents=True, exist_ok=True)
    lock = (private / "lock").open("a")
    fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    if private.stat().st_uid != os.getuid() or private.stat().st_mode & 0o077:
        raise ValueError("unsafe job directory")
    state = private / "job.json"
    if not state.exists():
        with state.open("x") as out:
            json.dump(data,out)
    if json.loads(state.read_text()) != data:
        raise ValueError("existing site belongs to a different job")
    directory = private / "secrets"
    directory.mkdir(mode=0o700, exist_ok=True)
    for name in ("request-key", "database-password"):
        p = directory / name
        if not p.exists():
            with p.open("x") as f:
                f.write(secrets.token_hex(32))
            os.chown(p,1000,1000)
    os.chown(directory,1000,1000)
    signature = hmac.new((directory / "request-key").read_bytes(),raw,hashlib.sha256).hexdigest()
    envelope = json.dumps({"payload":base64.b64encode(raw).decode(),"signature":signature}).encode()
    variables = dict(os.environ, CLUBUNIO_SITE_UUID=data["site_uuid"], CLUBUNIO_ERP_IMAGE="sha256:"+erp, CLUBUNIO_DB_IMAGE="mariadb@sha256:"+maria,
                     CLUBUNIO_ERP_SECRETS=str(directory))
    compose = ["docker","compose","-p",pool,"-f",str(ROOT/"compose.yaml")]
    if env=="stage" and tenant==960127 and os.getenv("COMPOSE_PROFILES")=="qa":
        compose.extend(["-f",str(ROOT/"ram.yaml")])
    with (private/"operator.log").open("ab") as log:
        def run(*args, body=b""):
            subprocess.run(compose+list(args), env=variables, input=body, stdout=log, stderr=log,
                           check=True, timeout=7200)
        if task=="provision":
            run("up","-d","--no-recreate","--wait","--wait-timeout","360","--pull","never","db","redis")
            run("run","--no-deps","--rm","-T","operator")
            run("run","--no-deps","--rm","-T","operator","/opt/clubunio/provision.py",body=envelope)
        elif task not in ("documents","probe"):
            raise ValueError("unknown task")
        run("run","--no-deps","--rm","-T","operator","/opt/clubunio/documents.py",task,body=envelope)
        if task in ("provision","documents"):
            run("up","-d","--no-deps","--pull","never","backend")
    print(json.dumps({"pool":pool,"status":"private","task":task}))


if __name__ == "__main__":
    operate("stage", 960126, (ROOT/"stage-fixture.json").read_bytes(),
            Path("/opt/cu-master-qa"), sys.argv[1] if len(sys.argv)>1 else "provision")
