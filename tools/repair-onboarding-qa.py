"""Re-seal only the no-PHPUnit native QA correction before any PROD apply."""
import base64,hashlib,json,pathlib,runpy,subprocess
helper=runpy.run_path(str(pathlib.Path(__file__).with_name('registration-onboarding-release.py')))
root=helper['ROOT'];work=helper['WORK'];home=helper['HOME'];remote=helper['remote'];upload=helper['upload']
name='tools/registration-onboarding-native-qa.php'
commit=subprocess.check_output(['git','rev-parse','HEAD'],cwd=root).decode().strip()
body=helper['git'](commit,name)
for env in ['dev','stage','prod']:
 p=work/(env+'-payload.json');data=json.loads(p.read_text());before=base64.b64decode(data['files'][name]);data['files'][name]=base64.b64encode(body).decode();data['source_commit']=commit
 if env=='dev':
  code="from pathlib import Path;import hashlib,base64,json;p=Path("+repr(data['root']+'/'+name)+");old="+repr(hashlib.sha256(before).hexdigest())+";new="+repr(hashlib.sha256(body).hexdigest())+";assert hashlib.sha256(p.read_bytes()).hexdigest()in[old,new];p.write_bytes(base64.b64decode("+repr(base64.b64encode(body).decode())+"));p.chmod(0o640);print('{}')"
  remote('admin@svs-pi-server',code,True)
 p.write_text(json.dumps(data),encoding='utf-8');upload(p,home+'/'+env+'-payload.json')
 if env=='dev':upload(p,'/tmp/onboarding-dev-payload.json','admin@svs-pi-server')
 print(json.dumps({'target':env,'payload_sha256':hashlib.sha256(p.read_bytes()).hexdigest()}))
