"""Encrypted, authenticated ERPNext Pi backup; no production endpoints."""
import hashlib, io, json, os, subprocess, tarfile, time
from pathlib import Path
from cryptography.hazmat.primitives.ciphers.aead import AESGCM

def main():
    assert os.geteuid() == 0
    os.umask(0o077); home = Path(__file__).resolve().parent; backup = home/'backup'; backup.mkdir(mode=0o700, exist_ok=True)
    container = 'clubunio-erp-dev-backend-1'
    inspect = json.loads(subprocess.check_output(['docker','inspect',container]))[0]
    sites = Path(next(m['Source'] for m in inspect['Mounts'] if m['Destination']=='/home/frappe/frappe-bench/sites'))
    site = sites/'erp-dev.clubunio.com'; assert site.is_dir()
    start = time.time()
    run = subprocess.run(['docker','exec',container,'bench','--site','erp-dev.clubunio.com','backup'], capture_output=True, timeout=600)
    if run.returncode:
        (home/'backup-private.log').write_bytes(run.stdout+run.stderr); raise RuntimeError('Pi backup failed; private log retained')
    sql = max((site/'private/backups').glob('*database.sql.gz'), key=lambda p:p.stat().st_mtime)
    assert sql.stat().st_mtime >= start-5
    stream = io.BytesIO()
    with tarfile.open(fileobj=stream,mode='w:gz') as archive:
        archive.add(sql,arcname='backup/database.sql.gz')
        archive.add(site/'site_config.json',arcname='site/site_config.json')
    plain=stream.getvalue(); key=backup/'backup.key'
    if not key.exists(): key.write_bytes(os.urandom(32)); key.chmod(0o600)
    aes=AESGCM(key.read_bytes()); nonce=os.urandom(12); cipher=nonce+aes.encrypt(nonce,plain,b'clubunio-erpnext-pi-v1')
    assert aes.decrypt(cipher[:12],cipher[12:],b'clubunio-erpnext-pi-v1')==plain
    name=str(time.time_ns())+'.aesgcm'; (backup/name).write_bytes(cipher)
    proof={'file':name,'sha256':hashlib.sha256(cipher).hexdigest(),'authenticated_decrypt_verified':True,'site':'erp-dev.clubunio.com'}
    (backup/'latest.json').write_text(json.dumps(proof,indent=2));print(json.dumps(proof))

if __name__=='__main__':main()
