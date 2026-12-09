"""Three-file repair; PROD requires its sealed gate, Stage its isolated copy proof."""
import hashlib,json,os,shutil,subprocess,sys
from pathlib import Path

HOME=Path('/root/clubunio-releases/mobile-login-20261202')
APP=Path('/home/runcloud/webapps/ClubUnioProd')
GATE='/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'

def sha(p): return hashlib.sha256(p.read_bytes()).hexdigest()

def main():
    assert os.geteuid()==0;os.umask(0o077)
    target=sys.argv[1] if len(sys.argv)==2 else 'prod';assert target in ['prod','stage']
    root=APP if target=='prod' else Path('/home/runcloud/webapps/ClubUnioStage')
    if target=='prod':
        subprocess.run(['/usr/bin/python3',GATE,'authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
                        '--command-json',json.dumps(['/usr/bin/python3',*sys.argv])],check=True)
    manifest=json.loads((HOME/'manifest.json').read_text())
    assert json.loads((HOME/(target+'-qa-result.json')).read_text())['passed']
    protected={str(p):sha(p)for p in [root/'.env',root/'bootstrap/cache/config.php',root/'bootstrap/cache/routes-v7.php']}
    changed=[];backup=HOME/('before-'+target);backup.mkdir(mode=0o700)
    for name,expected in manifest['baseline'].items():
        assert sha(root/name)==expected,'Concurrent source change'
        assert sha(HOME/'files'/name)==manifest['files'][name]
        subprocess.run(['/RunCloud/Packages/php83rc/bin/php','-l',str(HOME/'files'/name)],check=True,stdout=subprocess.DEVNULL)
    try:
        for name in manifest['files']:
            dest=root/name;prior=backup/name;prior.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(dest,prior)
            temporary=dest.with_name(dest.name+'.mobile-login-next');assert not temporary.exists()
            shutil.copy2(dest,temporary);temporary.write_bytes((HOME/'files'/name).read_bytes());st=dest.stat();os.chown(temporary,st.st_uid,st.st_gid)
            temporary.replace(dest);changed.append(name)
        assert all(sha(Path(p))==digest for p,digest in protected.items())
        subprocess.run(['systemctl','reload','php83rc-fpm'],check=True)
        (HOME/(target+'-applied.json')).write_text(json.dumps({'passed':True,'files':3,'config_unchanged':True,'database_writes':0}))
    except BaseException:
        for name in reversed(changed):
            dest=root/name;assert sha(dest)==manifest['files'][name];st=dest.stat();shutil.copy2(backup/name,dest);os.chown(dest,st.st_uid,st.st_gid)
        subprocess.run(['systemctl','reload','php83rc-fpm'],check=True)
        raise

if __name__=='__main__':main()
