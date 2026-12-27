"""Private command for the tested ClubUnio PROD release gate. No direct activation."""
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys

APP = Path('/home/runcloud/webapps/ClubUnioProd')
GATE = Path('/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py')
PHP = '/RunCloud/Packages/php83rc/bin/php'
HOME = Path(__file__).resolve().parent


def expect(ok, reason):
    if not ok:
        raise RuntimeError(reason)


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest() if path.exists() else None


def run(*args, data=None):
    p = subprocess.run(args, cwd=APP, input=data, capture_output=True, timeout=120)
    if p.returncode:
        (HOME/'private-error.log').write_bytes(p.stdout+p.stderr)
        raise RuntimeError('Review private error log')
    return p.stdout


PUBLIC = APP/'public/downloads/clubunio'


def public_files(manifest):
    archives = {Path(key).name:value['after'] for key,value in manifest.items() if key.endswith('.zip')}
    expect(PUBLIC.resolve()==PUBLIC and PUBLIC.is_dir() and len(archives)==3, 'Unexpected public folder')
    expect({p.name for p in PUBLIC.iterdir()} == set(archives)|{'SHA256SUMS'}, 'Public contents changed')
    for p in PUBLIC.iterdir():
        expect(not p.is_symlink() and p.is_file(), 'Unexpected public object')
        if p.name in archives:
            expect(sha(p)==archives[p.name], 'Unexpected public archive')
    expect((PUBLIC/'SHA256SUMS').read_text().splitlines()==[v+'  '+k for k,v in archives.items()], 'Checksum file changed')


def check():
    manifest = json.loads((HOME/'manifest.json').read_text())
    for name, spec in manifest.items():
        dest = APP/name
        expect(dest.resolve() == dest and dest.is_relative_to(APP) and dest.parent.is_dir()
               and not dest.is_symlink() and sha(dest) == spec['before'], 'Preimage mismatch '+name)
        blob = HOME/spec['file']
        expect(sha(blob) == spec['after'], 'Unexpected artifact')
        if name.endswith('.php') and not name.endswith('.blade.php'):
            run(PHP, '-l', blob)
        if name.endswith('.blade.php'):
            run('runuser','-u','clubunio-prod','--',PHP,'-r',
                'require "vendor/autoload.php"; $a=require "bootstrap/app.php";'
                '$a->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();'
                'token_get_all(app("blade.compiler")->compileString(stream_get_contents(STDIN)),TOKEN_PARSE);',
                data=blob.read_bytes())
    public_files(manifest)
    return manifest


def smoke():
    result = run('runuser','-u','clubunio-prod','--',PHP,'--','prod',data=(HOME/'probe.php').read_bytes())
    expect(json.loads(result).get('status') == 'ok', 'Native check failed')
    (HOME/'native.json').write_bytes(result)


def activate():
    cmd = ['/usr/bin/python3', str(HOME/'owner.py'), 'install']
    expect(sys.argv == cmd[1:], 'Unplanned activation')
    run('/usr/bin/python3',GATE,'authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
        '--command-json',json.dumps(cmd))
    manifest = check()
    before = HOME/'before'
    before.mkdir(mode=0o700)
    for name, spec in manifest.items():
        dest = APP/name
        src = dest if spec['before'] else APP/spec['template']
        if spec['before']:
            run('cp','-a',dest,before/spec['file'])
        candidate = before/('next-'+spec['file'])
        run('cp','-a',src,candidate)
        candidate.write_bytes((HOME/spec['file']).read_bytes())
        expect(sha(candidate) == spec['after'] and candidate.stat().st_dev == dest.parent.stat().st_dev,
               'Candidate mismatch')
    changed = []
    try:
        for name, spec in manifest.items():
            dest = APP/name
            expect(sha(dest) == spec['before'], 'Concurrent application change')
            os.replace(before/('next-'+spec['file']),dest)
            changed.append(name)
            expect(sha(dest) == spec['after'], 'Deployed hash mismatch')
            run('runuser','-u','clubunio-prod','--','test','-r',dest)
        smoke()
        public_files(manifest)
        os.replace(PUBLIC,before/'old-public-downloads')
        expect(not PUBLIC.exists(), 'Public archives still reachable')
    except BaseException:
        for name in reversed(changed):
            dest = APP/name
            spec = manifest[name]
            expect(sha(dest) == spec['after'], 'Concurrent application change during rollback')
            if spec['before']:
                os.replace(before/spec['file'],dest)
            else:
                dest.unlink()
        raise


if __name__ == '__main__':
    os.umask(0o077)
    expect(os.geteuid() == 0 and HOME.parent == Path('/root/clubunio-releases'), 'Unexpected host path')
    if sys.argv[1:] == ['preflight']:
        print('Preimages checked:',len(check()))
    elif sys.argv[1:] == ['verify']:
        for name, spec in json.loads((HOME/'manifest.json').read_text()).items():
            expect(sha(APP/name) == spec['after'], 'Changed '+name)
        smoke()
        expect(not PUBLIC.exists(),'Legacy public path exists')
        print('Native verification OK')
    else:
        activate()
