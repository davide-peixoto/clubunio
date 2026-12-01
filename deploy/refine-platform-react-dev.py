"""Apply only the reviewed React navigation race/language follow-up to the active DEV bundle."""
import hashlib
import json
import os
from pathlib import Path
import shutil
import socket

HOME=Path('/root/clubunio-platform-completion-20261201')
NAMES={'resources/js/platform-app.jsx':'next-app.jsx','public/js/clubunio-owner.js':'next-owner.js'}

def sha(path):return hashlib.sha256(path.read_bytes()).hexdigest()

def main():
    assert os.geteuid()==0 and socket.gethostname()=='svs-pi-server'
    os.umask(0o077)
    app=Path('/var/www/svs-laravel/current').resolve()
    baseline=json.loads((HOME/'baseline.json').read_text());manifest=json.loads((HOME/'manifest.json').read_text())
    expected=json.loads((HOME/'react-next-manifest.json').read_text());assert set(expected)==set(NAMES)
    assert str(app)==baseline['release'] and (HOME/'complete.json').exists()
    follow=HOME/'react-followup';follow.mkdir(mode=0o700)
    (follow/'manifest-before.json').write_text(json.dumps(manifest,indent=2))
    before={}
    for name,incoming in NAMES.items():
        target=app/name;assert not target.is_symlink() and sha(target)==manifest[name]
        assert (HOME/incoming).is_file() and sha(HOME/incoming)==expected[name]
        stat=target.stat();before[name]={'uid':stat.st_uid,'gid':stat.st_gid,'mode':stat.st_mode&0o777,'sha256':sha(target)}
        backup=follow/name;backup.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(target,backup)
    def replace(target,data,info):
        temp=target.with_name(target.name+'.react-next');assert not temp.exists()
        temp.write_bytes(data);os.chown(temp,info['uid'],info['gid']);os.chmod(temp,info['mode']);os.replace(temp,target)
    try:
        for name,incoming in NAMES.items():
            replace(app/name,(HOME/incoming).read_bytes(),before[name]);manifest[name]=sha(app/name)
        (HOME/'manifest.json').write_text(json.dumps(manifest,indent=2))
        proof={'installed':True,'files':2,'reason':'latest locale on asynchronous errors and stale navigation response rejection','before':before,'after':{name:manifest[name] for name in NAMES}}
        (follow/'complete.json').write_text(json.dumps(proof,indent=2));print(json.dumps({'installed':True,'files':2}))
    except BaseException:
        for name,info in before.items():replace(app/name,(follow/name).read_bytes(),info)
        (HOME/'manifest.json').write_bytes((follow/'manifest-before.json').read_bytes())
        raise

if __name__=='__main__':main()
