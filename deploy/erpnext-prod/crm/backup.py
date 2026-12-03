#!/usr/bin/env python3
"""Encrypted hourly recovery copy of bridge, pending inquiries, receipts and key."""
import datetime
import fcntl
import hashlib
import io
import json
import os
from pathlib import Path
import tarfile
import time
from cryptography.hazmat.primitives.ciphers.aead import AESGCM

assert os.geteuid()==0;os.umask(0o077)
home=Path('/opt/clubunio-website-crm');spool=Path('/var/lib/clubunio-website-crm')
target=Path('/root/clubunio-backups/website-crm');target.mkdir(mode=0o700,exist_ok=True)
with (home/'.worker-lock').open('a')as worker:
    fcntl.flock(worker,fcntl.LOCK_EX)
    fd=os.open(spool/'.lock',os.O_RDWR|os.O_NOFOLLOW)
    with os.fdopen(fd,'a')as form:
        fcntl.flock(form,fcntl.LOCK_EX)
        stream=io.BytesIO()
        with tarfile.open(fileobj=stream,mode='w:gz')as archive:
            archive.add(home,arcname='runtime');archive.add(spool,arcname='outbox')
        plain=stream.getvalue()
key=Path('/root/clubunio-backups/erpnext-prod/backup.key').read_bytes();nonce=os.urandom(12)
encrypted=AESGCM(key).encrypt(nonce,plain,b'clubunio-website-crm-backup-v1')
assert AESGCM(key).decrypt(nonce,encrypted,b'clubunio-website-crm-backup-v1')==plain
name=datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%SZ')+'.aesgcm'
file=target/name;file.write_bytes(nonce+encrypted)
proof={'file':name,'bytes':file.stat().st_size,'sha256':hashlib.sha256(file.read_bytes()).hexdigest(),'decrypt_verified':True}
(target/'latest.json').write_text(json.dumps(proof,indent=2))
for prior in target.glob('????????T??????Z.aesgcm'):
    if prior.stat().st_mtime<time.time()-30*86400:prior.unlink()
print(json.dumps(proof))
