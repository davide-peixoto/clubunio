"""Small source-only correction, exact before hashes, native QA, ACL-preserving rollback."""
import hashlib,json,os,pwd,shutil,socket,subprocess,sys,time,base64
from pathlib import Path

def main():
    assert os.geteuid()==0 and len(sys.argv)==4
    env,payload_name,pin=sys.argv[1:];assert env=='prod'
    dev=env=='dev';root=Path('/var/www/svs-laravel/current').resolve()if dev else Path('/home/runcloud/webapps/ClubUnio'+env.capitalize())
    assert root.is_dir() and (socket.getfqdn()=='vps.clubunio.com'if not dev else str(root).startswith('/var/www/svs-laravel/releases/'))
    if env=='prod':
        ticket=os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET');assert ticket,'Tested release wrapper ticket required'
        subprocess.run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py','authorize','--ticket',ticket,'--command-json',json.dumps(['/usr/bin/python3',str(Path(__file__).resolve()),*sys.argv[1:]])],check=True,capture_output=True)
    user='www-data'if dev else'clubunio-'+env;php='/usr/bin/php'if dev else'/RunCloud/Packages/php83rc/bin/php'
    payload=Path(payload_name);assert hashlib.sha256(payload.read_bytes()).hexdigest()==pin
    m=json.loads(payload.read_text());assert m['target']==env
    files={n:base64.b64decode(v)for n,v in m['files'].items()}
    assert set(files)=={'app/ClubUnio/Assistant/AssistantBexioEnvironment.php', 'database/clubunio/2026_12_04_090000_assistant_bexio_transfers.php', 'lang/en.json', 'app/ClubUnio/Assistant/AssistantContributionTools.php', 'app/ClubUnio/Assistant/AssistantProvider.php', 'app/ClubUnio/Services/BexioInvoiceTransferService.php', 'tools/agent-billing-native-qa.php', 'app/ClubUnio/Assistant/AssistantReadTools.php', 'lang/en/assistant_billing.php', 'app/ClubUnio/Services/AccountingProvider.php', 'app/ClubUnio/Services/BexioDispatchTrialService.php', 'lang/de/assistant_bexio.php', 'lang/de.json', 'lang/en/assistant_bexio.php', 'app/ClubUnio/Assistant/AssistantActionTools.php', 'app/ClubUnio/Assistant/AssistantBexioTransfer.php', 'lang/de/assistant_billing.php', 'app/ClubUnio/Services/BexioInvoiceVerification.php', 'app/ClubUnio/Assistant/AssistantInvoiceBexioTools.php'} and set(files)==set(m['before'])
    os.umask(0o077);home=Path('/root/clubunio-releases/agent-billing-prod-'+env+'-'+str(time.time_ns()));home.mkdir(mode=0o700)
    def digest(p):return hashlib.sha256(p.read_bytes()).hexdigest()if p.is_file()else None
    def run(args,actor=False,data=None):
        r=subprocess.run((['runuser','-u',user,'--']if actor else[])+args,cwd=root,capture_output=True,input=data)
        if r.returncode:(home/'private-error.log').write_bytes(r.stdout+r.stderr);raise RuntimeError('Native source validation failed; private diagnostic retained')
        return r.stdout
    protected={n:digest(root/n)for n in ['.env','.env.postgresql.local','bootstrap/cache/config.php','composer.lock']}
    before=home/'before';metadata={};installed=[]
    for n,b in files.items():
        dest=root/n;assert not dest.is_symlink()and digest(dest)==m['before'][n],'Concurrent source change'
        if dest.exists():
            st=dest.stat();metadata[n]=(st.st_uid,st.st_gid,st.st_mode&0o7777);copy=before/n;copy.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(dest,copy)
        else:metadata[n]=None
        if n.endswith('.php'):
            lint=home/('lint-'+str(len(metadata))+'.php');lint.write_bytes(b);run([php,'-l',str(lint)])
        else:assert isinstance(json.loads(b),dict)
    (home/'metadata.json').write_text(json.dumps(metadata))
    ddl=payload.parent/'migration.sql';assert digest(ddl)==m['ddl_sha256']
    def query(q):return run(['runuser','-u','postgres','--','psql','-X','-qAt','-v','ON_ERROR_STOP=1','-d','clubunio_prod','-c',q]).decode().strip()
    assert query("SELECT to_regclass('clubunio.assistant_bexio_transfers')IS NULL")=='t'
    dump=run(['runuser','-u','postgres','--','pg_dump','-Fc','--lock-wait-timeout=10s','clubunio_prod'])
    cipher=home/'database-before.dump.enc';key='/root/clubunio-backups/master.key'
    def crypt(args,data=None):
        r=subprocess.run(args,input=data,capture_output=True);assert r.returncode==0;return r.stdout
    crypt(['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:'+key,'-out',str(cipher)],dump)
    decoded=crypt(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+key,'-in',str(cipher)])
    assert hashlib.sha256(decoded).digest()==hashlib.sha256(dump).digest()
    crypt(['pg_restore','--file=/dev/null'],decoded)
    run(['runuser','-u','postgres','--','psql','-X','-q','-v','ON_ERROR_STOP=1','-d','clubunio_prod'],data=ddl.read_bytes())
    assert query('SELECT count(*)FROM clubunio.assistant_bexio_transfers')=='0'
    try:
        for n,b in sorted(files.items(),key=lambda item:m['before'][item[0]]is not None):
            dest=root/n;temp=dest.with_name('.'+dest.name+'.billing-draft-next');assert not temp.exists()
            if dest.exists():shutil.copy2(dest,temp);os.chown(temp,*metadata[n][:2])
            temp.write_bytes(b)
            if metadata[n]is None:
                temp.chmod(0o640)
                if dev:os.chown(temp,0,pwd.getpwnam(user).pw_gid)
                else:run(['setfacl','-m','u:'+user+':r--,g:users-rc:---',str(temp)])
            os.replace(temp,dest);installed.append(n)
        qa=json.loads(run([php,'tools/agent-billing-native-qa.php',str(root),env],True));assert not qa['failed']and qa['rollback']and qa['persistent_fixture_rows']==0 and qa['outbound']==0
        assert all(digest(root/n)==h for n,h in protected.items()),'Protected configuration changed'
        assert all(digest(root/n)==hashlib.sha256(b).hexdigest()for n,b in files.items())
        run(['systemctl','reload','php8.3-fpm'if dev else'php83rc-fpm'])
        messaging=json.loads(run([php,'tools/message-delivery-native-qa.php',str(root),env],True));assert messaging['outbound']==0 and not messaging['failed']
        run(['curl','--fail','--silent','--output','/dev/null','https://app.clubunio.com/up'])
        result={'target':env,'files':19,'source_commit':m['source_commit'],'backup':str(home),'qa':qa,'messaging_qa':messaging,'protected_configuration_preserved':True,'data_migration':True,'new_ledger_rows':0,'backup_decode_verified':True,'external_prod_transfer_enabled':False}
        (home/'complete.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
    except BaseException:
        for n in reversed(installed):
            dest=root/n;assert digest(dest)==hashlib.sha256(files[n]).hexdigest(),'Concurrent rollback change'
            if metadata[n]is None:dest.unlink()
            else:shutil.copy2(before/n,dest);os.chown(dest,*metadata[n][:2]);os.chmod(dest,metadata[n][2])
        run(['systemctl','reload','php8.3-fpm'if dev else'php83rc-fpm'])
        raise

if __name__=='__main__':main()
