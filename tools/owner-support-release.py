"""Prepare a minimal native-runtime merge; never copies unrelated local changes."""
import base64,difflib,hashlib,json,os,re,shlex,subprocess,tempfile
from pathlib import Path
def remote(host,code):
    p=subprocess.run(['ssh','-T','-o','BatchMode=yes','-o','ConnectTimeout=12',host,'python3 -c '+shlex.quote(code)],capture_output=True,check=True,timeout=120)
    return json.loads(p.stdout)

ROOT=Path(__file__).resolve().parents[1]
WORK=ROOT/'storage/framework/testing/owner-erpnext'
HOME='/root/clubunio-releases/owner-erpnext-support-20261204'
APP='/home/runcloud/webapps/ClubUnioProd'
NAMES=[
 'app/ClubUnio/Services/OwnerErpNextClient.php','app/ClubUnio/Services/OwnerErpNextCustomers.php','app/ClubUnio/Services/ErpNextSupport.php',
 'app/ClubUnio/Http/PlatformErpNextController.php','app/Console/Commands/OwnerErpNextSync.php',
 'config/clubunio-owner-erpnext.php','config/clubunio-support.php','app/ClubUnio/Http/SupportCenterController.php',
 'resources/views/clubunio/platform/erpnext.blade.php','resources/views/clubunio/platform/layout.blade.php','resources/views/clubunio/platform/show.blade.php',
 'resources/views/clubunio/support/center.blade.php','resources/views/clubunio/support/platform-ticket.blade.php','resources/views/clubunio/support/erpnext-handoff.blade.php',
 'lang/de/owner_erpnext.php','lang/en/owner_erpnext.php','lang/de/support.php','lang/en/support.php','routes/clubunio-platform.php',
 'database/clubunio/2026_12_04_080000_owner_erpnext_support.php']
REMOVED=['app/ClubUnio/Services/ZammadSupport.php','resources/views/clubunio/support/zammad-handoff.blade.php']

def sha(b):return hashlib.sha256(b).hexdigest()
def git(name):
    ref=(WORK/'base-ref.txt').read_text().strip()
    p=subprocess.run(['git','show',ref+':'+name],cwd=ROOT,capture_output=True)
    return None if p.returncode else p.stdout.replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.')

def main():
    WORK.mkdir(parents=True,exist_ok=True)
    if not (WORK/'base-ref.txt').exists():(WORK/'base-ref.txt').write_bytes(subprocess.check_output(['git','rev-parse','HEAD'],cwd=ROOT))
    native=remote('root@vps.clubunio.com',"from pathlib import Path;import json,base64;p=Path("+repr(APP)+");print(json.dumps({n:base64.b64encode((p/n).read_bytes()).decode()if(p/n).exists()else None for n in "+repr(NAMES+REMOVED)+"}))")
    output={};before={}
    for name in NAMES:
        old=base64.b64decode(native[name])if native[name]is not None else None
        before[name]=sha(old)if old is not None else None
        new=(ROOT/name).read_bytes().replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.')
        base=git(name)
        if name=='routes/clubunio-platform.php':
            needle=b"Route::prefix('platform')->middleware(RequirePlatformAdministrator::class)->group(function () {"
            assert old and old.count(needle)==1 and b'PlatformErpNextController'not in old
            line=next(line for line in new.splitlines()if b'PlatformErpNextController'in line)
            merged=old.replace(needle,needle+b'\n'+line)
        elif base is None:
            assert old is None or old.replace(b'\r\n',b'\n')==new,'Unexpected existing file '+name
            merged=new
        else:
            assert old is not None,'Missing native file '+name
            with tempfile.TemporaryDirectory()as tmp:
                paths=[Path(tmp)/x for x in ['native','base','feature']]
                for p,b in zip(paths,[old.replace(b'\r\n',b'\n'),base,new]):p.write_bytes(b)
                result=subprocess.run(['git','merge-file','--stdout',*map(str,paths)],capture_output=True,cwd=ROOT)
                if result.returncode:
                    (WORK/(Path(name).name+'.conflict')).write_bytes(result.stdout)
                    raise RuntimeError('Native change needs review: '+name)
                merged=result.stdout
        output[name]=base64.b64encode(merged).decode()
    for name in REMOVED:
        old=base64.b64decode(native[name])if native[name]is not None else None
        before[name]=sha(old)if old else None
    migration=(ROOT/NAMES[-1]).read_text(encoding='utf-8')
    ddl=re.search(r"<<<'SQL'\n(.*?)\nSQL\);",migration,re.S).group(1).replace('clubora.','clubunio.')
    sql="BEGIN;\nSET LOCAL lock_timeout='10s';\nDO $$ BEGIN IF current_database()<>'clubunio_prod' OR current_user<>'postgres' THEN RAISE EXCEPTION 'Wrong migration target'; END IF; END $$;\n"+ddl
    sql+="\nINSERT INTO clubunio.migrations(migration,batch) SELECT '2026_12_04_080000_owner_erpnext_support',coalesce(max(batch),0)+1 FROM clubunio.migrations;\n"
    sql+="DO $$ BEGIN EXECUTE format('GRANT SELECT,INSERT,UPDATE ON clubunio.platform_erpnext_customers,clubunio.support_erpnext_links,clubunio.support_erpnext_replies TO %I','clubunio_'||'prod_app'); EXECUTE format('GRANT USAGE,SELECT ON SEQUENCE clubunio.support_erpnext_replies_id_seq TO %I','clubunio_'||'prod_app'); END $$;\nCOMMIT;\n"
    (WORK/'payload.json').write_text(json.dumps({'files':output,'before':before,'removed':REMOVED},indent=2))
    (WORK/'migration-live.sql').write_text(sql)
    (WORK/'migration-copy.sql').write_text(sql.replace('clubunio_prod','__CLUBUNIO_REHEARSAL_DATABASE__'))
    for name in ['payload.json','migration-live.sql','migration-copy.sql']:
        subprocess.run(['scp','-q',str(WORK/name),'root@vps.clubunio.com:'+HOME+'/'+name],check=True)
    print(json.dumps({'files':len(output),'removed':len(REMOVED),'ddl_sha256':sha(sql.encode())}))

if __name__=='__main__':main()
