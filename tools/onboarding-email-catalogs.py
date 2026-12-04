"""Promote only reviewed static DE/EN setup-mail copy; no mail, auth configuration or restart."""
import base64,hashlib,json,pathlib,runpy,subprocess
root=pathlib.Path(__file__).resolve().parents[1];remote=runpy.run_path(str(root/'tools/onboarding-runtime-inspect.py'))['remote']
files={}
for lang in ['de','en']:
 name='messages_'+lang+'.properties';path='deploy/keycloak/themes/clubunio/email/messages/'+name
 before=subprocess.check_output(['git','show','ccfcf652:'+path],cwd=root).replace(b'\r\n',b'\n');after=(root/path).read_bytes().replace(b'\r\n',b'\n')
 files[name]={'before':hashlib.sha256(before).hexdigest(),'body':base64.b64encode(after).decode()}
code=r'''
import pathlib,base64,hashlib,json,shutil,os,time
files=FILES;root=pathlib.Path('/opt/keycloak/themes/clubunio/email/messages');home=pathlib.Path('/root/clubunio-releases/registration-onboarding-20261204/email-copy-'+str(time.time_ns()));home.mkdir(mode=0o700)
proof={}
for name,data in files.items():
 p=root/name;assert not p.is_symlink()and hashlib.sha256(p.read_bytes().replace(b'\r\n',b'\n')).hexdigest()==data['before']
 shutil.copy2(p,home/name);st=p.stat();temp=p.with_name('.'+name+'.onboarding-next');shutil.copy2(p,temp);os.chown(temp,st.st_uid,st.st_gid)
 body=base64.b64decode(data['body']);assert b'executeActionsBody='in body and b'executeActionsBodyHtml='in body
 temp.write_bytes(body);os.replace(temp,p);proof[name]=hashlib.sha256(p.read_bytes()).hexdigest()
result={'files':proof,'backup':str(home),'emails_sent':0,'auth_policy_changed':False,'service_restarted':False}
(home/'proof.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
'''.replace('FILES',repr(files))
print(json.dumps(remote('root@vps.clubunio.com',code)))
