"""Route only the fixed public binding challenge through the existing DEV front controller."""
import hashlib
import json
import os
from pathlib import Path
import socket
import subprocess

HOME=Path('/root/clubunio-platform-completion-20261201')
TARGET=Path('/etc/nginx/sites-available/svs-laravel')

def run(args):
    result=subprocess.run(args,capture_output=True)
    if result.returncode:
        (HOME/'private-binding-nginx-error.log').write_bytes(result.stdout+result.stderr)
        raise RuntimeError('DEV binding route verification failed')

def main():
    assert os.geteuid()==0 and socket.gethostname()=='svs-pi-server'
    os.umask(0o077);assert not (HOME/'binding-nginx.json').exists()
    assert not TARGET.is_symlink() and TARGET.is_file()
    before=TARGET.read_bytes();stat=TARGET.stat()
    anchor=b'location = /.well-known/apple-app-site-association {'
    assert before.count(anchor)==1 and b'location ^~ /.well-known/clubunio-binding/' not in before
    insertion=b'''# Fixed read-only application proof; all other dot paths remain denied.
location ^~ /.well-known/clubunio-binding/ {
    rewrite ^ /index.php last;
}

'''
    after=before.replace(anchor,insertion+anchor)
    (HOME/'binding-nginx-before.conf').write_bytes(before)
    def replace(data):
        temp=TARGET.with_name(TARGET.name+'.binding-next');assert not temp.exists()
        temp.write_bytes(data);os.chown(temp,stat.st_uid,stat.st_gid);os.chmod(temp,stat.st_mode&0o777);os.replace(temp,TARGET)
    replace(after)
    try:run(['nginx','-t']);run(['systemctl','reload','nginx'])
    except BaseException:replace(before);run(['nginx','-t']);run(['systemctl','reload','nginx']);raise
    report={'enabled':True,'host':'svs-pi-server','path_prefix':'/.well-known/clubunio-binding/','other_dotpaths_unchanged':True,'before_sha256':hashlib.sha256(before).hexdigest(),'after_sha256':hashlib.sha256(after).hexdigest()}
    (HOME/'binding-nginx.json').write_text(json.dumps(report,indent=2));print(json.dumps(report))

if __name__=='__main__':main()
