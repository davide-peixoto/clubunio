"""Pinned DEV installation, private config delta, loopback FPM status and rollback-only acceptance."""
import grp
import hashlib
import json
import os
from pathlib import Path
import pwd
import re
import secrets
import shutil
import socket
import subprocess
import tarfile

HOME=Path('/root/clubunio-platform-completion-20261201')
CURRENT=Path('/var/www/svs-laravel/current')
POOL=Path('/etc/php/8.3/fpm/pool.d/svs-laravel.conf')
NGINX=Path('/etc/nginx/conf.d/clubunio-dev-monitoring.conf')

def sha(path):return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None
def run(args,user=None):
    if user:args=['runuser','-u',user,'--']+args
    result=subprocess.run(args,capture_output=True,cwd=CURRENT.resolve())
    if result.returncode:
        with (HOME/'private-errors.log').open('ab') as log:log.write(result.stdout+result.stderr+b'\n')
        raise RuntimeError('DEV command failed: '+Path(args[0]).name)
    return result.stdout
def artisan(command):return run(['php',str(CURRENT.resolve()/'artisan'),command],user='www-data')
def backup(name,path):
    info={'path':str(path),'sha256':sha(path)}
    if path.is_file():
        stat=path.stat();info.update(uid=stat.st_uid,gid=stat.st_gid,mode=stat.st_mode&0o777)
        target=HOME/'before'/name;target.parent.mkdir(parents=True,exist_ok=True)
        if target.exists():assert sha(target)==info['sha256'],'Existing immutable backup differs: '+name
        else:shutil.copy2(path,target)
    return info
def replace(path,data,info):
    temp=path.with_name(path.name+'.completion-next');assert not temp.exists()
    temp.write_bytes(data);os.chown(temp,info.get('uid',0),info.get('gid',0));os.chmod(temp,info.get('mode',0o640));os.replace(temp,path)
def restore(entries):
    for name,info in entries.items():
        path=Path(info['path'])
        if info['sha256'] is None:path.unlink(missing_ok=True)
        else:replace(path,(HOME/'before'/name).read_bytes(),info)
    artisan('view:clear');artisan('view:cache')
    run(['php-fpm8.3','-t']);run(['nginx','-t']);run(['systemctl','reload','php8.3-fpm']);run(['systemctl','reload','nginx']);artisan('up')

def main():
    assert os.geteuid()==0 and socket.gethostname()=='svs-pi-server'
    os.umask(0o077);HOME.mkdir(mode=0o700,exist_ok=True)
    assert not (HOME/'before.json').exists(),'Existing attempt: inspect immutable backup before retry'
    app=CURRENT.resolve();baseline=json.loads((HOME/'baseline.json').read_text());manifest=json.loads((HOME/'manifest.json').read_text())
    assert str(app)==baseline['release'] and not (app/'storage/framework/down').exists()
    for name,digest in {**baseline['files'],**baseline['protected']}.items():assert sha(app/name)==digest,'Native source changed: '+name
    proof=json.loads((HOME/'ddl-applied.json').read_text());assert proof['database']=='clubunio_dev' and proof['migrations']==2 and proof['backup_verified'] is True
    candidate=HOME/'candidate';candidate.mkdir(mode=0o700,exist_ok=True)
    with tarfile.open(HOME/'completion.tar.gz') as archive:
        assert {m.name for m in archive.getmembers()}==set(manifest)
        for member in archive.getmembers():
            assert member.isfile() and not member.name.startswith('/') and '..' not in Path(member.name).parts
            assert member.name.startswith(('app/','bootstrap/','config/','routes/','resources/','public/','lang/','database/clubunio/','tools/'))
            target=candidate/member.name;target.parent.mkdir(parents=True,exist_ok=True)
            if target.exists():assert sha(target)==manifest[member.name],'Existing candidate differs: '+member.name
            else:target.write_bytes(archive.extractfile(member).read())
            assert sha(target)==manifest[member.name]
            if target.suffix=='.php':run(['php','-l',str(target)])
    entries={}
    for name in manifest:
        target=app/name;assert not target.is_symlink();entries['source/'+name]=backup('source/'+name,target)
    env=(app/'.env').resolve();assert env==app/'.env' or str(env).startswith('/var/www/svs-laravel/shared/')
    entries['private/env']=backup('private/env',env)
    entries['private/config']=backup('private/config',app/'bootstrap/cache/config.php')
    entries['private/routes']=backup('private/routes',app/'bootstrap/cache/routes-v7.php')
    entries['private/fpm']=backup('private/fpm',POOL);entries['private/nginx']=backup('private/nginx',NGINX)
    assert entries['private/config']['sha256'] is not None and POOL.is_file() and not NGINX.exists()
    pool=POOL.read_bytes();assert not re.search(rb'^\s*pm\.status_(?:path|listen)\s*=',pool,re.M)
    settings={
        'CLUBUNIO_MONITORING_ENABLED':'true','CLUBUNIO_MONITORING_ENVIRONMENT':'dev','CLUBUNIO_MONITORING_LOCAL_SOURCE':'dev-local',
        'CLUBUNIO_MONITORING_DATABASE':'clubunio_dev','CLUBUNIO_MONITORING_DEV_EXTERNAL_ENABLED':'true',
        'CLUBUNIO_MONITORING_DEV_EXTERNAL_SECRET':secrets.token_hex(32),
        'CLUBUNIO_MONITORING_FPM_STATUS_URL':'http://127.0.0.1:8094/_clubunio_fpm_status?json',
        'CLUBUNIO_PROVISIONING_INSTANCE':'dev','CLUBUNIO_PROVISIONING_PROBES':'true','CLUBUNIO_PROVISIONING_MUTATIONS':'false',
        'CLUBUNIO_PROVISIONING_CNAME_TARGET':'peixoto.cloud',
    }
    before=env.read_bytes()
    assert all((key+'=').encode() not in before for key in settings),'Existing feature key requires reviewed merge'
    (HOME/'new-settings.json').write_text(json.dumps(settings));(HOME/'before.json').write_text(json.dumps(entries,indent=2))
    entered=False
    try:
        artisan('down');entered=True
        for name in sorted(manifest,key=lambda n:(baseline['files'][n] is not None,n)):
            target=app/name
            if not target.parent.exists():
                target.parent.mkdir(parents=True,mode=0o755,exist_ok=True);os.chown(target.parent,pwd.getpwnam('admin').pw_uid,grp.getgrnam('www-data').gr_gid)
            info=entries['source/'+name]
            if info['sha256'] is None:info={**info,'uid':pwd.getpwnam('admin').pw_uid,'gid':grp.getgrnam('www-data').gr_gid,'mode':0o640}
            replace(target,(candidate/name).read_bytes(),info)
        delta=b'\n# ClubUnio platform completion DEV 2026-12-01\n'+''.join(key+'='+value+'\n' for key,value in settings.items()).encode()
        replace(env,before+delta,entries['private/env'])
        cache_builder=r'''<?php
$root=realpath('/var/www/svs-laravel/current');require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$path=$root.'/bootstrap/cache/config.php';$cache=require $path;$before=$cache;
$settings=json_decode(file_get_contents('/root/clubunio-platform-completion-20261201/new-settings.json'),true,flags:JSON_THROW_ON_ERROR);
foreach($settings as $key=>$value)Illuminate\Support\Env::getRepository()->set($key,$value);
foreach(['clubunio-monitoring','clubunio-provisioning','clubunio-platform-ui'] as $name){if(array_key_exists($name,$before))throw new RuntimeException('CONFIG_ALREADY_PRESENT');$cache[$name]=require $root.'/config/'.$name.'.php';}
$other=$cache;unset($other['clubunio-monitoring'],$other['clubunio-provisioning'],$other['clubunio-platform-ui']);if(serialize($before)!==serialize($other))throw new RuntimeException('CONFIG_SCOPE_CHANGED');
if(!$cache['clubunio-monitoring']['enabled'] || !$cache['clubunio-monitoring']['sources']['dev-public']['enabled'] || strlen($cache['clubunio-monitoring']['sources']['dev-public']['secret'])<32 || !$cache['clubunio-provisioning']['probes_enabled'] || $cache['clubunio-provisioning']['mutations_enabled'])throw new RuntimeException('CONFIG_FLAGS_INVALID');
$temporary=$path.'.completion-config-next';file_put_contents($temporary,'<?php return '.var_export($cache,true).';');chmod($temporary,fileperms($path)&0777);chown($temporary,fileowner($path));chgrp($temporary,filegroup($path));rename($temporary,$path);echo "CONFIG_DELTA_OK\n";
'''
        (HOME/'build-config.php').write_text(cache_builder);run(['php',str(HOME/'build-config.php')])
        replace(POOL,pool+b'\npm.status_path = /_clubunio_fpm_status\npm.status_listen = /run/php/svs-laravel-monitor.sock\n',entries['private/fpm'])
        nginx=b'''# DEV-only loopback FPM summary; never routed through the public gateway.
server {
    listen 127.0.0.1:8094;
    server_name localhost;
    location = /_clubunio_fpm_status {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME /_clubunio_fpm_status;
        fastcgi_pass unix:/run/php/svs-laravel-monitor.sock;
    }
    location / { return 404; }
}
'''
        replace(NGINX,nginx,{'uid':0,'gid':0,'mode':0o644})
        run(['php-fpm8.3','-t']);run(['nginx','-t']);artisan('route:cache');artisan('view:cache')
        reports={}
        for name,args in {
            'render':['php',str(app/'tools/owner-platform-render-dev-qa.php'),str(app),'clubunio_dev'],
            'completion':['php',str(app/'tools/owner-platform-completion-dev-qa.php'),str(app),'clubunio_dev'],
            'relations':['php',str(app/'tools/owner-platform-relational-dev-qa.php'),str(app),'clubunio_dev','clubunio'],
        }.items():
            reports[name]=json.loads(run(args,user='www-data'));assert reports[name]['ok'] and reports[name]['rollback']
            (HOME/('qa-'+name+'.json')).write_text(json.dumps(reports[name],indent=2))
        for name,digest in baseline['protected'].items():
            if name not in ['.env','bootstrap/cache/config.php','bootstrap/cache/routes-v7.php']:assert sha(app/name)==digest,'Protected policy changed: '+name
        for name,digest in manifest.items():assert sha(app/name)==digest
        run(['systemctl','reload','php8.3-fpm']);run(['systemctl','reload','nginx']);artisan('up');entered=False
        report={'installed':True,'files':len(manifest),'release':str(app),'migrations':2,'checks':{name:report['checks'] for name,report in reports.items()},'authentication_unchanged':True,'existing_config_values_unchanged':True,'env_existing_bytes_preserved':True,'new_config_keys':list(settings),'loopback_status':True}
        (HOME/'complete.json').write_text(json.dumps(report,indent=2));print(json.dumps(report))
    except BaseException:
        if entered:restore(entries);(HOME/'rollback-complete').touch()
        raise

if __name__=='__main__':main()
