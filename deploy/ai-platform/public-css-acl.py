"""Add only the native nginx reader to the exact released AI stylesheet."""
import hashlib
import json
import os
from pathlib import Path
import pwd
import subprocess
import sys
import uuid


def main():
    env, pin = sys.argv[1:]
    assert os.geteuid() == 0 and env in ['stage', 'prod']
    os.umask(0o077)
    home = Path('/root/clubunio-releases/ai-platform-' + env + '-20261210')
    payload = home / 'payload.json'
    sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
    assert not payload.is_symlink() and sha(payload) == pin
    m = json.loads(payload.read_text())
    assert m['target'] == env and m['source_commit'] == '2d5b54cd88dca3afaaf722d604f8accf43f6b901'
    assert len(m['files']) == 62
    if env == 'prod':
        ticket = os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET')
        assert ticket, 'PROD requires the exact release gate ticket'
        subprocess.run(['/usr/bin/python3', '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py',
                        'authorize', '--ticket', ticket, '--command-json',
                        json.dumps(['/usr/bin/python3', str(Path(__file__).resolve()), *sys.argv[1:]])],
                       check=True, capture_output=True)
    root = Path('/home/runcloud/webapps/ClubUnio' + env.capitalize())
    assert root.resolve() == root and not root.is_symlink()
    assert all(not (root / n).is_symlink() and sha(root / n) == h for n, h in m['hashes'].items())
    assert all(sha(root / n) == h for n, h in m['protected'].items())
    path = root / 'public/css/clubunio-ai-workspace.css'
    assert all(not p.is_symlink() for p in [path, *path.parents])
    expected = '99ed5c382125d28e89b0b1fa5d5fcfe4dad6217d2c11059dfb673baaece75581'
    assert sha(path) == expected
    before_stat = path.stat()
    assert before_stat.st_uid == 0 and before_stat.st_gid == pwd.getpwnam('clubunio-' + env).pw_gid
    run = lambda args, **kw: subprocess.run(args, check=True, capture_output=True, **kw).stdout
    before = run(['getfacl', '--absolute-names', '--access', str(path)])
    lines = before.decode().splitlines()
    assert 'mask::r--' in lines and 'other::---' in lines and 'group:users-rc:---' in lines
    previous = [x for x in lines if x.startswith('user:runcloud-www:')]
    assert previous in [[], ['user:runcloud-www:r--']]
    attempt = home / ('public-css-acl-' + uuid.uuid4().hex)
    attempt.mkdir(mode=0o700)
    (attempt / 'before.acl').write_bytes(before)
    try:
        run(['setfacl', '-m', 'u:runcloud-www:r--', str(path)])
        after = run(['getfacl', '--absolute-names', '--access', str(path)])
        without_reader = lambda data: [x for x in data.decode().splitlines() if not x.startswith('user:runcloud-www:')]
        assert without_reader(after) == without_reader(before), 'An unrelated ACL changed'
        assert path.stat().st_mode == before_stat.st_mode and sha(path) == expected
        for user in ['runcloud-www', 'clubunio-' + env]:
            run(['runuser', '-u', user, '--', 'test', '-r', str(path)])
        proof = {'target': env, 'path': 'public/css/clubunio-ai-workspace.css', 'sha256': expected,
                 'source_commit': m['source_commit'], 'payload_sha256': pin,
                 'nginx_readable': True, 'app_readable': True, 'other_acls_unchanged': True,
                 'source_bytes_unchanged': True, 'changed': not previous}
        (attempt / 'after.acl').write_bytes(after)
        (home / 'public-css-acl-proof.json').write_text(json.dumps(proof, indent=2))
        print(json.dumps(proof))
    except BaseException:
        run(['setfacl', '--restore=-'], input=before)
        assert run(['getfacl', '--absolute-names', '--access', str(path)]) == before
        raise


if __name__ == '__main__':
    main()
