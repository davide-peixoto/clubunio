"""Single gated maintenance window. No interactive credentials or existing client edits."""
import hashlib, json, os, secrets, shlex, socket, subprocess, sys, time
from pathlib import Path
from cryptography.hazmat.primitives.ciphers.aead import AESGCM
from register import Endpoint, REALM
from service import configure, service_access, CLIENT
from onboard import PRIVATE,PROFILE

ROOT=Path(__file__).resolve().parent
GATE='/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
OPERATOR=Path('/opt/clubunio-erp-master')
FILES=['register.py','service.py','onboard.py','oidc_client.py','dispatch.py']
ORIGINAL='2740f318b545be3b3477fb2a6a0329e340da95a74c50001e4e73bbd759f9ed57'


def run(*args,body=None,env=None,timeout=300):
    return subprocess.run(args,env=env,input=body,capture_output=True,check=True,timeout=timeout).stdout


def query(sql,db='keycloak'):
    return run('runuser','-u','postgres','--','psql','-XAtq','-v','ON_ERROR_STOP=1','-d',db,
               body=sql.encode()).decode().strip()


def snapshot(label):
    data=run('runuser','-u','postgres','--','pg_dump','-Fc','keycloak')
    run('pg_restore','--list',body=data)
    key=Path('/root/clubunio-backups/erpnext-prod/backup.key').read_bytes()
    aes=AESGCM(key)
    nonce=os.urandom(12)
    path=ROOT/('keycloak-'+label+'.dump.aesgcm')
    with path.open('xb') as out:
        out.write(nonce+aes.encrypt(nonce,data,b'clubunio-erp-registrar-v1'))
        out.flush()
        os.fsync(out.fileno())
    copy=path.read_bytes()
    if aes.decrypt(copy[:12],copy[12:],b'clubunio-erp-registrar-v1')!=data:
        raise RuntimeError('backup verification')


def ready(ep):
    if ep.call(REALM+'/.well-known/openid-configuration')['issuer']!=ep.origin+REALM:
        raise RuntimeError('issuer')


def environment():
    env=os.environ.copy()
    for line in Path('/etc/keycloak/keycloak.env').read_text().splitlines():
        if not line.strip() or line.lstrip().startswith('#'):
            continue
        k,sep,v=line.partition('=')
        val=shlex.split(v)
        if not sep or not k.replace('_','').isalnum() or len(val)!=1:
            raise RuntimeError('service environment format')
        env[k]=val[0]
    return env


def cleanup(ep,admin):
    for _ in range(5):
        try:
            auth=service_access(ep,admin['client_id'],admin['client_secret'],'master')
            path='/admin/realms/master/clients'
            exact=[r for r in ep.call(path+'?clientId='+admin['client_id'],token=auth) if r['clientId']==admin['client_id']]
            if len(exact)!=1:
                raise RuntimeError('temporary client identity')
            ep.call(path+'/'+exact[0]['id'],'DELETE',None,auth,204)
        except Exception:
            time.sleep(2)
        if query("select count(*) from client where client_id='"+admin['client_id']+"'")=='0':
            (ROOT/'temporary.json').unlink()
            return
    raise RuntimeError('temporary service cleanup required')


def before(ep):
    if socket.getfqdn()!='vps.clubunio.com' or os.getuid()!=0:
        raise RuntimeError('host')
    if PROFILE.exists() or PRIVATE.exists() or any((OPERATOR/f).exists() for f in FILES[:-1]):
        raise RuntimeError('existing files')
    if hashlib.sha256((OPERATOR/'dispatch.py').read_bytes()).hexdigest()!=ORIGINAL:
        raise RuntimeError('dispatcher changed')
    for name in FILES:
        compile((ROOT/name).read_text(),name,'exec')
    if query("select count(*) from client where client_id='clubunio-erp-registration'")!='0':
        raise RuntimeError('existing registrar')
    if query("select count(*) from clubunio.erp_master_jobs where phase in ('building','queued')",'clubunio_prod')!='0':
        raise RuntimeError('busy')
    if query("select count(*) from authentication_flow where id='b22f51e8-819d-4735-b3f1-13f3577d9fa5' and alias='clubunio-web-sso-1h-v2'")!='1':
        raise RuntimeError('flow')
    environment()
    ready(ep)
    run('systemctl','is-active','keycloak')
    run('systemctl','is-active','clubunio-erp-master.timer')


def main():
    os.umask(0o077)
    ep=Endpoint()
    before(ep)
    if sys.argv[1:]==['--check-only']:
        print('ready')
        return
    run('/usr/bin/python3',GATE,'authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
        '--command-json',json.dumps(['/usr/bin/python3']+sys.argv))
    proof=json.loads((ROOT/'stage-proof.json').read_text())
    if not all(proof[k] is True for k in ('registration','otp','sso','issuer','service_registration')):
        raise RuntimeError('missing tests')
    snapshot('before')
    (ROOT/'dispatch.before').write_bytes((OPERATOR/'dispatch.py').read_bytes())
    admin={'client_id':'cu-erp-maintenance-'+secrets.token_hex(12),'client_secret':secrets.token_urlsafe(48)}
    with (ROOT/'temporary.json').open('x') as out:
        json.dump(admin,out)
    env=environment()
    env['KC_ERP_REVIEW_SECRET']=admin['client_secret']
    start=time.monotonic()
    try:
        try:
            run('systemctl','stop','keycloak')
            run('runuser','-u','keycloak','--','/opt/keycloak/bin/kc.sh','bootstrap-admin','service','--optimized',
                '--client-id',admin['client_id'],'--client-secret:env=KC_ERP_REVIEW_SECRET','--no-prompt',env=env)
        finally:
            env.pop('KC_ERP_REVIEW_SECRET',None)
            run('systemctl','start','keycloak')
            for _ in range(100):
                try:
                    ready(ep)
                    break
                except Exception:
                    time.sleep(1)
            else:
                raise RuntimeError('startup')
        duration=round(time.monotonic()-start,1)
        token=service_access(ep,admin['client_id'],admin['client_secret'],'master')
        PRIVATE.mkdir(mode=0o700)
        configure(ep,token,PROFILE)
    finally:
        cleanup(ep,admin)
    ready(ep)
    service_access(ep,CLIENT,json.loads(PROFILE.read_text())['client_secret'])
    snapshot('after')
    for name in FILES:
        path=OPERATOR/name
        tmp=OPERATOR/('.new-'+name)
        with tmp.open('xb') as handle:
            handle.write((ROOT/name).read_bytes())
        tmp.chmod(0o644)
        tmp.replace(path)
    (ROOT/'receipt.json').write_text(json.dumps(dict(restart_seconds=duration,temporary_removed=True,
        role='create-client',registrar=True,backups_verified=True,enabled_club_clients=0)))
    print('registration service ready')


if __name__=='__main__':
    main()
