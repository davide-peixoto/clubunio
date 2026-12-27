"""Deploy one verified set of UI assets. No tenant provisioning."""
import json,sys,os,base64,socket,subprocess,hashlib
from pathlib import Path
home=Path(__file__).resolve().parent
gate='/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
site='erp.clubunio.com'
bench='/home/frappe/frappe-bench'
backend='clubunio-erp-prod-backend-1'
image='sha256:005eca39dadd1598ae5adbf29b182dfd39b52d415073d3da2b6339ad8f2f7b3e'


def worker(container,mode):
    code=(home/'catalogue.py').read_text().split('def main(')[0]
    assets={p.name:base64.b64encode(p.read_bytes()).decode() for p in home.glob('clubunio-*') if p.suffix in ('.png','.css','.svg')}
    terms=json.loads((home/'de.json').read_bytes())
    code+='\nassets=%r\nterms=%r\nmode=%r\n'%(assets,terms,mode)
    code+=(home/'ui.py').read_text()
    run=subprocess.run(['docker','exec','-i','-w',bench+'/sites',container,bench+'/env/bin/python','-B','-'],input=code.encode(),capture_output=True)
    if run.returncode:
        (home/'ui-error.log').write_bytes(run.stderr)
        raise RuntimeError('UI worker stopped')
    return run.stdout.decode().strip().splitlines()[-1]


if __name__=='__main__':
    if not __debug__ or os.geteuid()!=0 or socket.getfqdn()!='vps.clubunio.com':raise RuntimeError('host')
    os.umask(0o077)
    subprocess.run(['/usr/bin/python3',gate,'authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
                    '--command-json',json.dumps(['/usr/bin/python3']+sys.argv)],check=True)
    assert subprocess.check_output(['docker','inspect','-f','{{.Image}}',backend]).decode().strip()==image
    assert (home/'rehearsal-ok').is_file()
    before=home/'site_config.before'
    with before.open('xb') as f:
        subprocess.run(['docker','exec',backend,'cat','sites/'+site+'/site_config.json'],stdout=f,check=True)
    result=json.loads(worker(backend,'install'))
    (home/'added.json').write_text(json.dumps(result))
    assert worker(backend,'verify')=='verified'
    for p in home.glob('clubunio-*'):
        data=subprocess.check_output(['curl','-fsS','--max-time','15','-H','Host: '+site,'http://127.0.0.1:18080/files/'+p.name])
        assert p.read_bytes()==data
    (home/'receipt.json').write_text(json.dumps(dict(verified=True,translations=len(result['inserted']),assets=5)))
