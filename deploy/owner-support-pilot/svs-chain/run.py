"""From project root. Never send local credentials, only the versioned scripts."""
import json
from pathlib import Path
import shlex
import subprocess
import sys

home = Path(__file__).resolve().parent
env, action = sys.argv[1:]
if env not in ('dev', 'stage'):
    raise ValueError('Unexpected environment')
dev = env == 'dev'
pi = 'admin@svs-pi-server'
host = pi if dev else 'root@vps.clubunio.com'
if action in ('rehearse','reply','inspect'):
    host = pi
    script = (home/'answer.py').read_text(encoding='utf8')
    data = json.dumps([(home.parent/'rights.py').read_text(encoding='utf8'), env, action]).encode()
    cmd = 'sudo -n docker exec -i clubunio-erp-dev-backend-1 env/bin/python -c ' + shlex.quote(script)
elif action in ('check','start','sync','verify'):
    cmd = ('cd /var/www/svs-laravel/current && sudo -n -u www-data /usr/bin/php' if dev else
           'cd /home/runcloud/webapps/ClubUnioStage && runuser -u clubunio-stage -- /RunCloud/Packages/php83rc/bin/php')
    cmd += ' -- ' + env + ' ' + action
    data = (home/'club.php').read_bytes()
else:
    raise ValueError('Unexpected action')

sys.exit(subprocess.run(['ssh','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes',host,cmd],
                        input=data,timeout=180).returncode)
