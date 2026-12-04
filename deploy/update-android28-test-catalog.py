"""Announce verified internal Android28 availability on DEV/Stage only."""
import hashlib, json, os, pathlib, re, shutil, subprocess, sys, time

def main():
    env = sys.argv[1]; assert os.geteuid() == 0 and env in ['dev', 'stage']
    dev = env == 'dev'
    root = pathlib.Path('/var/www/svs-laravel/current').resolve() if dev else pathlib.Path('/home/runcloud/webapps/ClubUnioStage')
    php = '/usr/bin/php' if dev else '/RunCloud/Packages/php83rc/bin/php'
    user = 'www-data' if dev else 'clubunio-stage'
    origin = 'https://dev.clubunio.ch' if dev else 'https://stage.clubunio.com'
    os.umask(0o077)
    home = pathlib.Path('/root/clubunio-releases/android28-catalog-' + env + '-' + str(time.time_ns())); home.mkdir(mode=0o700)
    def sha(p): return hashlib.sha256(p.read_bytes()).hexdigest()
    def run(args, actor=False):
        r = subprocess.run((['runuser', '-u', user, '--'] if actor else []) + args, cwd=root, capture_output=True)
        if r.returncode:
            (home/'private-error.log').write_bytes(r.stdout+r.stderr)
            raise RuntimeError('Catalog check failed; private diagnostic retained at ' + str(home))
        return r.stdout
    envfile = root/'.env'; cache = root/'bootstrap/cache/config.php'
    before = {p: sha(p) for p in [envfile, cache]}
    rows = json.loads(run([php, '-r', '$c=require $argv[1]; echo json_encode($c["clubunio-mobile-releases"]["entries"]);', str(cache)]))
    selected = [r for r in rows if r['package'] == 'com.my.clubunio.core' and r['platform'] == 'android']
    assert len(selected) == 1 and selected[0]['build'] == 27 and selected[0]['version'] == '0.1.0'
    selected[0]['build'] = 28
    value = json.dumps(rows, separators=(',', ':')); assert "'" not in value
    text = envfile.read_bytes(); pattern = rb'^CLUBUNIO_MOBILE_RELEASES_JSON=.*$'
    assert len(re.findall(pattern, text, re.M)) == 1
    newtext = re.sub(pattern, ("CLUBUNIO_MOBILE_RELEASES_JSON='"+value+"'").encode(), text, flags=re.M)
    for p in before: shutil.copy2(p, home/p.name)
    ec = envfile.with_name('.env.android28-next'); cc = cache.with_name('.config.android28-next.php')
    assert not ec.exists() and not cc.exists()
    shutil.copy2(envfile, ec); ec.write_bytes(newtext); os.chown(ec, envfile.stat().st_uid, envfile.stat().st_gid)
    shutil.copy2(cache, cc)
    code = '$c=require $argv[1];$c["clubunio-mobile-releases"]["entries"]=json_decode($argv[3],true,512,JSON_THROW_ON_ERROR);file_put_contents($argv[2],"<?php return ".var_export($c,true).";\n");'
    run([php, '-r', code, str(cache), str(cc), value]); os.chown(cc, cache.stat().st_uid, cache.stat().st_gid)
    compare = '$a=require $argv[1];$b=require $argv[2];unset($a["clubunio-mobile-releases"]["entries"],$b["clubunio-mobile-releases"]["entries"]);exit($a===$b?0:1);'
    run([php, '-r', compare, str(cache), str(cc)])
    expected = {envfile: sha(ec), cache: sha(cc)}; changed = []
    try:
        assert all(sha(p) == h for p, h in before.items()), 'Concurrent configuration change'
        ec.replace(envfile); changed.append(envfile); cc.replace(cache); changed.append(cache)
        check = 'require "vendor/autoload.php";$a=require "bootstrap/app.php";$a->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();$r=app(App\\ClubUnio\\Services\\MobileReleaseCatalog::class)->publicEntries();echo json_encode($r);'
        assert json.loads(run([php, '-r', check], True)) == rows
        run(['systemctl', 'reload', 'php8.3-fpm' if dev else 'php83rc-fpm'])
        live = json.loads(run(['curl', '--fail', '--silent', origin+'/api/mobile/v1/public/bootstrap']))
        assert live['data']['appReleases'] == rows
        result = {'target':env,'entries':rows,'app_user_bootstrap':True,'https_bootstrap':200,'other_cached_values_preserved':True,'backup':str(home)}
        (home/'complete.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
    except BaseException:
        for p in reversed(changed):
            assert sha(p) == expected[p], 'Concurrent rollback change'
            shutil.copy2(home/p.name, p)
        run(['systemctl', 'reload', 'php8.3-fpm' if dev else 'php83rc-fpm']);raise

if __name__ == '__main__': main()
