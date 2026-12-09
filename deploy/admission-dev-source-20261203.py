"""DEV-only hash-bound delta, native service QA, protected runtime and source rollback."""
import base64,hashlib,json,os,pwd,shutil,socket,subprocess,sys,time
from pathlib import Path

def main():
    assert os.geteuid()==0 and socket.gethostname()=='svs-pi-server' and len(sys.argv)==3
    payload,pin=sys.argv[1:];payload=Path(payload);assert hashlib.sha256(payload.read_bytes()).hexdigest()==pin
    m=json.loads(payload.read_text());root=Path('/var/www/svs-laravel/current').resolve();assert m['target']=='dev' and m['root']==str(root)
    files={n:base64.b64decode(b) for n,b in m['files'].items()};assert 30<=len(files)<=60 and set(files)==set(m['before'])
    os.umask(0o077);home=Path('/root/clubunio-releases/admission-dev-source-'+str(time.time_ns()));home.mkdir(parents=True,mode=0o700)
    def digest(p):return hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None
    def run(args,actor=False):
        if actor:args=['runuser','-u','www-data','--']+args
        result=subprocess.run(args,cwd=root,capture_output=True)
        if result.returncode:
            (home/'private-error.log').write_bytes(result.stdout+result.stderr);raise RuntimeError('Admission source check failed: '+Path(args[0]).name)
        return result.stdout
    protected={n:digest(root/n) for n in ['.env','.env.postgresql.local','bootstrap/cache/config.php','composer.lock']}
    installed=[];metadata={}
    for name,data in files.items():
        relative=Path(name);dest=root/relative
        assert not relative.is_absolute() and '..' not in relative.parts and relative.parts[0] in ['app','database','lang','resources','routes','tools','public']
        assert not dest.is_symlink() and dest.resolve().is_relative_to(root) and digest(dest)==m['before'][name], 'Concurrent source change: '+name
        if dest.exists():
            st=dest.stat();metadata[name]=[st.st_uid,st.st_gid,st.st_mode&0o7777];saved=home/'files'/name;saved.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(dest,saved)
        else:metadata[name]=None
        lint=home/('lint-'+str(len(metadata))+'.php');lint.write_bytes(data)
        if name.endswith('.php'):run(['/usr/bin/php','-l',str(lint)])
    (home/'manifest.json').write_text(json.dumps(m))
    try:
        for name,data in files.items():
            dest=root/name;dest.parent.mkdir(parents=True,exist_ok=True);temporary=dest.with_name('.'+dest.name+'.admission-next');assert not temporary.exists()
            if metadata[name]:shutil.copy2(dest,temporary)
            temporary.write_bytes(data)
            if metadata[name]:os.chown(temporary,*metadata[name][:2]);os.chmod(temporary,metadata[name][2])
            else:os.chmod(temporary,0o640);os.chown(temporary,0,pwd.getpwnam('www-data').pw_gid)
            os.utime(temporary,None);os.replace(temporary,dest);installed.append(name)
        run(['/usr/bin/php','artisan','route:cache'],True);run(['/usr/bin/php','artisan','view:cache'],True)
        qa=json.loads(run(['/usr/bin/php','tools/admission-native-qa.php',str(root),'dev'],True));assert not qa['failed'] and qa['rollback']
        assert all(digest(root/n)==sha for n,sha in protected.items())
        run(['systemctl','reload','php8.3-fpm'])
        receipt={'target':'dev','files':len(files),'backup':str(home),'protected_unchanged':True,'qa':qa}
        (home/'installed.json').write_text(json.dumps(receipt));print(json.dumps(receipt))
    except BaseException:
        for name in reversed(installed):
            dest=root/name;assert digest(dest)==hashlib.sha256(files[name]).hexdigest(), 'Concurrent rollback conflict'
            if metadata[name]:shutil.copy2(home/'files'/name,dest);os.chown(dest,*metadata[name][:2]);os.chmod(dest,metadata[name][2])
            else:dest.unlink()
        run(['/usr/bin/php','artisan','route:cache'],True);run(['/usr/bin/php','artisan','view:cache'],True);run(['systemctl','reload','php8.3-fpm'])
        (home/'rolled-back.json').write_text(json.dumps({'target':'dev','rolled_back':True}));raise

if __name__=='__main__':main()
