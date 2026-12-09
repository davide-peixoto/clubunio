"""Single-file code-only repair, exact hashes and native ACL preservation."""
import hashlib,json,os,shutil,subprocess,sys
from pathlib import Path
H=Path('/root/clubunio-releases/representative-tab-20261204')
A=Path('/home/runcloud/webapps/ClubUnioProd')
F='app/ClubUnio/Resources/Relations/RepresentativesRelationManager.php'
PHP='/RunCloud/Packages/php83rc/bin/php'
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def run(args):
    p=subprocess.run(args,capture_output=True)
    if p.returncode:
        (H/'deploy-error-private.txt').write_bytes(p.stdout+p.stderr)
        raise RuntimeError('Representative tab deployment stopped; private diagnostic retained')
    return p.stdout
def main():
    assert os.geteuid()==0;os.umask(0o077)
    run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py','authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],'--command-json',json.dumps(['/usr/bin/python3',*sys.argv])])
    m=json.loads((H/'manifest.json').read_text());assert json.loads((H/'copy-qa.json').read_text())['passed']
    dest=A/F;assert sha(dest)==m['before'] and sha(H/'after.php')==m['after']
    protected={n:sha(A/n)for n in ['.env','bootstrap/cache/config.php','bootstrap/cache/routes-v7.php']}
    backup=H/'installed-before.php';shutil.copy2(dest,backup);st=dest.stat();tmp=dest.with_name(dest.name+'.representative-next');assert not tmp.exists()
    try:
        shutil.copy2(dest,tmp);tmp.write_bytes((H/'after.php').read_bytes());os.chown(tmp,st.st_uid,st.st_gid)
        if 'system.posix_acl_access'in os.listxattr(dest):assert os.getxattr(tmp,'system.posix_acl_access')==os.getxattr(dest,'system.posix_acl_access')
        tmp.replace(dest)
        run(['runuser','-u','clubunio-prod','--','test','-r',str(dest)])
        run(['runuser','-u','clubunio-prod','--',PHP,str(A/'artisan'),'list','--raw'])
        run([PHP,str(H/'verify-representative-tab.php'),'clubunio_prod','read-only-live'])
        assert all(sha(A/n)==v for n,v in protected.items())
        run(['systemctl','reload','php83rc-fpm'])
        run(['curl','--fail','--silent','--output','/dev/null','https://app.clubunio.com/up'])
        (H/'applied.json').write_text(json.dumps({'passed':True,'files':1,'original_acl_preserved':True,'runtime_user_bootstrap_passed':True,'database_writes':0,'health':200}))
    except BaseException:
        assert sha(dest)==m['after'];shutil.copy2(backup,dest);os.chown(dest,st.st_uid,st.st_gid)
        run(['systemctl','reload','php83rc-fpm']);raise
if __name__=='__main__':main()
