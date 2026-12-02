"""Promote rehearsed SV Sissach startup configuration and narrowly scoped timers."""
import hashlib,json,os,pathlib,pwd,shutil,subprocess,sys
H=pathlib.Path('/root/clubunio-releases/svs-startup-20261202');A=pathlib.Path('/home/runcloud/webapps/ClubUnioProd');PHP='/RunCloud/Packages/php83rc/bin/php'
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def run(args,data=None):
    p=subprocess.run(args,input=data,capture_output=True)
    if p.returncode:
        (H/'apply-error-private.txt').write_bytes(p.stdout+p.stderr)
        raise RuntimeError('Startup promotion failed; private diagnostic retained')
    return p.stdout
def backup(dest,label):
    p=H/(label+'.before.enc');run(['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:/root/clubunio-backups/master.key','-out',str(p)],dest.read_bytes())
    assert run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:/root/clubunio-backups/master.key','-in',str(p)])==dest.read_bytes()
def replace(dest,data,new=False):
    tmp=dest.with_name(dest.name+'.svs-startup-next');tmp.write_bytes(data)
    if new:os.chown(tmp,0,pwd.getpwnam('clubunio-prod').pw_gid);os.chmod(tmp,0o640)
    else:shutil.copystat(dest,tmp);s=dest.stat();os.chown(tmp,s.st_uid,s.st_gid)
    tmp.replace(dest)
def main():
    assert os.geteuid()==0;os.umask(0o077)
    run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py','authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],'--command-json',json.dumps(['/usr/bin/python3',*sys.argv])])
    proof=json.loads((H/'copy-result.json').read_text());assert proof['outdoor_conflicts']==0 and proof['notifications_created']==0 and proof['repeat']['created']==0 and proof['repeat']['failed']==0
    assert json.loads((H/'web-qa-result.json').read_text())['status']=='passed'
    before=json.loads((H/'code-before.json').read_text());cfg=json.loads((H/'config-before.json').read_text())
    for f,expected in before.items():
        dest=A/f;assert (not dest.exists()) if expected is None else sha(dest)==expected
        run([PHP,'-l',str(H/'files'/f)])
    assert sha(A/'.env')==cfg['env'] and sha(A/'bootstrap/cache/config.php')==cfg['cache'] and sha(A/'bootstrap/cache/routes-v7.php')==cfg['routes']
    units=['clubunio-prod-svs-sfv.service','clubunio-prod-svs-sfv.timer','clubunio-prod-svs-planning.service','clubunio-prod-svs-planning.timer']
    assert {f.name for f in (H/'units').iterdir()}==set(units)
    for unit in units:assert (H/'units'/unit).is_file() and not (pathlib.Path('/etc/systemd/system')/unit).exists()
    for f,expected in before.items():
        if expected is not None:backup(A/f,f.replace('/','_'))
        replace(A/f,(H/'files'/f).read_bytes(),new=expected is None)
    for f,nextfile in [('.env','env.next'),('bootstrap/cache/config.php','config.next.php'),('bootstrap/cache/routes-v7.php','routes.next.php')]:
        backup(A/f,f.replace('/','_'));replace(A/f,(H/nextfile).read_bytes())
    run(['runuser','-u','postgres','--','psql','-X','-q','-v','ON_ERROR_STOP=1','-d','clubunio_prod'],(H/'live.sql').read_bytes())
    run(['systemctl','reload','php83rc-fpm'])
    # Verify discovery under the real runtime user before enabling only these two timers.
    output=run(['runuser','-u','clubunio-prod','--',PHP,str(A/'artisan'),'list','--raw'])
    assert b'clubunio:sfv-schedule-update' in output
    for unit in units:
        dest=pathlib.Path('/etc/systemd/system')/unit;dest.write_bytes((H/'units'/unit).read_bytes());dest.chmod(0o644)
    run(['systemctl','daemon-reload'])
    timers=['clubunio-prod-svs-sfv.timer','clubunio-prod-svs-planning.timer'];run(['systemctl','enable','--now',*timers])
    assert all(run(['systemctl','is-active',t]).strip()==b'active' for t in timers)
    result={'status':'applied','teams_enabled':proof['teams_enabled'],'new_events':proof['new_events'],'linked_existing_events':proof['linked_existing_events'],'admins':[88,130],'smtp_stored_disabled':True,'domain_pending':True,'outdoor_conflicts':0,'timers':timers,'notifications_created_by_backfill':0}
    (H/'applied.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
if __name__=='__main__':main()
