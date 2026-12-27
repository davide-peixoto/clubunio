"""A confidential registrar with only realm-management/create-client, never manage-clients."""
from urllib.parse import urlencode,quote
import json
import secrets

ADMIN='/admin/realms/clubunio'
CLIENT='clubunio-erp-registration'
ROLE='create-client'


def service_access(endpoint,client_id,secret,realm='clubunio'):
    data=urlencode(dict(grant_type='client_credentials',client_id=client_id,client_secret=secret)).encode()
    return endpoint.call('/realms/'+realm+'/protocol/openid-connect/token','POST',data)['access_token']


def configure(endpoint,admin,private):
    def api(path,method='GET',body=None,status=200):
        return endpoint.call(ADMIN+path,method,body,admin,status)
    def lookup(name):
        found=[c for c in api('/clients?'+urlencode({'clientId':name})) if c['clientId']==name]
        if len(found)!=1:
            raise RuntimeError('client not unique')
        return found[0]
    if api('/clients?clientId='+CLIENT) or private.exists():
        raise RuntimeError('existing registrar requires separate review')
    management=lookup('realm-management')['id']
    role=api('/clients/'+management+'/roles/'+ROLE)
    if role['name']!=ROLE or role['composite'] or not role['clientRole']:
        raise RuntimeError('unexpected role')
    secret=secrets.token_urlsafe(48)
    spec=dict(clientId=CLIENT,enabled=True,protocol='openid-connect',publicClient=False,
              serviceAccountsEnabled=True,standardFlowEnabled=False,implicitFlowEnabled=False,
              directAccessGrantsEnabled=False,fullScopeAllowed=False,clientAuthenticatorType='client-secret',
              redirectUris=[],webOrigins=[],defaultClientScopes=['basic','roles'],optionalClientScopes=[],
              attributes={'access.token.lifespan':'120'},secret=secret)
    with private.open('x') as f:
        json.dump(dict(client_id=CLIENT,client_secret=secret),f)
    api('/clients','POST',spec,201)
    base='/clients/'+lookup(CLIENT)['id']
    try:
        service=api(base+'/service-account-user')['id']
        assigned='/users/'+service+'/role-mappings/clients/'+management
        scoped=base+'/scope-mappings/clients/'+management
        for p in [assigned,scoped]:
            api(p,'POST',[role],204)
            if [r['name'] for r in api(p)]!=[ROLE]:
                raise RuntimeError('unexpected permissions')
        current=api(base)
        for key in ('serviceAccountsEnabled','standardFlowEnabled','directAccessGrantsEnabled',
                    'implicitFlowEnabled','fullScopeAllowed','publicClient','enabled'):
            if current[key]!=spec[key]:
                raise RuntimeError('client mismatch')
        if current.get('webOrigins') or current.get('redirectUris'):
            raise RuntimeError('unexpected web access')
        token=service_access(endpoint,CLIENT,secret)
        return token,base
    except BaseException:
        api(base,'DELETE',None,204)
        private.unlink()
        raise
