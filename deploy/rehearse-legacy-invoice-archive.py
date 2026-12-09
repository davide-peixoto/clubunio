"""Restore a fresh PROD copy, verify read-only archive behavior, remove only that copy."""
import json, os, subprocess, uuid
from pathlib import Path

HOME = Path('/root/clubunio-releases/legacy-invoice-archive-20261203')

def main():
    os.umask(0o077)
    name = 'clubunio_invoice_archive_qa_'+uuid.uuid4().hex[:8]
    dump = HOME/('prod-before-'+uuid.uuid4().hex+'.dump')
    with dump.open('xb') as handle:
        subprocess.run(['runuser','-u','postgres','--','pg_dump','-Fc','--no-owner','--lock-wait-timeout=10s','clubunio_prod'], stdout=handle, check=True)
    subprocess.run(['runuser','-u','postgres','--','createdb','-O','userunio',name], check=True)
    try:
        with dump.open('rb') as handle:
            subprocess.run(['runuser','-u','postgres','--','pg_restore','--exit-on-error','--role=userunio','--no-owner','--no-privileges','-d',name], stdin=handle, check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        result = subprocess.run(['/RunCloud/Packages/php83rc/bin/php',str(HOME/'verify-legacy-invoice-archive.php'),name], capture_output=True)
        (HOME/'copy-output-private.txt').write_bytes(result.stdout+result.stderr)
        assert result.returncode == 0, 'Archive copy verification failed; private diagnostic retained'
        proof = json.loads((HOME/'copy-result.json').read_text())
        assert proof['passed'] and proof['invoice_and_lines_unchanged']
        print(json.dumps(proof))
    finally:
        subprocess.run(['runuser','-u','postgres','--','dropdb',name], check=True)

if __name__ == '__main__':
    main()
