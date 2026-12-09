"""Test the exact native payload on a fresh isolated Stage/PROD copy. No provider calls."""
import json,subprocess,sys,uuid
from pathlib import Path
H=Path('/root/clubunio-releases/mobile-login-20261202')

def main():
    target=sys.argv[1];assert target in ['prod','stage']
    name='clubunio_mobile_login_qa_'+uuid.uuid4().hex[:8]
    dump=H/(target+'-qa-before-'+uuid.uuid4().hex+'.dump')
    with dump.open('xb')as f:
        subprocess.run(['runuser','-u','postgres','--','pg_dump','-Fc','--no-owner','--lock-wait-timeout=10s','clubunio_'+target],stdout=f,check=True)
    subprocess.run(['runuser','-u','postgres','--','createdb','-O','userunio',name],check=True)
    try:
        with dump.open('rb')as f:
            subprocess.run(['runuser','-u','postgres','--','pg_restore','--exit-on-error','--role=userunio','--no-owner','--no-privileges','-d',name],stdin=f,check=True,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
        result=subprocess.run(['/RunCloud/Packages/php83rc/bin/php',str(H/'verify-mobile-login-copy.php'),name,target],capture_output=True)
        (H/(target+'-qa-output-private.txt')).write_bytes(result.stdout+result.stderr)
        assert result.returncode==0,'Copy login check failed; private diagnostics retained'
        lines=result.stdout.decode().strip().splitlines()
        try:proof=json.loads(lines[-1])
        except (ValueError,IndexError):raise RuntimeError('Copy login response invalid; private diagnostic retained')
        assert proof['passed'];(H/(target+'-qa-result.json')).write_text(json.dumps(proof,indent=2))
        if target=='prod':(H/'qa-result.json').write_text(json.dumps(proof,indent=2))
        print(json.dumps({'target':target,**proof}))
    finally:
        subprocess.run(['runuser','-u','postgres','--','dropdb',name],check=True)

if __name__=='__main__':main()
