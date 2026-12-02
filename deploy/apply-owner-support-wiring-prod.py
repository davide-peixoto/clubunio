"""Promote the two reviewed native middleware insertions through the release gate."""
import hashlib,json,os,pathlib,shutil,subprocess,sys
H=pathlib.Path('/root/clubunio-releases/owner-wiring-20261202')
A=pathlib.Path('/home/runcloud/webapps/ClubUnioProd')
def run(args,data=None):
    p=subprocess.run(args,input=data,capture_output=True)
    if p.returncode: raise RuntimeError('Owner wiring command failed; private diagnostic suppressed')
    return p.stdout
def sha(p): return hashlib.sha256(p.read_bytes()).hexdigest()
def main():
    assert os.geteuid()==0;os.umask(0o077)
    run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py','authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],'--command-json',json.dumps(['/usr/bin/python3',*sys.argv])])
    before=json.loads((H/'before-hashes.json').read_text())
    assert set(before)=={'bootstrap/app.php','app/Providers/Filament/ClubUnioPanelProvider.php'}
    for f,expected in before.items():
        assert sha(A/f)==expected
        run(['/RunCloud/Packages/php83rc/bin/php','-l',str(H/'files'/f)])
    for f in before:
        dest=A/f;backup=H/(f.replace('/','_')+'.before.enc')
        run(['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:/root/clubunio-backups/master.key','-out',str(backup)],dest.read_bytes())
        assert run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:/root/clubunio-backups/master.key','-in',str(backup)])==dest.read_bytes()
        tmp=dest.with_name(dest.name+'.owner-wiring-next');tmp.write_bytes((H/'files'/f).read_bytes());shutil.copystat(dest,tmp);s=dest.stat();os.chown(tmp,s.st_uid,s.st_gid);tmp.replace(dest)
        assert sha(dest)==sha(H/'files'/f)
    run(['systemctl','reload','php83rc-fpm'])
    (H/'applied.json').write_text(json.dumps({'files':{f:sha(A/f) for f in before},'database_mutations':False,'role_changes':False}))
    print('Owner support middleware wired; existing authentication policy and roles preserved.')
if __name__=='__main__':main()
