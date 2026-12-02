"""Send a prepared source manifest and retain a local, nonpersonal deployment receipt."""
import hashlib,json,pathlib,subprocess,sys

def main():
    env=sys.argv[1];assert env in ['dev','stage','prod'];dev=env=='dev'
    host='admin@svs-pi-server' if dev else 'root@vps.clubunio.com'
    folder='/tmp' if dev else '/root/clubunio-releases'
    script='promote-association-members-20261202.py';manifest='association-release-'+env+'.json'
    p=pathlib.Path('storage/framework/testing/association-sync-20261202/release-'+env+'.json')
    for source,dest in [('deploy/'+script,folder+'/'+script),(str(p),folder+'/'+manifest)]:
        subprocess.run(['scp','-q',source,host+':'+dest],check=True,capture_output=True)
    cmd=('sudo -n ' if dev else '')+'python3 '+folder+'/'+script+' '+env+' '+folder+'/'+manifest+' '+hashlib.sha256(p.read_bytes()).hexdigest()
    result=subprocess.run(['ssh','-o','BatchMode=yes',host,cmd],capture_output=True)
    (p.parent/('release-'+env+'-receipt.log')).write_bytes(result.stdout+result.stderr)
    if result.returncode:raise RuntimeError('Release rejected; private diagnostic retained locally')
    data=json.loads(result.stdout);print(json.dumps({k:data[k]for k in ['target','files','backup','qa','protected_runtime_unchanged']}))

if __name__=='__main__':main()
