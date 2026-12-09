"""DEV-only additive snapshot follow-up with a fresh encrypted restore rehearsal."""
import hashlib,json,os,socket,subprocess,sys
from pathlib import Path

def main():
    assert os.geteuid()==0 and socket.getfqdn()=='vps.clubunio.com' and len(sys.argv)==4
    mode,path,pin=sys.argv[1:];assert mode in ['prepare','apply']
    source=Path(path);assert source.is_file() and hashlib.sha256(source.read_bytes()).hexdigest()==pin
    ddl=source.read_text();assert "current_database()<>'clubunio_dev'" in ddl and ddl.rstrip().endswith('COMMIT;')
    assert 'CREATE TABLE clubunio.admission_invoice_snapshots' in ddl and 'DROP ' not in ddl.upper()
    os.umask(0o077);home=Path('/root/clubunio-releases/admission-dev-snapshots-20261203');home.mkdir(parents=True,exist_ok=True,mode=0o700)
    key=Path('/root/clubunio-backups/master.key');assert key.is_file() and not key.is_symlink()
    def run(args,data=None):
        result=subprocess.run(args,input=data,capture_output=True)
        if result.returncode:
            (home/'private-error.log').write_bytes(result.stdout+result.stderr);raise RuntimeError('Snapshot DB check failed: '+Path(args[0]).name)
        return result.stdout
    def sql(db,text):return run(['runuser','-u','postgres','--','psql','-X','-At','-v','ON_ERROR_STOP=1','-d',db],text.encode()).decode().strip()
    assert sql('clubunio_dev','SELECT current_database()')=='clubunio_dev'
    if mode=='apply':
        proof=json.loads((home/'verified.json').read_text());assert proof['ddl_sha256']==pin and proof['restore_verified'] and not (home/'applied.json').exists()
        sql('clubunio_dev',ddl);(home/'applied.json').write_text(json.dumps({'ddl_sha256':pin,'applied':True}));print(json.dumps({'target':'dev','applied':True}));return
    assert not (home/'verified.json').exists()
    dump=run(['runuser','-u','postgres','--','pg_dump','-Fc','--lock-wait-timeout=10s','clubunio_dev'])
    cipher=home/'database.dump.enc';assert not cipher.exists()
    run(['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:'+str(key),'-out',str(cipher)],dump)
    restored=run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+str(key),'-in',str(cipher)])
    assert hashlib.sha256(dump).digest()==hashlib.sha256(restored).digest()
    clone='clubunio_admission_snapshot_dev_20261203_test';assert sql('postgres',"SELECT count(*) FROM pg_database WHERE datname='"+clone+"'")=='0'
    run(['runuser','-u','postgres','--','createdb','-T','template0',clone])
    try:
        sql('postgres','REVOKE ALL ON DATABASE '+clone+' FROM PUBLIC')
        run(['runuser','-u','postgres','--','pg_restore','--no-owner','--no-privileges','--exit-on-error','-d',clone],restored)
        sql(clone,ddl.replace("current_database()<>'clubunio_dev'","current_database()<>'"+clone+"'"))
        assert sql(clone,"SELECT count(*) FROM clubunio.migrations WHERE migration='2026_12_03_020020_admission_invoice_snapshots'")=='1'
        assert sql(clone,"SELECT count(*) FROM pg_trigger WHERE tgname='admission_invoice_snapshot_immutable' AND NOT tgisinternal")=='1'
    finally:run(['runuser','-u','postgres','--','dropdb',clone])
    sql('clubunio_dev',ddl.rstrip()[:-len('COMMIT;')]+'ROLLBACK;')
    proof={'target':'dev','ddl_sha256':pin,'restore_verified':True,'live_rollback_verified':True,'backup':str(cipher)}
    (home/'verified.json').write_text(json.dumps(proof));print(json.dumps(proof))

if __name__=='__main__':main()
