import hashlib,json,os,subprocess,uuid
from pathlib import Path
H=Path('/root/clubunio-releases/representative-tab-20261204')
os.umask(0o077)
name='clubunio_representative_tab_qa_'+uuid.uuid4().hex[:8]
dump=H/('prod-before-'+uuid.uuid4().hex+'.dump')
with dump.open('xb')as f:subprocess.run(['runuser','-u','postgres','--','pg_dump','-Fc','--no-owner','--lock-wait-timeout=10s','clubunio_prod'],stdout=f,check=True)
subprocess.run(['runuser','-u','postgres','--','createdb','-O','userunio',name],check=True)
try:
    with dump.open('rb')as f:subprocess.run(['runuser','-u','postgres','--','pg_restore','--exit-on-error','--role=userunio','--no-owner','--no-privileges','-d',name],stdin=f,check=True,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
    p=subprocess.run(['/RunCloud/Packages/php83rc/bin/php',str(H/'verify-representative-tab.php'),name],capture_output=True)
    (H/'copy-output-private.txt').write_bytes(p.stdout+p.stderr)
    assert p.returncode==0,'Representative tab copy check stopped; private diagnostic retained'
    print(p.stdout.decode().strip())
finally:subprocess.run(['runuser','-u','postgres','--','dropdb',name],check=True)
