"""Prepare only reviewed owner-support changes for DEV/Stage, never PROD."""
import base64, hashlib, importlib.util, json, re, shlex, subprocess, tempfile
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1]
def run(args,**kw):return subprocess.run(args,check=True,capture_output=True,**kw).stdout

def main():
    spec=importlib.util.spec_from_file_location('owner_release',ROOT/'tools/owner-support-release.py');module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
    names=module.NAMES;removed=module.REMOVED;work=ROOT/'storage/framework/testing/owner-support-test';work.mkdir(parents=True,exist_ok=True)
    feature='7785cb04';base=feature+'^'
    def content(ref,name):
        p=subprocess.run(['git','show',ref+':'+name],cwd=ROOT,capture_output=True)
        return p.stdout.replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.') if p.returncode==0 else None
    qa=(ROOT/'deploy/erpnext-prod/owner-support/native-app-qa.php').read_text()
    qa=qa.replace("if (!preg_match('/^clubunio_owner_qa_[a-f0-9]{12}$/D',$database)) exit(3);", "if (!preg_match('/^clubunio_owner_qa_[a-f0-9]{12}$/D',$database) && !in_array($database,['clubunio_dev','clubunio_stage'],true)) exit(3);")
    for env in ['dev','stage']:
        dev=env=='dev';host='admin@svs-pi-server'if dev else'root@vps.clubunio.com';root='/var/www/svs-laravel/current'if dev else'/home/runcloud/webapps/ClubUnioStage'
        code='from pathlib import Path;import json,base64;r=Path('+repr(root)+');print(json.dumps({n:base64.b64encode((r/n).read_bytes()).decode()if(r/n).is_file()else None for n in '+repr(names+removed)+'}))'
        native=json.loads(run(['ssh','-T','-o','BatchMode=yes',host,('sudo -n 'if dev else'')+'python3 -c '+shlex.quote(code)]))
        files={};before={}
        for name in names:
            old=base64.b64decode(native[name])if native[name]is not None else None;ancestor=content(base,name);new=content(feature,name);assert new is not None
            before[name]=hashlib.sha256(old).hexdigest()if old is not None else None
            if name=='routes/clubunio-platform.php':
                needle=b"Route::prefix('platform')->middleware(RequirePlatformAdministrator::class)->group(function () {"
                assert old and old.count(needle)==1 and b'PlatformErpNextController'not in old
                line=next(x for x in new.splitlines()if b'PlatformErpNextController'in x);merged=old.replace(needle,needle+b'\n'+line)
            elif ancestor is None:
                assert old is None or old.replace(b'\r\n',b'\n')==new,'Unexpected new native file '+name
                merged=new
            else:
                assert old is not None
                with tempfile.TemporaryDirectory()as directory:
                    paths=[Path(directory)/x for x in ['native','base','feature']]
                    for p,b in zip(paths,[old.replace(b'\r\n',b'\n'),ancestor,new]):p.write_bytes(b)
                    result=subprocess.run(['git','merge-file','--stdout',*map(str,paths)],capture_output=True)
                    if result.returncode:raise RuntimeError('Explicit source merge required: '+env+' '+name)
                    merged=result.stdout
            files[name]=base64.b64encode(merged).decode()
        for name in removed:
            old=base64.b64decode(native[name])if native[name]is not None else None
            assert old is None or old.replace(b'\r\n',b'\n')==content(base,name),'Changed obsolete native file '+name
            before[name]=hashlib.sha256(old).hexdigest()if old is not None else None
        migration=content(feature,names[-1]).decode();ddl=re.search(r"<<<'SQL'\n(.*?)\nSQL\);",migration,re.S).group(1)
        payload=work/('payload-'+env+'.json');payload.write_text(json.dumps({'target':env,'files':files,'removed':removed,'before':before,'ddl':ddl,'source_commit':run(['git','rev-parse',feature]).decode().strip(),'qa':base64.b64encode(qa.encode()).decode()}))
        home='/root/clubunio-releases/owner-support-test-'+env+'-20261204';upload='/tmp/clubunio-owner-support-test-'+env
        run(['ssh',host,'umask 077 && mkdir -p '+upload]);run(['scp','-q',str(payload),host+':'+upload+'/payload.json'])
        command=('sudo -n 'if dev else'')+'python3 -c '+shlex.quote('from pathlib import Path;import os,json,base64;os.umask(0o077);h=Path('+repr(home)+');h.mkdir(parents=True,exist_ok=True);p=Path('+repr(upload+'/payload.json')+');(h/"payload.json").write_bytes(p.read_bytes());m=json.loads(p.read_text());[(h/"files"/n).parent.mkdir(parents=True,exist_ok=True)for n in m["files"]];[(h/"files"/n).write_bytes(base64.b64decode(b))for n,b in m["files"].items()];(h/"qa.php").write_bytes(base64.b64decode(m["qa"]))')
        run(['ssh',host,command])
        # The VPS owns both PostgreSQL test databases; no credentials in this payload.
        run(['scp','-q',str(payload),'root@vps.clubunio.com:/root/clubunio-releases/owner-support-test-'+env+'-payload.json'])
        print(json.dumps({'target':env,'files':len(files),'removed':len(removed),'payload_sha256':hashlib.sha256(payload.read_bytes()).hexdigest(),'home':home}))

if __name__=='__main__':main()
