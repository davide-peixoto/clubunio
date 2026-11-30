"""Owner-only additive app release migration, following an encrypted verified database backup."""
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys
import tarfile


def run(args,data=None):
    result=subprocess.run(args,input=data,capture_output=True)
    if result.returncode:raise RuntimeError(result.stderr.decode(errors='replace')[-1500:])
    return result.stdout


def main():
    assert os.geteuid()==0
    env=sys.argv[1];assert env in ['dev','stage','prod']
    os.umask(0o077)
    home=Path('/root/clubunio-releases/app-module-db-20261130')/env
    home.mkdir(parents=True,exist_ok=True,mode=0o700)
    assert not (home/'complete.json').exists(),'Already migrated'
    db='clubunio_'+env
    exists=run(['runuser','-u','postgres','--','psql','-X','-d',db,'-Atc',"select to_regclass('clubunio.mobile_module_releases') is not null"]).strip()
    assert exists==b'f','Existing policy table preserved'
    backup=run(['runuser','-u','postgres','--','pg_dump','-Fc','-d',db])
    key=Path('/root/clubunio-backups/master.key');assert key.is_file()
    cipher=['openssl','enc','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+str(key)]
    encrypted=run(cipher+['-salt'],backup)
    saved=home/'database.dump.enc';saved.write_bytes(encrypted)
    verified=run(cipher+['-d'],saved.read_bytes())
    assert hashlib.sha256(verified).digest()==hashlib.sha256(backup).digest()
    assert b'TOC Entries' in run(['pg_restore','--list'],verified)
    with tarfile.open('/root/app-module-releases-20261130.tar') as archive:
        sql=archive.extractfile(env+'.sql').read()
        manifest=json.load(archive.extractfile('manifest.json'))
    assert hashlib.sha256(sql).hexdigest()==manifest['hashes'][env+'.sql']
    (home/'migration.sql').write_bytes(sql)
    run(['runuser','-u','postgres','--','psql','-X','-v','ON_ERROR_STOP=1','-d',db],sql)
    evidence={'environment':env,'backupVerified':True,'migrationApplied':True,'ddlSha256':hashlib.sha256(sql).hexdigest()}
    (home/'complete.json').write_text(json.dumps(evidence,indent=2))
    print(json.dumps(evidence))


if __name__=='__main__':main()
