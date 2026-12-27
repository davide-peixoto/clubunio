"""One Stage-only owner client, using the existing scoped registration service."""
import json, os, secrets, sys
from pathlib import Path
sys.path.insert(0,'/opt/clubunio-erp-master')
from onboard import PROFILE,STATE
from register import Endpoint, REGISTER,validate
from service import CLIENT,service_access
from oidc_client import ACR,FLOW

os.umask(0o077)
base='https://erp-dev.clubunio.com'
folder=STATE/'owner-stage'
folder.mkdir(mode=0o700)
ep=Endpoint()
key=json.loads(PROFILE.read_text())
assert key['client_id']==CLIENT
spec=dict(clientId='clubunio-erp-owner-stage',protocol='openid-connect',
          rootUrl=base,baseUrl=base+'/desk',enabled=True,publicClient=False,
          standardFlowEnabled=True,implicitFlowEnabled=False,directAccessGrantsEnabled=False,
          serviceAccountsEnabled=False,fullScopeAllowed=False,clientAuthenticatorType='client-secret',
          defaultClientScopes=['basic','acr','profile','email'],optionalClientScopes=[],
          authenticationFlowBindingOverrides={'browser':FLOW},webOrigins=[],
          redirectUris=[base+'/api/method/frappe.integrations.oauth2_logins.login_via_keycloak'],
          attributes={'acr.loa.map':json.dumps({ACR:'2'}),'default.acr.values':ACR,'minimum.acr.value':ACR},
          secret=secrets.token_urlsafe(48))
(folder/'pending').write_text(json.dumps(spec))
result=ep.call(REGISTER,'POST',spec,service_access(ep,CLIENT,key['client_secret']),status=201)
(folder/'receipt.json').write_text(json.dumps(result))
validate(spec,result)
assert result['secret']==spec['secret']
(folder/'pending').unlink()
print('Stage client verified')
