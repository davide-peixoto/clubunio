"""Install the independent DEV probe on the existing VPS with a private metric-only credential."""
import grp
import json
import os
from pathlib import Path
import pwd
import shutil
import socket
import subprocess
import sys

HOME=Path('/root/clubunio-releases/platform-completion-dev-20261201')
USER='clubunio-monitor'
SPOOL=Path('/var/lib/clubunio-platform-monitor')
CONFIG=Path('/etc/clubunio-platform-monitor/config.json')
SCRIPT=Path('/usr/local/lib/clubunio-platform-monitor/platform-monitor-external.php')

def run(args,allow_fail=False):
    result=subprocess.run(args,capture_output=True)
    if result.returncode and not allow_fail:
        with (HOME/'private-monitor-errors.log').open('ab') as log:log.write(result.stdout+result.stderr+b'\n')
        raise RuntimeError('Independent monitor install failed: '+Path(args[0]).name)
    return result

def main():
    assert os.geteuid()==0 and socket.getfqdn()=='vps.clubunio.com'
    os.umask(0o077)
    incoming=json.load(sys.stdin);assert set(incoming)=={'collector','secret'} and incoming['collector']=='dev-public'
    secret=incoming['secret'];assert isinstance(secret,str) and len(secret)==64 and all(c in '0123456789abcdef' for c in secret)
    assert not CONFIG.exists() and not SCRIPT.exists() and not (HOME/'independent-monitor.json').exists()
    assert run(['php','-r',"exit(extension_loaded('curl') ? 0 : 1);"]).returncode==0
    try:account=pwd.getpwnam(USER)
    except KeyError:
        run(['useradd','--system','--no-create-home','--home-dir',str(SPOOL),'--shell','/usr/sbin/nologin',USER]);account=pwd.getpwnam(USER)
    assert account.pw_dir==str(SPOOL) and account.pw_shell=='/usr/sbin/nologin'
    group=grp.getgrnam(USER).gr_gid
    SPOOL.mkdir(mode=0o700,exist_ok=False);os.chown(SPOOL,account.pw_uid,group)
    CONFIG.parent.mkdir(mode=0o750,exist_ok=False);os.chown(CONFIG.parent,0,group);os.chmod(CONFIG.parent,0o750)
    CONFIG.write_text(json.dumps({'collector':'dev-public','secret':secret,'spool_dir':str(SPOOL)}));os.chown(CONFIG,account.pw_uid,group);os.chmod(CONFIG,0o600)
    SCRIPT.parent.mkdir(mode=0o755,parents=True,exist_ok=True);os.chmod(SCRIPT.parent,0o755);shutil.copyfile(HOME/'platform-monitor-external.php',SCRIPT);os.chmod(SCRIPT,0o644)
    units=[]
    for name in ['clubunio-dev-platform-public.service','clubunio-dev-platform-public.timer']:
        target=Path('/etc/systemd/system')/name;assert not target.exists();shutil.copyfile(HOME/name,target);os.chmod(target,0o644);units.append(str(target))
    run(['systemd-analyze','verify',*units]);run(['systemctl','daemon-reload'])
    run(['systemctl','start','clubunio-dev-platform-public.service'])
    run(['systemctl','enable','--now','clubunio-dev-platform-public.timer'])
    active=run(['systemctl','is-active','clubunio-dev-platform-public.timer']).stdout.decode().strip()
    result=run(['systemctl','show','clubunio-dev-platform-public.service','--property=Result','--value']).stdout.decode().strip()
    assert active=='active' and result=='success'
    report={'environment':'dev','timer':'active','service_result':result,'user':USER,'private_config_mode':'0600','spool_mode':'0700','public_target':'https://dev.clubunio.ch/up','ingest_authenticated':True}
    (HOME/'independent-monitor.json').write_text(json.dumps(report,indent=2));print(json.dumps(report))

if __name__=='__main__':main()
