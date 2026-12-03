"""Prepare feature-only merges; never deploy, activate tenants or accept conflicts implicitly."""
import base64,hashlib,json,pathlib,shlex,subprocess,tempfile,sys
COMMITS=['de5b8150','89849bbb','be7da36b']
PREFIXES=('app/','database/clubunio/','lang/','resources/','routes/','public/')
def git(*args):return subprocess.check_output(['git',*args])
def content(ref,name):
    r=subprocess.run(['git','show',ref+':'+name],capture_output=True)
    return None if r.returncode else r.stdout.replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.')
def merge(native,base,candidate):
    with tempfile.TemporaryDirectory() as folder:
        paths=[pathlib.Path(folder)/n for n in ['native','base','feature']]
        for p,b in zip(paths,[native,base,candidate]):p.write_bytes(b)
        r=subprocess.run(['git','merge-file','--stdout',*[str(p)for p in paths]],capture_output=True)
        return r.returncode,r.stdout

def main():
    env=sys.argv[1];assert env in ['dev','stage','prod'];dev=env=='dev'
    folder=pathlib.Path('storage/framework/testing/acceptance-release-20261203');folder.mkdir(parents=True,exist_ok=True)
    effective_commits=['de5b8150'] if dev else COMMITS
    changes={}
    for commit in effective_commits:
        for name in git('diff-tree','--no-commit-id','--name-only','-r',commit).decode().splitlines():
            if not name.startswith(PREFIXES):continue
            if commit=='be7da36b' and name not in changes and name not in ['public/css/clubunio-workflows.css','resources/views/clubunio/portal/shell.blade.php']:continue
            old,new=content(commit+'^',name),content(commit,name)
            if name not in changes:changes[name]=[old,new]
            else:
                rc,out=merge(changes[name][1],old or b'',new or b'')
                assert rc==0,'Feature composition conflict: '+name
                changes[name][1]=out
    names=sorted(changes);host='admin@svs-pi-server'if dev else'root@vps.clubunio.com';root='/var/www/svs-laravel/current'if dev else'/home/runcloud/webapps/ClubUnio'+env.capitalize()
    code='from pathlib import Path;import json,base64;r=Path('+repr(root)+');print(json.dumps({n:base64.b64encode((r/n).read_bytes()).decode()if(r/n).is_file()else None for n in '+repr(names)+'}))'
    r=subprocess.run(['ssh','-o','BatchMode=yes',host,('sudo -n 'if dev else'')+'python3 -c '+shlex.quote(code)],capture_output=True,check=True);native=json.loads(r.stdout)
    (folder/('native-'+env+'.json')).write_bytes(r.stdout)
    files={};before={};conflicts=[]
    for name,(base,feature)in changes.items():
        actual=base64.b64decode(native[name])if native[name]is not None else None
        normalized=actual.replace(b'\r\n',b'\n')if actual is not None else None
        if base is None:
            if normalized is not None and normalized not in [feature,content('HEAD',name)]:
                conflicts.append(name);(folder/(env+'-'+name.replace('/','_')+'.native')).write_bytes(normalized);continue
            out=normalized if normalized is not None else feature
        elif normalized is None:conflicts.append(name);continue
        else:
            rc,out=merge(normalized,base,feature)
            if rc and name=='app/ClubUnio/Mobile/MobileAccountController.php':
                # Reviewed conflict: preserve native photo, push-registration and account-console behavior.
                delta=git('diff','de5b8150^','de5b8150','--',name)
                added=[line[1:] for line in delta.splitlines(True) if line.startswith(b'+') and not line.startswith(b'+++')]
                assert len(added)==1 and b"'privacy_controls_available'" in added[0]
                anchor=b"            'password_change' => !config('clubunio-verein-oidc.only'),"
                assert normalized.count(anchor)==1
                if b"'privacy_controls_available'" in normalized:
                    assert normalized.count(added[0].replace(b'clubora.',b'clubunio.').strip())==1
                    out=normalized
                else:
                    out=normalized.replace(anchor,added[0].replace(b'clubora.',b'clubunio.')+anchor,1)
                rc=0
                review={'file':name,'native_sha256':hashlib.sha256(actual).hexdigest(),'candidate_sha256':hashlib.sha256(out).hexdigest(),'policy':'privacy flag only; native photo/push/account behavior preserved'}
                (folder/('review-'+env+'-profile.json')).write_text(json.dumps(review))
            if rc:
                conflicts.append(name);(folder/(env+'-'+name.replace('/','_')+'.conflict')).write_bytes(out);continue
        if out==normalized:continue
        files[name]=base64.b64encode(out).decode();before[name]=hashlib.sha256(actual).hexdigest()if actual is not None else None
    result={'target':env,'source_commit':git('rev-parse','HEAD').decode().strip(),'feature_commits':effective_commits,'before':before,'files':files,'conflicts':conflicts}
    routes=base64.b64decode(files.get('routes/web.php') or native['routes/web.php'])
    assert b"/account-deletion/{locale?}" in routes,'Privacy route lost during feature composition'
    assert b"registrations/{registration}/process" in routes,'Admission route lost during feature composition'
    (folder/('candidate-'+env+'.json')).write_text(json.dumps(result));print(json.dumps({'target':env,'changed_files':len(files),'conflicts':conflicts}))
if __name__=='__main__':main()
