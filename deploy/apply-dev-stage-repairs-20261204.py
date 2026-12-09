"""Narrow DEV/Stage-only code repair with pinned before-images and rollback."""
import base64, hashlib, json, os, pathlib, pwd, shutil, subprocess, sys, time

def main():
    env, payload_name, pin = sys.argv[1:]
    assert os.geteuid() == 0 and env in ['dev', 'stage']
    dev = env == 'dev'
    root = pathlib.Path('/var/www/svs-laravel/current').resolve() if dev else pathlib.Path('/home/runcloud/webapps/ClubUnioStage')
    assert root.is_dir() and (str(root).startswith('/var/www/svs-laravel/releases/') if dev else root.name == 'ClubUnioStage')
    user = 'www-data' if dev else 'clubunio-stage'
    php = '/usr/bin/php' if dev else '/RunCloud/Packages/php83rc/bin/php'
    payload = pathlib.Path(payload_name)
    assert hashlib.sha256(payload.read_bytes()).hexdigest() == pin
    m = json.loads(payload.read_text()); assert m['target'] == env
    allowed = {'app/ClubUnio/Resources/Relations/RepresentativesRelationManager.php', 'app/ClubUnio/Services/TenantDocumentStorage.php', 'app/ClubUnio/Services/AzureDocumentReader.php'}
    files = {n: base64.b64decode(b) for n, b in m['files'].items()}
    assert set(files) <= allowed and set(files) == set(m['before'])
    os.umask(0o077)
    home = pathlib.Path('/root/clubunio-releases/dev-stage-repairs-' + env + '-' + str(time.time_ns()))
    home.mkdir(mode=0o700)
    def sha(p): return hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None
    def run(args, actor=False):
        r = subprocess.run((['runuser', '-u', user, '--'] if actor else []) + args, cwd=root, capture_output=True)
        if r.returncode:
            (home/'private-error.log').write_bytes(r.stdout + r.stderr)
            raise RuntimeError('Native repair check failed; private diagnostic retained at ' + str(home))
        return r.stdout
    protected = {n: sha(root/n) for n in ['.env', '.env.postgresql.local', 'bootstrap/cache/config.php', 'bootstrap/cache/routes-v7.php', 'composer.lock']}
    metadata = {}; installed = []
    for n, b in files.items():
        p = root/n; assert not p.is_symlink() and sha(p) == m['before'][n], 'Concurrent source change'
        backup = home/'before'/n; backup.parent.mkdir(parents=True, exist_ok=True); shutil.copy2(p, backup)
        st = p.stat(); metadata[n] = (st.st_uid, st.st_gid)
        lint = home/('lint-' + str(len(metadata)) + '.php'); lint.write_bytes(b); run([php, '-l', str(lint)])
    qa = home/'qa.php'; qa.write_bytes(base64.b64decode(m['qa']))
    run([php, '-l', str(qa)])
    try:
        for n, b in files.items():
            p = root/n; tmp = p.with_name('.' + p.name + '.dev-stage-next'); assert not tmp.exists()
            shutil.copy2(p, tmp); tmp.write_bytes(b); os.chown(tmp, *metadata[n])
            if 'system.posix_acl_access' in os.listxattr(p): assert os.getxattr(p, 'system.posix_acl_access') == os.getxattr(tmp, 'system.posix_acl_access')
            tmp.replace(p); installed.append(n)
            run(['test', '-r', str(p)], True)
        run([php, 'artisan', 'list', '--raw'], True)
        result = json.loads(run([php, str(qa), str(root), env, str(home)]))
        assert result['passed'] and result['read_only'] and result['provider_writes'] == 0
        assert all(sha(root/n) == h for n, h in protected.items()), 'Protected configuration changed'
        assert all(sha(root/n) == hashlib.sha256(b).hexdigest() for n, b in files.items())
        run(['systemctl', 'reload', 'php8.3-fpm' if dev else 'php83rc-fpm'])
        url = 'https://dev.clubunio.ch/up' if dev else 'https://stage.clubunio.com/up'
        run(['curl', '--fail', '--silent', '--output', '/dev/null', url])
        result.update(target=env, files=len(files), protected_configuration_preserved=True, backup=str(home), health=200)
        (home/'complete.json').write_text(json.dumps(result, indent=2)); print(json.dumps(result))
    except BaseException:
        for n in reversed(installed):
            p = root/n; assert sha(p) == hashlib.sha256(files[n]).hexdigest(), 'Concurrent rollback change'
            shutil.copy2(home/'before'/n, p); os.chown(p, *metadata[n])
        run(['systemctl', 'reload', 'php8.3-fpm' if dev else 'php83rc-fpm'])
        raise

if __name__ == '__main__': main()
