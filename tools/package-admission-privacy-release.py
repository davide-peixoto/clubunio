"""Seal an already reviewed feature delta and upload private artifacts; never deploy."""
import base64,hashlib,json,pathlib,shlex,subprocess,sys

def main():
    env=sys.argv[1];assert env in ['dev','stage','prod']
    dev=env=='dev';host='admin@svs-pi-server' if dev else 'root@vps.clubunio.com'
    root='/var/www/svs-laravel/current' if dev else '/home/runcloud/webapps/ClubUnio'+env.capitalize()
    work=pathlib.Path('storage/framework/testing/acceptance-release-20261203')
    m=json.loads((work/('candidate-'+env+'.json')).read_text(encoding='utf-8'));assert not m['conflicts']
    qa=['tools/admission-release-native-qa.php','tools/account-privacy-native-qa.php']
    names=list(m['files'])+qa
    code='from pathlib import Path;import hashlib,json;r=Path('+repr(root)+');print(json.dumps({n:hashlib.sha256((r/n).read_bytes()).hexdigest()if(r/n).is_file()else None for n in '+repr(names)+'}))'
    actual=json.loads(subprocess.check_output(['ssh',host,('sudo -n ' if dev else '')+'python3 -c '+shlex.quote(code)]))
    assert all(actual[n]==h for n,h in m['before'].items()),'Concurrent native source change: rebuild and review'
    for n in qa:
        m['before'][n]=actual[n];m['files'][n]=base64.b64encode(pathlib.Path(n).read_bytes().replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.')).decode()
    m['source_commit']=subprocess.check_output(['git','rev-parse','HEAD']).decode().strip()
    payload=work/('payload-'+env+'.json');payload.write_text(json.dumps(m),encoding='utf-8')
    pin=hashlib.sha256(payload.read_bytes()).hexdigest()
    remote='/tmp/clubunio-admission-privacy-20261203' if dev else '/root/clubunio-releases/admission-privacy-source-20261203'
    subprocess.run(['ssh',host,'umask 077 && mkdir -p '+remote],check=True,capture_output=True)
    for source,target in [('deploy/admission-privacy-source-20261203.py','source.py'),(str(payload),'payload-'+env+'.json')]:
        subprocess.run(['scp','-q',source,host+':'+remote+'/'+target],check=True,capture_output=True)
    command=['/usr/bin/python3',remote+'/source.py',env,remote+'/payload-'+env+'.json',pin]
    (work/('command-'+env+'.json')).write_text(json.dumps(command),encoding='utf-8')
    print(json.dumps({'target':env,'files':len(m['files']),'payload_sha256':pin,'prepared':True}))

if __name__=='__main__':main()
