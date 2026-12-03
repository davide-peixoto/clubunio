#!/usr/bin/env python3
"""DEV-free restore rehearsal: random temporary DB in the isolated ERP database only."""
import gzip
import io
import json
import os
from pathlib import Path
import re
import subprocess
import tarfile
import uuid
from cryptography.hazmat.primitives.ciphers.aead import AESGCM

def main():
    assert os.geteuid()==0
    os.umask(0o077)
    root=Path('/opt/clubunio-erpnext-prod')
    command=json.loads((root/'compose-command.json').read_text())
    target=Path('/root/clubunio-backups/erpnext-prod')
    meta=json.loads((target/'latest.json').read_text())
    cipher=(target/meta['file']).read_bytes()
    plain=AESGCM((target/'backup.key').read_bytes()).decrypt(cipher[:12],cipher[12:],b'clubunio-erpnext-prod-v1')
    with tarfile.open(fileobj=io.BytesIO(plain),mode='r:gz')as tar:
        sql=max((m for m in tar.getmembers()if m.name.endswith('.sql.gz')),key=lambda m:(m.mtime,m.name))
        content=gzip.decompress(tar.extractfile(sql).read())
        config=json.load(tar.extractfile('site/site_config.json'))
    assert not re.search(rb'(?im)^\s*(?:USE\s|CREATE\s+DATABASE)',content)
    name='erp_restore_probe_'+uuid.uuid4().hex[:12]
    assert re.fullmatch('erp_restore_probe_[a-f0-9]{12}',name)
    def db(sql,database=None):
        args=command+['exec','-T','db','sh','-c','MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mariadb -uroot --batch --skip-column-names'+(' '+database if database else '')]
        p=subprocess.run(args,input=sql,cwd=root,capture_output=True,timeout=300)
        if p.returncode: raise RuntimeError('Isolated restore command failed')
        return p.stdout.decode().strip()
    db(('CREATE DATABASE `'+name+'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;').encode())
    try:
        db(content,name)
        count=lambda database: int(db(("SELECT count(*) FROM information_schema.tables WHERE table_schema='"+database+"';").encode()))
        restored=count(name);original=count(config['db_name'])
        assert restored==original and restored>500
        companies=int(db(b'SELECT count(*) FROM `tabCompany`;',name))
        assert companies==int(db(b'SELECT count(*) FROM `tabCompany`;',config['db_name']))
        proof={'restore_verified':True,'tables':restored,'company_count':companies,'temporary_database_removed':True}
    finally:
        db(('DROP DATABASE `'+name+'`;').encode())
    (target/'restore-proof.json').write_text(json.dumps(proof,indent=2))
    print(json.dumps(proof))
if __name__=='__main__':main()
