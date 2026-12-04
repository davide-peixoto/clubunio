"""Pinned DEV/Stage owner-support runtime, using ERPNext Pi only."""
import base64, hashlib, json, os, pwd, re, shutil, socket, subprocess, sys, time
from pathlib import Path

def main():
    env=sys.argv[1];assert os.geteuid()==0 and env in ['dev','stage']
    dev=env=='dev';root=Path('/var/www/svs-laravel/current').resolve()if dev else Path('/home/runcloud/webapps/ClubUnioStage')
    assert (socket.gethostname()=='svs-pi-server'and str(root).startswith('/var/www/svs-laravel/releases/'))if dev else socket.getfqdn()=='vps.clubunio.com'
    php='/usr/bin/php'if dev else'/RunCloud/Packages/php83rc/bin/php';user='www-data'if dev else'clubunio-stage'
    source=Path('/root/clubunio-releases/owner-support-test-'+env+'-20261204');m=json.loads((source/'payload.json').read_text());assert m['target']==env
    credentials=json.loads((source/'credentials.json').read_text());assert credentials['support_only']and not credentials['financial_permissions']
    proof=json.loads((source/'copy-proof.json').read_text());assert proof['native_checks']>=15 and proof['rolled_back']
    os.umask(0o077);home=source/('apply-'+str(time.time_ns()));home.mkdir(mode=0o700)
    def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()if p.is_file()else None
    def run(args,actor=False,data=None):
        p=subprocess.run((['runuser','-u',user,'--']if actor else[])+args,cwd=root,input=data,capture_output=True,timeout=240)
        if p.returncode:(home/'private-error.log').write_bytes(p.stdout+p.stderr);raise RuntimeError('DEV/Stage owner check failed; private log '+str(home))
        return p.stdout
    files={n:base64.b64decode(b)for n,b in m['files'].items()};assert len(files)==20
    removed=m['removed'];assert removed==['app/ClubUnio/Services/ZammadSupport.php','resources/views/clubunio/support/zammad-handoff.blade.php']
    protected=['.env','.env.postgresql.local','bootstrap/cache/config.php','bootstrap/cache/routes-v7.php','composer.lock']
    prod=Path('/home/runcloud/webapps/ClubUnioProd');prod_before={n:sha(prod/n)for n in list(m['before'])+protected}if not dev else{}
    unchanged={n:sha(root/n)for n in ['.env.postgresql.local','composer.lock']}
    names=list(m['before'])+['.env','bootstrap/cache/config.php','bootstrap/cache/routes-v7.php'];metadata={};installed=[];after={}
    native_before={name:sha(root/name)for name in names}
    for name in names:
        p=root/name;assert not p.is_symlink()
        if name in m['before']:assert sha(p)==m['before'][name],'Concurrent source change: '+name
        if p.exists():
            st=p.stat();metadata[name]=[st.st_uid,st.st_gid,st.st_mode&0o7777];b=home/'before'/name;b.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(p,b)
        else:metadata[name]=None
    for name,b in files.items():
        if name.endswith('.php'):
            candidate=home/'lint.php';candidate.write_bytes(b);run([php,'-l',str(candidate)])
    values={'enabled':True,'origin':'https://erp-dev.clubunio.com','namespace':'clubunio-'+env,'api_key':credentials['api_key'],'api_secret':credentials['api_secret'],'customer_group':'Commercial','territory':'Switzerland','timezone':'Europe/Zurich','platform_origin':'https://dev.clubunio.ch'if dev else'https://stage.clubunio.com'}
    assert values['origin']=='https://erp-dev.clubunio.com'and values['namespace']in ['clubunio-dev','clubunio-stage']
    envtext=(root/'.env').read_text();envvalues={'CLUBUNIO_OWNER_ERPNEXT_'+k.upper():('true'if v is True else v)for k,v in values.items()if k!='platform_origin'};envvalues['CLUBUNIO_OWNER_PLATFORM_ORIGIN']=values['platform_origin']
    for key,value in envvalues.items():
        assert re.fullmatch(r'[A-Za-z0-9:/.@_-]+',value)
        line=key+'='+value;envtext=re.sub('^'+key+'=.*$',line,envtext,flags=re.M)if re.search('^'+key+'=',envtext,re.M)else envtext.rstrip()+'\n'+line+'\n'
    envtext=re.sub(r'^CLUBUNIO_(?:SUPPORT_)?ZAMMAD_[^\n]*\n?','',envtext,flags=re.M)
    candidate=home/'config-candidate.php'
    code='$a=require $argv[1];$a["clubunio-owner-erpnext"]=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);unset($a["clubunio-support"]["zammad"]);file_put_contents($argv[2],"<?php return ".var_export($a,true).";\n");'
    run([php,'-r',code,str(root/'bootstrap/cache/config.php'),str(candidate)],data=json.dumps(values).encode())
    compare='$a=require $argv[1];$b=require $argv[2];unset($a["clubunio-owner-erpnext"],$b["clubunio-owner-erpnext"],$a["clubunio-support"]["zammad"],$b["clubunio-support"]["zammad"]);exit($a===$b?0:1);'
    run([php,'-r',compare,str(root/'bootstrap/cache/config.php'),str(candidate)])
    def replace(name,b):
        p=root/name;tmp=p.with_name('.'+p.name+'.owner-test-next');assert not tmp.exists()
        assert sha(p)==native_before[name],'Concurrent source/configuration change: '+name
        p.parent.mkdir(parents=True,exist_ok=True)
        if p.exists():shutil.copy2(p,tmp);os.chown(tmp,*metadata[name][:2])
        tmp.write_bytes(b)
        if metadata[name]is None:
            os.chown(tmp,0,pwd.getpwnam(user).pw_gid);tmp.chmod(0o640)
            if not dev:run(['setfacl','-m','u:'+user+':r--',str(tmp)])
        if p.exists()and'system.posix_acl_access'in os.listxattr(p):assert os.getxattr(p,'system.posix_acl_access')==os.getxattr(tmp,'system.posix_acl_access')
        tmp.replace(p);installed.append(name);after[name]=sha(p);run(['test','-r',str(p)],True)
    timer='clubunio-'+env+'-owner-erpnext';units=[]
    try:
        for name,b in files.items():replace(name,b)
        for name in removed:
            assert sha(root/name)==native_before[name],'Concurrent obsolete-source change'
            if(root/name).exists():(root/name).unlink();installed.append(name);after[name]=None
        replace('.env',envtext.encode());replace('bootstrap/cache/config.php',candidate.read_bytes())
        assert sha(root/'bootstrap/cache/routes-v7.php')==native_before['bootstrap/cache/routes-v7.php'],'Concurrent route cache change'
        run([php,'artisan','route:cache'],True);after['bootstrap/cache/routes-v7.php']=sha(root/'bootstrap/cache/routes-v7.php');installed.append('bootstrap/cache/routes-v7.php')
        run([php,'artisan','view:clear'],True)
        assert b'clubunio:owner-erpnext-sync'in run([php,'artisan','list','--raw'],True)
        qa=json.loads(run([php,str(source/'qa.php'),str(root),str(source),'clubunio_'+env]));assert qa['native_checks']>=15 and qa['rolled_back']
        live=(source/'live-check.php').read_bytes();api=json.loads(run([php],True,live));assert api['api_read_checks']==4 and api['origin']=='https://erp-dev.clubunio.com'and api['namespace']=='clubunio-'+env
        assert all(n==0 for n in api['tables'].values()),'No historical support/customer export is authorized'
        service=f'''[Unit]
Description=ClubUnio {env} owner support to ERPNext Pi
After=network-online.target
[Service]
Type=oneshot
User={user}
WorkingDirectory={root}
ExecStart={php} {root}/artisan clubunio:owner-erpnext-sync --limit=10
TimeoutStartSec=280
UMask=0077
NoNewPrivileges=true
PrivateTmp=true
ProtectSystem=strict
ProtectHome=read-only
ReadWritePaths={root}/storage
'''
        tick='[Unit]\nDescription=Poll explicit test owner escalations\n[Timer]\nOnBootSec=90\nOnUnitActiveSec=60\nRandomizedDelaySec=5\n[Install]\nWantedBy=timers.target\n'
        for suffix,b in [('service',service),('timer',tick)]:
            p=Path('/etc/systemd/system/'+timer+'.'+suffix);assert not p.exists();p.write_text(b);p.chmod(0o644);units.append(p)
        run(['systemctl','daemon-reload']);run(['systemctl','enable','--now',timer+'.timer']);run(['systemctl','start',timer+'.service'])
        assert run(['systemctl','show',timer+'.service','--property=Result','--value']).strip()==b'success'
        run(['systemctl','reload','php8.3-fpm'if dev else'php83rc-fpm'])
        run(['curl','--fail','--silent','--output','/dev/null',values['platform_origin']+'/up'])
        assert all(sha(root/n)==v for n,v in unchanged.items())
        assert all(sha(prod/n)==v for n,v in prod_before.items()),'Concurrent PROD change detected'
        result={'target':env,'runtime_files':len(files),'removed_obsolete_files':len(removed),'native_checks':qa['native_checks'],'api':api,'other_cached_values_preserved':True,'prod_files_unchanged':True if not dev else None,'worker_active':True,'health':200,'backup':str(home),'database_writes_by_qa':0}
        (home/'complete.json').write_text(json.dumps(result,indent=2));(source/'complete.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
    except BaseException:
        if units:subprocess.run(['systemctl','disable','--now',timer+'.timer'],capture_output=True)
        for p in units:p.unlink()
        if units:run(['systemctl','daemon-reload'])
        for name in reversed(list(dict.fromkeys(installed))):
            p=root/name;assert sha(p)==after[name],'Concurrent rollback change'
            if metadata[name]is None:
                if p.exists():p.unlink()
            else:shutil.copy2(home/'before'/name,p);os.chown(p,*metadata[name][:2]);os.chmod(p,metadata[name][2])
        run(['systemctl','reload','php8.3-fpm'if dev else'php83rc-fpm']);raise

if __name__=='__main__':main()
