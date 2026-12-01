"""Apply the exact DEV migration only after encrypted restore and rollback rehearsal."""
import hashlib
import json
import os
from pathlib import Path
import socket
import subprocess

HOME=Path('/root/clubunio-releases/contribution-decisions-dev-20261201')

def main():
    assert os.geteuid()==0 and socket.getfqdn()=='vps.clubunio.com'
    os.umask(0o077)
    proof=json.loads((HOME/'backup-verified.json').read_text())
    assert proof['database']=='clubunio_dev' and proof['migrations']==1 and proof['new_tables']==2
    assert proof['restore_verified'] and proof['decode_verified'] and proof['live_ddl_rollback_verified']
    assert not (HOME/'ddl-applied.json').exists()
    statement=(HOME/'migration.sql').read_text()
    expected=(HOME/'reviewed-ddl-sha256').read_text().strip()
    assert hashlib.sha256(statement.encode()).hexdigest()==expected
    assert proof['ddl_sha256']==expected, 'DDL changed since restore and rollback rehearsal'
    result=subprocess.run(['runuser','-u','postgres','--','psql','-X','-At','-v','ON_ERROR_STOP=1','-d','clubunio_dev'],input=statement.encode(),capture_output=True)
    if result.returncode:
        (HOME/'private-ddl-errors.log').write_bytes(result.stdout+result.stderr)
        raise RuntimeError('Exact DEV DDL failed; transaction rolled back')
    applied={'database':'clubunio_dev','migrations':1,'new_tables':2,'backup_verified':True,'ddl_sha256':expected,'cipher_sha256':proof['cipher_sha256']}
    (HOME/'ddl-applied.json').write_text(json.dumps(applied,indent=2));print(json.dumps(applied))

if __name__=='__main__':main()
