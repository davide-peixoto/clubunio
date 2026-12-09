"""Add only the fictional DEV tenant to the existing representative feature allowlist."""
import hashlib,json,os,re,shutil,socket,subprocess,sys
from pathlib import Path

def main():
    assert os.geteuid()==0 and socket.gethostname()=='svs-pi-server' and sys.argv[1:] in [['--inspect'],['--apply']]
    root=Path('/var/www/svs-laravel/current').resolve();env=root/'.env';cache=root/'bootstrap/cache/config.php'
    assert root.is_dir() and env.is_file() and cache.is_file() and not env.is_symlink() and not cache.is_symlink()
    php=r'''$c=require $argv[1];$before=$c['clubunio-representatives'];if(($before['enabled']??null)!==true)exit(2);$ids=$before['tenant_ids'];$c['clubunio-representatives']['tenant_ids']=[];$other=hash('sha256',serialize($c));echo json_encode(['ids'=>$ids,'other'=>$other]);'''
    def run(args):
        p=subprocess.run(args,capture_output=True)
        if p.returncode:raise RuntimeError('Scoped DEV configuration check failed')
        return p.stdout
    before=json.loads(run(['/usr/bin/php','-r',php,str(cache)]));ids=before['ids'];assert isinstance(ids,list) and all(isinstance(i,int) and i>0 for i in ids)
    if 19490 in ids:print(json.dumps({'target':'dev','tenant_id':19490,'changed':False}));return
    data=env.read_bytes();pattern=rb'^CLUBUNIO_REPRESENTATIVES_TENANT_IDS=[^\r\n]*'
    assert len(re.findall(pattern,data,re.M))==1
    parsed=r'''require $argv[1].'/vendor/autoload.php';$e=Dotenv\Dotenv::parse(file_get_contents($argv[1].'/.env'));echo json_encode(array_values(array_filter(array_map('intval',explode(',',$e['CLUBUNIO_REPRESENTATIVES_TENANT_IDS']??'')))));'''
    assert json.loads(run(['/usr/bin/php','-r',parsed,str(root)]))==ids
    if sys.argv[1]=='--inspect':print(json.dumps({'target':'dev','tenant_id':19490,'ready':True,'existing_tenants_preserved':True}));return
    os.umask(0o077);home=Path('/root/clubunio-releases/admission-demo-representatives-20261203');home.mkdir(mode=0o700)
    originals={};newids=ids+[19490]
    for name,path in [('environment',env),('configuration',cache)]:
        st=path.stat();saved=home/name;shutil.copy2(path,saved);originals[name]=(path,saved,st.st_uid,st.st_gid)
    temp=cache.with_name('.config.admission-demo-next.php');assert not temp.exists();shutil.copy2(cache,temp);os.chown(temp,cache.stat().st_uid,cache.stat().st_gid)
    generate=r'''$c=require $argv[1];$c['clubunio-representatives']['tenant_ids'][]=19490;file_put_contents($argv[2],'<?php return '.var_export($c,true).';'.PHP_EOL,LOCK_EX);'''
    try:
        run(['/usr/bin/php','-r',generate,str(cache),str(temp)])
        check=json.loads(run(['/usr/bin/php','-r',php,str(temp)]));assert check=={'ids':newids,'other':before['other']}
        replacement=('CLUBUNIO_REPRESENTATIVES_TENANT_IDS='+','.join(map(str,newids))).encode()
        changed=re.sub(pattern,replacement,data,flags=re.M)
        assert re.sub(pattern,b'ALLOWLIST',changed,flags=re.M)==re.sub(pattern,b'ALLOWLIST',data,flags=re.M)
        etemp=env.with_name('.env.admission-demo-next');assert not etemp.exists();shutil.copy2(env,etemp);os.chown(etemp,env.stat().st_uid,env.stat().st_gid);etemp.write_bytes(changed)
        os.replace(etemp,env);os.replace(temp,cache)
        assert json.loads(run(['/usr/bin/php','-r',php,str(cache)]))==check
        run(['systemctl','reload','php8.3-fpm'])
        result={'target':'dev','tenant_id':19490,'changed':True,'existing_tenants_preserved':True,'other_configuration_preserved':True,'backup':str(home)}
        (home/'complete.json').write_text(json.dumps(result));print(json.dumps(result))
    except BaseException:
        for path,saved,uid,gid in originals.values():shutil.copy2(saved,path);os.chown(path,uid,gid)
        run(['systemctl','reload','php8.3-fpm']);raise

if __name__=='__main__':main()
