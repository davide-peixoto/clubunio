"""Install the exact previously verified PROD service on DEV/Stage, without data grants."""
import base64
import hashlib
import json
import os
from pathlib import Path
import pwd
import subprocess
import sys
import time


def main():
    assert os.geteuid() == 0 and len(sys.argv) == 4
    target, filename, pin = sys.argv[1:]
    assert target in ['dev', 'stage'], 'PROD is read-only in this sync'
    payload = Path(filename)
    assert hashlib.sha256(payload.read_bytes()).hexdigest() == pin
    data = json.loads(payload.read_text())
    assert data['target'] == target
    root = Path('/var/www/svs-laravel/current').resolve() if target == 'dev' else Path('/home/runcloud/webapps/ClubUnioStage')
    if target == 'dev':
        assert str(root).startswith('/var/www/svs-laravel/releases/')
    else:
        assert root.resolve() == root
    user = 'www-data' if target == 'dev' else 'clubunio-stage'
    php = '/usr/bin/php' if target == 'dev' else '/RunCloud/Packages/php83rc/bin/php'
    dest = root / 'app/ClubUnio/Services/VerifiedMinorParentRepair.php'
    assert not dest.is_symlink()
    source = base64.b64decode(data['source'])
    sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None
    assert hashlib.sha256(source).hexdigest() == data['source_sha256']
    assert sha(dest) in [None, data['source_sha256']], 'Unexpected existing source; do not overwrite'
    assert all(sha(root / ('app/ClubUnio/Services/'+n+'.php')) == h for n, h in data['dependencies'].items()), 'Dependency drift'
    protected = {n: sha(root/n) for n in ['.env', '.env.postgresql.local', 'bootstrap/cache/config.php', 'composer.lock']}
    home = payload.parent / ('installed-'+target+'-'+str(time.time_ns()))
    home.mkdir(mode=0o700)
    def run(args, content=None):
        r = subprocess.run(args, input=content, capture_output=True, cwd=root)
        if r.returncode:
            (home/'private-error.log').write_bytes(r.stdout+r.stderr)
            raise RuntimeError('Native installation check stopped; private diagnostic retained')
        return r.stdout
    created = not dest.exists()
    try:
        if created:
            temp = dest.with_name('.'+dest.name+'.sync-next')
            assert not temp.exists()
            try:
                temp.write_bytes(source)
                temp.chmod(0o640)
                if target == 'dev':
                    os.chown(temp, 0, pwd.getpwnam(user).pw_gid)
                else:
                    run(['setfacl', '-m', 'u:'+user+':r--,g:users-rc:---', str(temp)])
                run([php, '-l', str(temp)])
                os.replace(temp, dest)
            finally:
                temp.unlink(missing_ok=True)
        qa = base64.b64decode(data['qa'])
        program = qa.replace(b'$argv[1]', json.dumps(str(root)).encode()).replace(b'stream_get_contents(STDIN)',
            ('base64_decode('+json.dumps(base64.b64encode(json.dumps(data).encode()).decode())+')').encode())
        output = run(['runuser', '-u', user, '--', php], program)
        (home/'native-qa.log').write_bytes(output)
        result = json.loads(output)
        assert result['checks'] == 20 and result['member_data_writes'] == 0 and result['provider_calls'] == 0
        assert all(sha(root/n) == h for n,h in protected.items()), 'Protected configuration changed'
        assert sha(dest) == data['source_sha256']
        result.update(created=created, configuration_preserved=True, source_commit=data['source_commit'])
        (home/'complete.json').write_text(json.dumps(result, indent=2))
        print(json.dumps(result))
    except BaseException:
        if created and dest.exists():
            assert sha(dest) == data['source_sha256'], 'Concurrent source modification'
            dest.unlink()
        raise


if __name__ == '__main__':
    main()
