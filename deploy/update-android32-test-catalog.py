"""Reviewed DEV/Stage-only public catalog transition from internal Android29 to32."""
import base64
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys


def main():
    env, mode = sys.argv[1:3]
    assert os.geteuid() == 0 and env in ['dev', 'stage'] and mode in ['plan', 'apply']
    os.umask(0o077)
    home = Path('/root/clubunio-releases/android32-catalog-' + env + '-20261211')
    home.mkdir(mode=0o700, exist_ok=True)
    assert not home.is_symlink() and home.stat().st_uid == 0 and not (home.stat().st_mode & 0o077)
    root = Path('/var/www/svs-laravel/current').resolve() if env == 'dev' else Path('/home/runcloud/webapps/ClubUnioStage')
    assert root.is_dir() and root.resolve() == root
    php = '/usr/bin/php' if env == 'dev' else '/RunCloud/Packages/php83rc/bin/php'
    user = 'www-data' if env == 'dev' else 'clubunio-stage'
    origin = 'https://dev.clubunio.ch' if env == 'dev' else 'https://stage.clubunio.com'
    envfile, cache = root / '.env', root / 'bootstrap/cache/config.php'
    assert all(p.is_file() and not p.is_symlink() and p.resolve().is_relative_to(root) for p in [envfile, cache])
    sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
    def metadata(p):
        s = p.stat()
        return {'uid': s.st_uid, 'gid': s.st_gid, 'mode': s.st_mode & 0o7777,
                'acl': base64.b64encode(os.getxattr(p, 'system.posix_acl_access')).decode() if 'system.posix_acl_access' in os.listxattr(p) else None}
    def run(args, actor=False):
        r = subprocess.run((['runuser', '-u', user, '--'] if actor else []) + args,
                           cwd=root, capture_output=True, timeout=120)
        if r.returncode:
            (home / 'private-error.log').write_bytes(r.stdout + r.stderr)
            raise RuntimeError('Catalog operation failed; private diagnostic retained')
        return r.stdout
    before = {str(p): sha(p) for p in [envfile, cache]}
    meta = {str(p): metadata(p) for p in [envfile, cache]}
    rows = json.loads(run([php, '-r', '$c=require $argv[1];echo json_encode($c["clubunio-mobile-releases"]["entries"],JSON_THROW_ON_ERROR);', str(cache)]))
    assert isinstance(rows, list) and len(rows) <= 20
    selected = [i for i, r in enumerate(rows) if r.get('package') == 'com.my.clubunio.core' and r.get('platform') == 'android']
    assert len(selected) == 1
    i = selected[0]
    assert rows[i] == {'package': 'com.my.clubunio.core', 'platform': 'android', 'version': '0.1.0', 'build': 29,
                       'url': 'https://play.google.com/store/apps/details?id=com.my.clubunio.core'}
    after = json.loads(json.dumps(rows)); after[i]['build'] = 32
    text = envfile.read_bytes()
    matches = list(re.finditer(rb'^CLUBUNIO_MOBILE_RELEASES_JSON=([^\r\n]*)(\r?)$', text, re.M))
    assert len(matches) == 1
    match = matches[0]; raw = match.group(1).decode()
    assert raw.startswith("'") and raw.endswith("'") and json.loads(raw[1:-1]) == rows
    plan = {'target': env, 'before': before, 'metadata': meta, 'before_entries': rows, 'after_entries': after,
            'artifact_sha256': '9757d079ea1c4b0fb670b08a31e8c3baa3672cefc1c95544b2a37176b67070b6',
            'source_commit': '9141066f3845a5f452af92afa3f31d11ec5e058b', 'distribution': 'internal-test-only', 'prod_unchanged': True}
    planfile = home / 'plan-private.json'
    if mode == 'plan':
        assert not planfile.exists()
        planfile.write_text(json.dumps(plan, indent=2))
        print(json.dumps({'target': env, 'plan_sha256': sha(planfile), 'before_entries': rows, 'after_entries': after,
                          'only_named_catalog_value_changes': True, 'prod_unchanged': True}))
        return
    assert len(sys.argv) == 4 and not planfile.is_symlink() and sha(planfile) == sys.argv[3]
    assert json.loads(planfile.read_text()) == plan, 'Concurrent configuration/catalog change'
    value = json.dumps(after, separators=(',', ':')); assert "'" not in value
    new_line = ("CLUBUNIO_MOBILE_RELEASES_JSON='" + value + "'").encode() + match.group(2)
    newtext = text[:match.start()] + new_line + text[match.end():]
    assert re.sub(rb'^CLUBUNIO_MOBILE_RELEASES_JSON=[^\r\n]*', b'', newtext, flags=re.M) == re.sub(rb'^CLUBUNIO_MOBILE_RELEASES_JSON=[^\r\n]*', b'', text, flags=re.M)
    backups = home / 'before'
    backups.mkdir(mode=0o700)
    for p in [envfile, cache]:
        shutil.copy2(p, backups / p.name)
    (backups / 'metadata.json').write_text(json.dumps(meta, indent=2))
    ec = envfile.with_name('.env.android32-next'); cc = cache.with_name('.config.android32-next.php')
    assert not ec.exists() and not cc.exists()
    changed = []; expected = {}
    try:
        for source, dest in [(envfile, ec), (cache, cc)]:
            shutil.copy2(source, dest); os.chown(dest, source.stat().st_uid, source.stat().st_gid)
            assert metadata(dest) == metadata(source)
        ec.write_bytes(newtext)
        write = '$c=require $argv[1];$c["clubunio-mobile-releases"]["entries"]=json_decode($argv[3],true,512,JSON_THROW_ON_ERROR);file_put_contents($argv[2],"<?php return ".var_export($c,true).";\n");'
        run([php, '-r', write, str(cache), str(cc), value])
        run([php, '-l', str(cc)])
        compare = '$a=require $argv[1];$b=require $argv[2];unset($a["clubunio-mobile-releases"]["entries"],$b["clubunio-mobile-releases"]["entries"]);exit($a===$b?0:1);'
        run([php, '-r', compare, str(cache), str(cc)])
        assert metadata(ec) == meta[str(envfile)] and metadata(cc) == meta[str(cache)]
        expected = {str(envfile): sha(ec), str(cache): sha(cc)}
        assert all(sha(Path(p)) == v and metadata(Path(p)) == meta[p] for p, v in before.items())
        ec.replace(envfile); changed.append(envfile)
        cc.replace(cache); changed.append(cache)
        check = 'require "vendor/autoload.php";$a=require "bootstrap/app.php";$a->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();echo json_encode(app(App\\ClubUnio\\Services\\MobileReleaseCatalog::class)->publicEntries(),JSON_THROW_ON_ERROR);'
        assert json.loads(run([php, '-r', check], actor=True)) == after
        run(['systemctl', 'reload', 'php8.3-fpm' if env == 'dev' else 'php83rc-fpm'])
        live = json.loads(run(['curl', '--fail', '--silent', '--show-error', '--max-time', '30', origin + '/api/mobile/v1/public/bootstrap']))
        assert live['data']['appReleases'] == after
        assert all(sha(Path(p)) == expected[p] and metadata(Path(p)) == meta[p] for p in before)
        proof = {'target': env, 'before_entries': rows, 'entries': after, 'app_user_bootstrap': True, 'https_bootstrap': 200,
                 'other_cached_values_preserved': True, 'other_env_values_preserved': True, 'owner_mode_acl_preserved': True,
                 'prod_unchanged': True, 'distribution': 'internal-test-only', 'artifact_sha256': plan['artifact_sha256']}
        (home / 'complete.json').write_text(json.dumps(proof, indent=2)); print(json.dumps(proof))
    except BaseException:
        for p in reversed(changed):
            assert sha(p) == expected[str(p)], 'Concurrent rollback change'
            tmp = p.with_name('.' + p.name + '.android32-restore')
            assert not tmp.exists()
            shutil.copy2(backups / p.name, tmp)
            os.chown(tmp, meta[str(p)]['uid'], meta[str(p)]['gid'])
            assert metadata(tmp) == meta[str(p)] and sha(tmp) == before[str(p)]
            tmp.replace(p)
        if changed:
            run(['systemctl', 'reload', 'php8.3-fpm' if env == 'dev' else 'php83rc-fpm'])
        raise
    finally:
        ec.unlink(missing_ok=True); cc.unlink(missing_ok=True)


if __name__ == '__main__':
    main()
