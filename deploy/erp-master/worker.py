"""Private, single-site operator. No host ports, no outgoing mail, no public binding."""
import base64, fcntl, hashlib, hmac, json, os, secrets, socket, subprocess, sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent
PINS = {
    "stage": ("svs-pi-server", "719b8776927168223d83d3e3e42e7253411abe7ea410c1f682354f94c6553b31",
              "2b25eed044d8a905fc485627cd479a424b44561ae5f5a39b63cc3e89edbb20d8"),
    "prod": ("vps", "2a708debe69d63932f5217b8a9c63172f8e59b46312128be587cf1b9ef7576e0",
             "2b25eed044d8a905fc485627cd479a424b44561ae5f5a39b63cc3e89edbb20d8"),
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
