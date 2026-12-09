#!/usr/bin/env python3
"""Encrypted, authenticated site backup. Never prints database credentials."""
import datetime
import hashlib
import json
import os
from pathlib import Path
import subprocess
import tarfile
import tempfile
from cryptography.hazmat.primitives.ciphers.aead import AESGCM

def main():
    assert os.geteuid() == 0
    os.umask(0o077)
    root=Path('/opt/clubunio-erpnext-prod')
    command=json.loads((root/'compose-command.json').read_text())
    run=lambda args:subprocess.run(command+args,cwd=root,capture_output=True,check=True).stdout
    run(['exec','-T','backend','bench','--site','erp.clubunio.com','backup','--with-files'])
    target=Path('/root/clubunio-backups/erpnext-prod');target.mkdir(mode=0o700,exist_ok=True)
    key=target/'backup.key'
    if not key.exists():
        with key.open('xb') as f:f.write(AESGCM.generate_key(bit_length=256))
    with tempfile.TemporaryDirectory(prefix='erp-backup-',dir=target)as tmp:
        tmp=Path(tmp)
        run(['cp','backend:/home/frappe/frappe-bench/sites/erp.clubunio.com',str(tmp/'site')])
        archive=tmp/'site.tar.gz'
        with tarfile.open(archive,'w:gz')as tar:tar.add(tmp/'site',arcname='site')
        plain=archive.read_bytes();nonce=os.urandom(12);aad=b'clubunio-erpnext-prod-v1'
        cipher=AESGCM(key.read_bytes()).encrypt(nonce,plain,aad)
        assert AESGCM(key.read_bytes()).decrypt(nonce,cipher,aad)==plain
        name=datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%SZ')+'.aesgcm'
        destination=target/name;destination.write_bytes(nonce+cipher)
        proof={'file':name,'bytes':destination.stat().st_size,'sha256':hashlib.sha256(destination.read_bytes()).hexdigest(),'decrypt_verified':True,'offsite':False}
        (target/'latest.json').write_text(json.dumps(proof,indent=2))
        print(json.dumps(proof))
if __name__=='__main__':main()
