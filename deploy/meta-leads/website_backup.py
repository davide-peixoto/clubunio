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
from contextlib import nullcontext
from cryptography.hazmat.primitives.ciphers.aead import AESGCM

assert os.geteuid()==0;os.umask(0o077)
home=Path('/opt/clubunio-website-crm');spool=Path('/var/lib/clubunio-website-crm')
target=Path('/root/clubunio-backups/website-crm');target.mkdir(mode=0o700,exist_ok=True)
meta_home=Path('/opt/clubunio-meta-leads');meta_state=Path('/var/lib/clubunio-meta-leads')
assert meta_home.is_dir()==meta_state.is_dir()
meta_present=meta_home.is_dir()
sales_home=Path('/opt/clubunio-owner-sales');sales_state=Path('/var/lib/clubunio-owner-sales')
assert sales_home.is_dir()==sales_state.is_dir()
sales_present=sales_home.is_dir()
sales_stream=io.BytesIO()
if sales_present:
    assert not sales_home.is_symlink() and not sales_state.is_symlink()
    with (sales_state/'.lock').open('a')as sales_lock:
        fcntl.flock(sales_lock,fcntl.LOCK_EX)
        with tarfile.open(fileobj=sales_stream,mode='w')as sales_archive:
            sales_archive.add(sales_home,arcname='owner-sales-runtime')
            sales_archive.add(sales_state,arcname='owner-sales-state')
sales_raw=sales_stream.getvalue()
if meta_present:
    assert not meta_home.is_symlink() and not meta_state.is_symlink()
# Acquire Meta first: never hold the website submission lock while waiting
# for a slow Graph/ERP request in the separate Meta worker.
meta_lock=(meta_state/'.lock').open('a') if meta_present else nullcontext()
with meta_lock as locked:
    if meta_present:fcntl.flock(locked,fcntl.LOCK_EX)
    meta_stream=io.BytesIO()
    if meta_present:
        with tarfile.open(fileobj=meta_stream,mode='w')as meta_archive:
            meta_archive.add(meta_home,arcname='meta-runtime')
            meta_archive.add(meta_state,arcname='meta-outbox')
    meta_raw=meta_stream.getvalue()
with (home/'.worker-lock').open('a')as worker:
    fcntl.flock(worker,fcntl.LOCK_EX)
    fd=os.open(spool/'.lock',os.O_RDWR|os.O_NOFOLLOW)
    with os.fdopen(fd,'a')as form:
        fcntl.flock(form,fcntl.LOCK_EX)
        stream=io.BytesIO()
        with tarfile.open(fileobj=stream,mode='w:gz')as archive:
            archive.add(home,arcname='runtime');archive.add(spool,arcname='outbox')
            if meta_present:
                with tarfile.open(fileobj=io.BytesIO(meta_raw),mode='r:')as meta_archive:
                    for member in meta_archive.getmembers():
                        archive.addfile(member,meta_archive.extractfile(member) if member.isfile() else None)
            if sales_present:
                with tarfile.open(fileobj=io.BytesIO(sales_raw),mode='r:')as sales_archive:
                    for member in sales_archive.getmembers():
                        archive.addfile(member,sales_archive.extractfile(member) if member.isfile() else None)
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
