"""Gated owner command: reviewed planner corrections only; no deployed code/ACL changes."""
import hashlib, json, os, subprocess, sys
from pathlib import Path

HOME = Path('/root/clubunio-releases/ba-training-cancellations-20261203')
APP = Path('/home/runcloud/webapps/ClubUnioProd')
PHP = '/RunCloud/Packages/php83rc/bin/php'
GATE = '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'

def sha(p):
    return hashlib.sha256(p.read_bytes()).hexdigest()

def run(args, data=None, env=None):
    result = subprocess.run(args,input=data,capture_output=True,env=env)
    if result.returncode:
        (HOME/'apply-error-private.txt').write_bytes(result.stdout+result.stderr)
        raise RuntimeError('Reviewed Ba correction stopped; private diagnostic retained')
    return result.stdout

def main():
    assert os.geteuid() == 0
    os.umask(0o077)
    run(['/usr/bin/python3',GATE,'authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
         '--command-json',json.dumps(['/usr/bin/python3',*sys.argv])])
    proof = json.loads((HOME/'copy-result.json').read_text())
    assert proof['passed'] and proof['created'] == 5 and proof['repeat_writes'] == 0
    before = json.loads((HOME/'code-before.json').read_text())
    assert all(sha(APP/name) == digest for name,digest in before.items())
    env = os.environ.copy()
    env['CLUBUNIO_BA_TESTED_OWNER'] = '1'
    output = run([PHP,str(HOME/'repair-ba-training-cancellations.php'),'clubunio_prod','apply'],env=env)
    assert json.loads(output)['passed']
    # Invalidate normal planning caches as their real owner, never via root-owned cache files.
    code = b"<?php $r='/home/runcloud/webapps/ClubUnioProd';require $r.'/vendor/autoload.php';$a=require $r.'/bootstrap/app.php';$a->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();app(App\\ClubUnio\\Services\\PlanningChangeSignal::class)->changed(App\\ClubUnio\\Models\\Tenant::findOrFail(12));"
    run(['runuser','-u','clubunio-prod','--',PHP],data=code)
    run([PHP,str(HOME/'repair-ba-training-cancellations.php'),'clubunio_prod','verify'])
    run(['curl','--fail','--silent','--output','/dev/null','https://app.clubunio.com/up'])
    assert all(sha(APP/name) == digest for name,digest in before.items())
    print(output.decode().strip())

if __name__ == '__main__':
    main()
