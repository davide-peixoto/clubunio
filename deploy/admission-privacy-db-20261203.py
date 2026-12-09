"""Explicit Stage/PROD owner migration with encrypted backup and isolated restore rehearsal."""
import hashlib,json,os,socket,subprocess,sys
from pathlib import Path

def main():
    assert os.geteuid()==0 and socket.getfqdn()=='vps.clubunio.com'
    assert len(sys.argv)==4 and sys.argv[1] in ['dev','stage','prod'] and sys.argv[2] in ['prepare','rehearse','apply']
    env,mode,pin=sys.argv[1:]; database='clubunio_'+env
    if env=='prod' and mode=='apply':
        ticket=os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET')
        if not ticket: raise RuntimeError('PROD requires the tested SVS release wrapper; see deploy/CLUBUNIO-PROD-RELEASE-GATE.md')
        subprocess.run(['/usr/bin/python3','/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py','authorize','--ticket',ticket,'--command-json',json.dumps(['/usr/bin/python3',*sys.argv])],check=True)
    home=Path('/root/clubunio-releases/admission-privacy-'+env+'-20261203'); home.mkdir(mode=0o700,parents=True,exist_ok=True);os.umask(0o077)
    ddl=(home/'migrations.sql').read_bytes().decode(); assert hashlib.sha256(ddl.encode()).hexdigest()==pin
    assert "current_database()<>'"+database+"'" in ddl and ddl.rstrip().endswith('COMMIT;')
    def run(args,data=None):
        p=subprocess.run(args,input=data,capture_output=True)
        if p.returncode:
            with (home/'errors-private.log').open('ab') as log:log.write(p.stdout+p.stderr+b'\n')
            raise RuntimeError('Migration command failed; private evidence retained: '+Path(args[0]).name)
        return p.stdout
    def sql(db,text):return run(['runuser','-u','postgres','--','psql','-X','-At','-v','ON_ERROR_STOP=1','-d',db],text.encode()).decode().strip()
    assert sql(database,'SELECT current_database()')==database
    expected_names=['2026_12_03_030000_account_privacy'] if env=='dev' else ['2026_12_03_020000_registration_process','2026_12_03_020010_admission_contributions','2026_12_03_020020_admission_invoice_snapshots','2026_12_03_030000_account_privacy']
    assert sql(database,"SELECT count(*) FROM clubunio.migrations WHERE migration IN ("+','.join("'"+n+"'" for n in expected_names)+")")=='0', 'Concurrent feature migration; re-review target'
    if mode=='apply':
        proof=json.loads((home/'backup-verified.json').read_text());assert proof['ddl_sha256']==pin and proof['restore_verified'] and proof['live_rollback_verified']
        assert not (home/'applied.json').exists()
        sql(database,ddl); result={'database':database,'ddl_sha256':pin,'applied':True}
        (home/'applied.json').write_text(json.dumps(result,indent=2));print(json.dumps(result));return
    if mode=='prepare':assert not (home/'backup-verified.json').exists()
    else:
        assert not (home/'applied.json').exists()
        old=json.loads((home/'backup-verified.json').read_text());assert old['cipher_sha256']==hashlib.sha256((home/'database.dump.enc').read_bytes()).hexdigest()
        (home/'backup-verified-before-minimal-grants.json').write_text(json.dumps(old,indent=2))
    key=Path('/root/clubunio-backups/master.key');assert key.is_file() and not key.is_symlink()
    cipher=home/'database.dump.enc'
    if cipher.exists():
        decoded=run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+str(key),'-in',str(cipher)])
        dump=decoded
    else:
        dump=run(['runuser','-u','postgres','--','pg_dump','-Fc','--lock-wait-timeout=10s',database])
        run(['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:'+str(key),'-out',str(cipher)],dump)
    decoded=run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+str(key),'-in',str(cipher)])
    assert hashlib.sha256(dump).digest()==hashlib.sha256(decoded).digest()
    run(['pg_restore','--file=/dev/null'],decoded)
    restore='clubunio_admission_privacy_'+env+'_20261203_test'
    assert sql('postgres',"SELECT count(*) FROM pg_database WHERE datname='"+restore+"'")=='0'
    run(['runuser','-u','postgres','--','createdb','-T','template0',restore])
    try:
        sql('postgres','REVOKE ALL ON DATABASE '+restore+' FROM PUBLIC')
        run(['runuser','-u','postgres','--','pg_restore','--no-owner','--no-privileges','--exit-on-error','-d',restore],decoded)
        tables=['members','registrations','invoices','team_players','member_representatives','account_member_links','canonical_contacts']
        fingerprint=lambda table:sql(restore,"SELECT md5(coalesce(string_agg(to_jsonb(t)::text,',' ORDER BY id),'')) FROM clubunio."+table+" t")
        prior={t:fingerprint(t) for t in tables}
        before=int(sql(restore,"SELECT count(*) FROM information_schema.tables WHERE table_schema='clubunio'"))
        sql(restore,ddl.replace("current_database()<>'"+database+"'","current_database()<>'"+restore+"'"))
        after=int(sql(restore,"SELECT count(*) FROM information_schema.tables WHERE table_schema='clubunio'"));assert after>=before
        assert all(fingerprint(t)==v for t,v in prior.items()), 'Unexpected legacy business-data mutation'
        assert sql(restore,"SELECT count(*) FROM clubunio.migrations WHERE migration IN ("+','.join("'"+n+"'" for n in expected_names)+")")==str(len(expected_names))
    finally:
        assert restore=='clubunio_admission_privacy_'+env+'_20261203_test'
        run(['runuser','-u','postgres','--','dropdb',restore])
    ledger_before=sql(database,'SELECT count(*) FROM clubunio.migrations')
    sql(database,ddl.rstrip()[:-len('COMMIT;')]+'ROLLBACK;\n')
    assert sql(database,'SELECT count(*) FROM clubunio.migrations')==ledger_before
    proof={'database':database,'ddl_sha256':pin,'cipher_sha256':hashlib.sha256(cipher.read_bytes()).hexdigest(),'decode_verified':True,'restore_verified':True,'live_rollback_verified':True,'legacy_business_data_preserved':True,'tables_before':before,'tables_after':after}
    (home/'backup-verified.json').write_text(json.dumps(proof,indent=2));print(json.dumps(proof))
if __name__=='__main__':main()
