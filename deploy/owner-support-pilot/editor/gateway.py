"""Provision the narrow, encrypted Wiki editor on the DEV Pi only."""
import json
import os
from pathlib import Path
import shutil
import socket
import subprocess
import sys
from cryptography.hazmat.primitives.ciphers.aead import AESGCM

ROOT = Path('/root/clubunio-releases/owner-wiki-editor-20261226')
NETWORK = 'clubunio-kb-pilot_default'
SITES = 'clubunio-kb-pilot_sites'
IMAGE = 'clubunio-kb-pilot:4ddc7dc'
NGINX = Path('/etc/nginx/sites-available/clubunio-erp-dev')
ENTRY = '    location / {\n        proxy_pass http://127.0.0.1:18080;'


def command(*args):
    return subprocess.run(args, check=True, capture_output=True, timeout=180).stdout


def require(condition):
    if not condition:
        raise RuntimeError('Unexpected Pi pilot state')


def backup():
    require(not (ROOT/'wiki.aesgcm').exists() and not (ROOT/'backup.key').exists())
    command('docker', 'volume', 'inspect', SITES)
    dump = command('docker', 'exec', 'clubunio-kb-pilot-db-1', 'sh', '-c',
                   'MYSQL_PWD="$(cat /run/secrets/root_db)" exec mariadb-dump --single-transaction '
                   '-uroot --databases cu_kb_dev cu_kb_stage')
    require(dump.count(b'CREATE TABLE \x60tabWiki Space\x60') == 2)
    key = AESGCM.generate_key(bit_length=256)
    nonce = os.urandom(12)
    cipher = nonce + AESGCM(key).encrypt(nonce, dump, b'wiki-editor')
    (ROOT/'backup.key').write_bytes(key)
    (ROOT/'wiki.aesgcm').write_bytes(cipher)
    stored = (ROOT/'wiki.aesgcm').read_bytes()
    require(AESGCM((ROOT/'backup.key').read_bytes()).decrypt(stored[:12], stored[12:], b'wiki-editor') == dump)
    shutil.copy2(NGINX, ROOT/'nginx.before')
    print('Wiki backup authenticated')


def start(env, resume=False):
    name = 'cu-kb-editor-' + env
    require((ROOT/'wiki.aesgcm').exists())
    folder = Path('/run') / name
    require(not folder.is_symlink())
    if resume:
        container = json.loads(command('docker', 'container', 'inspect', name))[0]
        require(container['Config']['Image'] == IMAGE and container['Name'] == '/' + name
                and container['HostConfig']['NetworkMode'] == NETWORK
                and not container['HostConfig']['PortBindings']
                and 'CU_WIKI_ENV='+env in container['Config']['Env']
                and any(m['Source'] == str(folder) and m['Destination'] == '/run/editor'
                        for m in container['Mounts']))
        if container['State']['Running']:
            require((folder/'app.sock').is_socket())
            print(env, 'editor already running')
            return
        require(container['State']['Status'] == 'exited')
    folder.mkdir(mode=0o750, exist_ok=True)
    os.chown(folder, 1000, 33)
    folder.chmod(0o2750)
    secret = ROOT / (env + '.key')
    require(secret.stat().st_size == 32)
    if resume:
        command('docker', 'start', name)
        print(env, 'editor resumed')
        return
    os.chown(secret, 1000, 0)
    secret.chmod(0o400)
    base = '/home/frappe/frappe-bench/sites'
    mount = Path(json.loads(command('docker','volume','inspect',SITES))[0]['Mountpoint'])
    site = f'kb-{env}.clubunio.invalid'
    require(all((mount / item).is_file() for item in ['apps.txt', 'common_site_config.json', site+'/site_config.json']))
    command('docker','run','--pull','never','--name',name,'-d','--network',NETWORK,
            '--user','1000:33',
            '--entrypoint','env/bin/gunicorn','--cap-drop=ALL','--security-opt','no-new-privileges',
            '--memory','400m','--cpus','0.65','--pids-limit','64','-e','CU_WIKI_ENV='+env,
            '-v',str(secret)+':/run/editor.key:ro',
            '-v',str(folder)+':/run/editor',
            '-v',str(ROOT/'wiki_editor.py')+':/srv/wiki_editor.py:ro',
            '-v',str(mount/'apps.txt')+':'+base+'/apps.txt:ro',
            '-v',str(mount/'common_site_config.json')+':'+base+'/common_site_config.json:ro',
            '-v',str(mount/site)+':'+base+'/'+site+':ro',
            '--tmpfs',base+'/'+site+'/logs:uid=1000,gid=33,mode=0700,size=4m',
            IMAGE,'--pythonpath','/srv','--bind','unix:/run/editor/app.sock','--umask','007',
            '--workers','1','--timeout','12','wiki_editor:application')
    print(env, 'editor started')


def ingress():
    old = (ROOT/'nginx.before').read_text()
    require(old == NGINX.read_text() and old.count(ENTRY) == 1 and 'server_name erp-dev.clubunio.com;' in old)
    locations = ''
    for env in ('dev','stage'):
        sock = '/run/cu-kb-editor-' + env + '/app.sock'
        require(Path(sock).is_socket())
        locations += f'''    location = /clubunio-kb/edit-{env} {{
        if ($request_method != POST) {{ return 403; }}
        client_max_body_size 65536;
        limit_req zone=api_limit burst=4 nodelay;
        client_body_buffer_size 65536;
        proxy_pass_request_headers off;
        proxy_set_header Content-Type application/octet-stream;
        proxy_set_header Content-Length $content_length;
        proxy_set_header Host localhost;
        proxy_read_timeout 8s;
        proxy_pass http://unix:{sock};
    }}
'''
    def install(body):
        tmp = NGINX.with_suffix('.cu-kb-new')
        with tmp.open('x') as f:
            f.write(body)
        shutil.copystat(NGINX, tmp)
        os.replace(tmp, NGINX)
        command('nginx', '-t')
        command('systemctl', 'reload', 'nginx')
    updated = old.replace(ENTRY, locations + ENTRY)
    (ROOT/'nginx.after').write_text(updated)
    try:
        install(updated)
    except Exception:
        if NGINX.read_text() == updated:
            install(old)
        raise
    print('Two encrypted edit endpoints enabled on Pi')


if __name__ == '__main__':
    os.umask(0o077)
    require(Path.cwd() == ROOT and socket.gethostname() == 'svs-pi-server' and os.geteuid() == 0)
    require(json.loads(command('docker','network','inspect',NETWORK))[0]['Internal'])
    if sys.argv[1:] == ['backup']:
        backup()
    elif sys.argv[1:] == ['ingress']:
        ingress()
    elif len(sys.argv) == 3 and sys.argv[1] in ('start','resume') and sys.argv[2] in ('dev','stage'):
        start(sys.argv[2], resume=sys.argv[1] == 'resume')
    else:
        raise ValueError('Expected backup, start/resume [dev|stage] or ingress')
