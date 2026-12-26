"""Run from ClubUnio. Keys pass through SSH stdin, never command arguments."""
import json
from pathlib import Path
import shlex
import subprocess
import sys

HOME = Path(__file__).resolve().parent
ROOT = '/root/clubunio-releases/owner-wiki-editor-20261226'
PI = 'admin@svs-pi-server'
VPS = 'root@vps.clubunio.com'


def ssh(host, command, data=b''):
    return subprocess.run(['ssh','-o','StrictHostKeyChecking=yes','-o','BatchMode=yes',host,
                           ('sudo -n ' if host == PI else '')+'bash -c '+shlex.quote('set -eu; umask 077; '+command)],
                          input=data, stdout=subprocess.PIPE, check=True, timeout=240).stdout


def upload(names):
    for name in names:
        ssh(PI, f'install -m 700 -d {ROOT}; cd {ROOT}; set -C; '
                f'if test -f {name}; then cmp -s - {name}; else cat > {name}; chmod 644 {name}; fi',
            (HOME/name).read_bytes())


def provision(env, mode):
    if env not in ('dev','stage') or mode not in ('rehearse','apply','verify','probe','https'):
        raise ValueError('DEV/Stage only')
    dev = env == 'dev'
    host = PI if dev else VPS
    root = '/var/www/svs-laravel/current' if dev else '/home/runcloud/webapps/ClubUnioStage'
    user = 'www-data' if dev else 'clubunio-stage'
    php = '/usr/bin/php' if dev else '/RunCloud/Packages/php83rc/bin/php'
    filename = f'storage/app/private/owner-wiki-editor-{env}.key'
    if mode == 'https':
        print(ssh(host, f'cd {root}; runuser -u {user} -- {php} -- {env}',(HOME/'https.php').read_bytes()).decode().strip())
        return
    if mode == 'rehearse':
        key = ssh(PI, f'cd {ROOT}; if ! test -f {env}.key; then openssl rand 32 > {env}.key; fi; cat {env}.key')
        if len(key) != 32:
            raise RuntimeError('Invalid key')
        ssh(host, f'cd {root}; if test -e {filename}; then cmp -s - {filename}; else '
                  f'set -C; cat > {filename}; chown {user} {filename}; chmod 400 {filename}; fi',key)
    editors = ssh(host, f'cd {root}; runuser -u {user} -- {php} -- {env}',(HOME/'identities.php').read_bytes())
    if not isinstance(json.loads(editors),list):
        raise RuntimeError('No editor bindings')
    if mode == 'probe':
        code = (HOME/'probe.py').read_text(encoding='utf-8')
        print(ssh(PI, 'docker exec -i cu-kb-editor-'+env+' env/bin/python -c '+shlex.quote(code), editors).decode().strip())
        return
    code = (HOME/'wiki_editor.py').read_text(encoding='utf-8')+'\n'+(HOME/'roles.py').read_text(encoding='utf-8').replace(
        'from wiki_editor import *','')
    output = ssh(PI, 'docker exec -i clubunio-kb-pilot-wiki-1 env/bin/python -c '
                 +shlex.quote(code)+f' {env} {mode}', editors)
    print(output.decode().strip())


if __name__ == '__main__':
    if sys.argv[1:] == ['backup']:
        upload(['wiki_editor.py','gateway.py'])
        print(ssh(PI,f'cd {ROOT}; python3 gateway.py backup').decode().strip())
    else:
        provision(*sys.argv[1:])
