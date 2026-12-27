"""Run from ClubUnio. Keys pass through SSH stdin, never command arguments."""
import json
from pathlib import Path
import shlex
import subprocess
import sys

HOME = Path(__file__).resolve().parent
ROOT = '/root/clubunio-releases/owner-support-access-20261226'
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
    if env not in ('dev','stage') or mode not in ('rehearse','apply','verify'):
        raise ValueError('DEV/Stage only')
    dev = env == 'dev'
    host = PI if dev else VPS
    root = '/var/www/svs-laravel/current' if dev else '/home/runcloud/webapps/ClubUnioStage'
    user = 'www-data' if dev else 'clubunio-stage'
    php = '/usr/bin/php' if dev else '/RunCloud/Packages/php83rc/bin/php'
    filename = f'storage/app/private/owner-wiki-{env}.key'
    if mode == 'rehearse':
        key = ssh(PI, f'cd {ROOT}; if ! test -f {env}.key; then openssl rand 32 > {env}.key; fi; cat {env}.key')
        if len(key) != 32:
            raise RuntimeError('Invalid key')
        ssh(host, f'cd {root}; if test -e {filename}; then cmp -s - {filename}; else '
                  f'set -C; cat > {filename}; chown {user} {filename}; chmod 400 {filename}; fi',key)
    readers = ssh(host, f'cd {root}; runuser -u {user} -- {php} -- {env}',(HOME/'wiki-identities.php').read_bytes())
    if not isinstance(json.loads(readers),list):
        raise RuntimeError('No reader bindings')
    code = (HOME/'wiki_reader.py').read_text()+'\n'+(HOME/'wiki_roles.py').read_text().replace(
        'from wiki_reader import ARTICLES, ROLE, connect, frappe, read_pages, require, username','')
    output = ssh(PI, 'docker exec -i clubunio-kb-pilot-wiki-1 env/bin/python -c '
                 +shlex.quote(code)+f' {env} {mode}', readers)
    print(output.decode().strip())


if __name__ == '__main__':
    if sys.argv[1:] == ['backup']:
        upload(['wiki_reader.py','wiki-gateway.py'])
        print(ssh(PI,f'cd {ROOT}; python3 wiki-gateway.py backup').decode().strip())
    else:
        provision(*sys.argv[1:])
