"""Reseal reviewed PROD owner tooling, preserving encrypted credentials and baseline."""
import hashlib,json,pathlib,subprocess,shlex
root=pathlib.Path(__file__).resolve().parents[1];home='/root/clubunio-releases/svs-ai-activation-20261203/prod'
files={n:(root/p).read_bytes().replace(b'\r\n',b'\n').hex() for n,p in [('activate.php','tools/activate-svs-ai.php'),('owner.py','deploy/activate-svs-ai-owner.py')]}
code='''import pathlib,json,hashlib,sys
p=pathlib.Path(HOME);files=json.load(sys.stdin)
for n,b in files.items():(p/n).write_bytes(bytes.fromhex(b))
m=json.loads((p/'manifest.json').read_text());m['php_sha256']=hashlib.sha256((p/'activate.php').read_bytes()).hexdigest();raw=json.dumps(m).encode();(p/'manifest.json').write_bytes(raw);pin=hashlib.sha256(raw).hexdigest()
plan=json.loads((p/'plan.json').read_text());plan['source_commit']=REV
plan['commands'][0][-1]=pin
for n in ['activate.php','owner.py','manifest.json']:plan['artifacts'][str(p/n)]=hashlib.sha256((p/n).read_bytes()).hexdigest()
(p/'plan.json').write_text(json.dumps(plan,indent=2));print(json.dumps({'pin':pin,'command':plan['commands'][0]}))
'''.replace('HOME',repr(home)).replace('REV',repr(subprocess.check_output(['git','rev-parse','HEAD'],cwd=root).decode().strip()))
r=subprocess.run(['ssh','root@vps.clubunio.com','python3 -c '+shlex.quote(code)],input=json.dumps(files).encode(),capture_output=True)
if r.returncode:raise RuntimeError('Private reseal failed')
print(r.stdout.decode())
