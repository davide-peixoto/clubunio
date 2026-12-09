"""Build a committed, feature-only native delta; prepare and upload, never deploy."""
import base64,hashlib,json,pathlib,shlex,subprocess,sys,tempfile
NAMES=['app/ClubUnio/Resources/RegistrationProcessActions.php','app/ClubUnio/Resources/AdmissionContributionActions.php','app/ClubUnio/Resources/RegistrationResource/Pages/ListRegistrations.php','public/css/clubunio-workflows.css']
QA=['tools/admission-release-native-qa.php','tools/account-privacy-native-qa.php','tools/postgres-regressions-native-qa.php']
def main():
    env,commit=sys.argv[1:];assert env in ['dev','stage','prod']
    commit=subprocess.check_output(['git','rev-parse',commit]).decode().strip();assert len(commit)==40
    dev=env=='dev';host='admin@svs-pi-server'if dev else'root@vps.clubunio.com';root='/var/www/svs-laravel/current'if dev else'/home/runcloud/webapps/ClubUnio'+env.capitalize()
    def content(ref,n):
        r=subprocess.run(['git','show',ref+':'+n],capture_output=True)
        return None if r.returncode else r.stdout.replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.')
    code='from pathlib import Path;import json,base64;r=Path('+repr(root)+');print(json.dumps({n:base64.b64encode((r/n).read_bytes()).decode()if(r/n).is_file()else None for n in '+repr(NAMES)+'}))'
    native=json.loads(subprocess.check_output(['ssh',host,('sudo -n 'if dev else'')+'python3 -c '+shlex.quote(code)]));files={};before={}
    work=pathlib.Path('storage/framework/testing/admission-dialogs-20261203');work.mkdir(parents=True,exist_ok=True)
    for n in NAMES:
        actual=base64.b64decode(native[n])if native[n]is not None else None;base=content(commit+'^',n);feature=content(commit,n);assert feature is not None
        if base is None:
            assert actual is None or actual.replace(b'\r\n',b'\n')==feature,'Unexpected existing new file';out=feature
        else:
            assert actual is not None
            with tempfile.TemporaryDirectory()as d:
                paths=[pathlib.Path(d)/s for s in ['native','base','feature']]
                for p,b in zip(paths,[actual.replace(b'\r\n',b'\n'),base,feature]):p.write_bytes(b)
                r=subprocess.run(['git','merge-file','--stdout',*[str(p)for p in paths]],capture_output=True)
                if r.returncode:(work/(env+'-'+n.replace('/','_')+'.conflict')).write_bytes(r.stdout);raise RuntimeError('Explicit native source conflict: '+n)
                out=r.stdout
        before[n]=hashlib.sha256(actual).hexdigest()if actual is not None else None;files[n]=base64.b64encode(out).decode()
    qa_code='from pathlib import Path;import hashlib,json;r=Path('+repr(root)+');print(json.dumps({n:hashlib.sha256((r/n).read_bytes()).hexdigest()for n in '+repr(QA)+'}))'
    qa_hashes=json.loads(subprocess.check_output(['ssh',host,('sudo -n 'if dev else'')+'python3 -c '+shlex.quote(qa_code)]))
    payload=work/('payload-'+env+'.json');payload.write_text(json.dumps({'target':env,'source_commit':subprocess.check_output(['git','rev-parse','HEAD']).decode().strip(),'feature_commit':commit,'before':before,'files':files,'qa_hashes':qa_hashes}),encoding='utf-8')
    remote='/tmp/clubunio-admission-dialogs-20261203'if dev else'/root/clubunio-releases/admission-dialogs-20261203'
    subprocess.run(['ssh',host,'umask 077 && mkdir -p '+remote],check=True,capture_output=True)
    for src,dest in [('deploy/admission-dialogs-source-20261203.py','source.py'),(str(payload),'payload-'+env+'.json')]:subprocess.run(['scp','-q',src,host+':'+remote+'/'+dest],check=True,capture_output=True)
    command=['/usr/bin/python3',remote+'/source.py',env,remote+'/payload-'+env+'.json',hashlib.sha256(payload.read_bytes()).hexdigest()]
    (work/('command-'+env+'.json')).write_text(json.dumps(command),encoding='utf-8');print(json.dumps({'target':env,'files':len(files),'prepared':True}))
if __name__=='__main__':main()
