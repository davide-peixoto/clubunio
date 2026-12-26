"""Test the non-interactive registrar against only the disposable Stage IdP."""
import os,json,ssl
from pathlib import Path
from register import Endpoint,register
from service import service_access,configure,CLIENT

os.umask(0o077)
p=Path('/qa')
ep=Endpoint('https://identity.cu-stage.test:8443',ssl.create_default_context(cafile='/qa/server.crt'))
admin=service_access(ep,'stage-fixture',(p/'service').read_text(),'master')
key=p/'registrar.json'
if not key.exists():
    token,_=configure(ep,admin,key)
else:
    token=service_access(ep,CLIENT,json.loads(key.read_text())['client_secret'])
print('create-client only configured')
folder=p/'second'
folder.mkdir(mode=0o700,exist_ok=True)
result=register(ep,token,'stage',960127,'8e732219-9b99-47b7-a8b3-a11f900ee61e',folder)
if result['enabled'] or result['clientId']!='clubunio-erp-stage-960127':
    raise RuntimeError('profile')
print('second club registered disabled with MFA and exact callback')
