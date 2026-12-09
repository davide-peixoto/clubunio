"""Install only the reviewed/pinned DEV payload, with exact baseline and rollback."""
import base64,hashlib,json,os,pathlib,shutil,socket,subprocess,sys,time

def main():
    assert os.geteuid()==0 and socket.gethostname()=='svs-pi-server' and len(sys.argv)==3
    source=pathlib.Path(sys.argv[1]);raw=source.read_bytes();assert hashlib.sha256(raw).hexdigest()==sys.argv[2]
    manifest=json.loads(raw);assert manifest['target']=='dev'
    root=pathlib.Path('/var/www/svs-laravel/current').resolve();assert str(root)==manifest['root']
    assert set(manifest['files'])==set(manifest['before']) and 1<=len(manifest['files'])<=25
    def digest(p):return hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None
    for name,sha in manifest['protected'].items():assert digest(root/name)==sha,'Protected source changed'
    for name,sha in manifest['before'].items():
        p=pathlib.Path(name);assert not p.is_absolute() and '..' not in p.parts and p.parts[0] in ['app','resources','public','lang','tools','routes']
        assert not (root/p).is_symlink() and (root/p).resolve().is_relative_to(root)
        assert digest(root/p)==sha,'Concurrent source change: '+name
    backup=pathlib.Path('/root/clubhouse-signage-dev-'+str(time.time_ns()));backup.mkdir(mode=0o700)
    shutil.copy2(source,backup/'source.json');stat=(root/'bootstrap/cache/config.php').stat();changed=[]
    def run(args):
        result=subprocess.run(args,cwd=root,capture_output=True)
        if result.stderr:
            with (backup/'private-stderr.log').open('ab') as log:log.write(result.stderr)
        if result.returncode:
            (backup/'private-error.log').write_bytes(result.stdout+result.stderr)
            raise RuntimeError('DEV install check failed: '+args[-1])
        return result.stdout.decode().strip()
    php=['runuser','-u','www-data','--','php']
    try:
        for name,data in manifest['files'].items():
            dest=root/name;saved=backup/'files'/name
            if dest.exists():saved.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(dest,saved)
            dest.parent.mkdir(parents=True,exist_ok=True);prior=dest.stat() if dest.exists() else stat
            tmp=dest.with_name(dest.name+'.signage-next');tmp.write_bytes(base64.b64decode(data));os.chmod(tmp,0o644);os.chown(tmp,prior.st_uid,prior.st_gid)
            if name.endswith('.php'):run(['php','-l',str(tmp)])
            os.replace(tmp,dest);changed.append(name)
        run(php+['artisan','route:cache'])
        run(php+['artisan','view:cache'])
        qa=run(php+['tools/clubhouse-signage-native-qa.php','dev']);assert json.loads(qa)['rollback'] is True
        if 'tools/clubhouse-menu-image-native-qa.php' in manifest['files']:
            image_qa=run(php+['tools/clubhouse-menu-image-native-qa.php']);(backup/'image-qa-output-private.log').write_text(image_qa);assert json.loads(image_qa)['rollback'] is True
            (backup/'image-qa.json').write_text(image_qa)
        for name,sha in manifest['protected'].items():assert digest(root/name)==sha
        run(['systemctl','reload','php8.3-fpm'])
    except Exception:
        for name in reversed(changed):
            dest=root/name;saved=backup/'files'/name
            if saved.exists():shutil.copy2(saved,dest)
            else:dest.unlink()
        run(php+['artisan','route:cache']);run(php+['artisan','view:cache']);run(['systemctl','reload','php8.3-fpm']);raise
    (backup/'result.json').write_text(json.dumps({'qa':json.loads(qa),'revision':manifest['revision'],'files':len(changed)}))
    print(json.dumps({'backup':str(backup),'qa':json.loads(qa),'files':len(changed),'configuration_unchanged':True}))
if __name__=='__main__':main()
