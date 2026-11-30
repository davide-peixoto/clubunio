"""Install only the explicitly reviewed DEV/Stage module worker, never global queues."""
import argparse
import os
import pathlib
import subprocess

parser = argparse.ArgumentParser()
parser.add_argument('instance', choices=['dev', 'stage'])
parser.add_argument('--app', required=True, type=pathlib.Path)
parser.add_argument('--templates', required=True, type=pathlib.Path)
a = parser.parse_args()
if os.name != 'posix' or os.geteuid() != 0:
    raise SystemExit('Root on the reviewed Linux instance required')
expected = pathlib.Path('/var/www/svs-laravel/current') if a.instance == 'dev' else pathlib.Path('/home/runcloud/webapps/ClubUnioStage')
assert a.app == expected and a.app.resolve().is_dir()
user = 'www-data' if a.instance == 'dev' else 'clubunio-stage'
group = 'www-data' if a.instance == 'dev' else 'clubunio-stage'
php = '/usr/bin/php' if a.instance == 'dev' else '/RunCloud/Packages/php83rc/bin/php'
subprocess.run(['runuser','-u',user,'--',php,str(a.app/'deploy/check-clubhouse-worker.php'),a.instance],cwd=a.app,check=True)
substitutions = {'__INSTANCE__':a.instance, '__USER__':user, '__GROUP__':group, '__APP__':str(a.app),'__PHP__':php}
staged = []
for kind in ['service','timer']:
    text = (a.templates/('clubunio-clubhouse-worker.'+kind+'.template')).read_text()
    for key,value in substitutions.items(): text = text.replace(key,value)
    assert '__' not in text
    dest = pathlib.Path('/etc/systemd/system')/('clubunio-'+a.instance+'-clubhouse.'+kind)
    assert not dest.exists() or dest.read_text() == text, 'Existing unit requires separate review'
    staged.append((dest,text))
for dest,text in staged:
    dest.write_text(text)
    os.chmod(dest,0o644)
subprocess.run(['systemd-analyze','verify',*(str(dest) for dest,_ in staged)],check=True)
subprocess.run(['systemctl','daemon-reload'],check=True)
subprocess.run(['systemctl','enable','--now','clubunio-'+a.instance+'-clubhouse.timer'],check=True)
print(a.instance,'module worker timer installed; no global scheduler or delivery flags changed')
