"""Use a single-use Keycloak registration grant for one pinned site only."""
import json
import os
import secrets
from pathlib import Path
from urllib.request import Request, HTTPRedirectHandler, build_opener, HTTPSHandler
from urllib.error import HTTPError
from oidc_client import proposal

ORIGIN='https://auth.clubunio.com'
REALM='/realms/clubunio'
REGISTER=REALM+'/clients-registrations/default'


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs):
        return None


class Endpoint:
    def __init__(self,origin=ORIGIN,context=None):
        if origin not in (ORIGIN,'https://identity.cu-stage.test:8443'):
            raise ValueError('unapproved issuer')
        self.origin=origin
        self.http=build_opener(NoRedirect(),HTTPSHandler(context=context))

    def call(self,path,method='GET',payload=None,token=None,status=200):
        headers={'Accept':'application/json'}
        if token:
            headers['Authorization']='Bearer '+token
        if payload is not None and not isinstance(payload,bytes):
            payload=json.dumps(payload).encode()
            headers['Content-Type']='application/json'
        request=Request(self.origin+path,data=payload,method=method,headers=headers)
        try:
            with self.http.open(request,timeout=25) as r:
                body=r.read(1048577)
                if r.status!=status or len(body)>1048576:
                    raise RuntimeError('unexpected response')
                return json.loads(body) if body else None
        except HTTPError as exc:
            raise RuntimeError('Keycloak HTTP '+str(exc.code)) from None


def validate(profile,actual):
    for k in ('clientId','redirectUris','enabled','fullScopeAllowed','directAccessGrantsEnabled',
              'serviceAccountsEnabled','publicClient','standardFlowEnabled','implicitFlowEnabled',
              'authenticationFlowBindingOverrides','clientAuthenticatorType'):
        if actual.get(k)!=profile[k]:
            raise ValueError('unexpected client setting '+k)
    if actual.get('webOrigins') or any(actual.get('attributes',{}).get(k)!=v for k,v in profile['attributes'].items()):
        raise ValueError('unexpected origin, PKCE or MFA policy')


def register(endpoint,token,environment,tenant,site,folder):
    folder=Path(folder)
    if (folder.resolve()!=folder or folder.stat().st_uid!=os.getuid() or folder.stat().st_mode&0o077
        or (environment=='prod' and endpoint.origin!=ORIGIN)):
        raise ValueError('registration boundary')
    profile=proposal(environment,tenant,site)
    target=folder/'client.json'
    pending=folder/'registration.pending'
    if target.exists() or pending.exists():
        raise RuntimeError('registration already initiated, reconcile first')
    profile['secret']=secrets.token_urlsafe(48)
    with pending.open('x') as handle:
        json.dump(profile,handle)
    result=endpoint.call(REGISTER,'POST',profile,token,status=201)
    validate(profile,result)
    if not secrets.compare_digest(result.get('secret',''),profile['secret']):
        raise ValueError('unexpected client secret')
    with target.open('x') as handle:
        json.dump({'clientId':profile['clientId'],'id':result['id'],'site':site,
                   'secret':profile['secret'],'registrationAccessToken':result.get('registrationAccessToken')},handle)
    pending.unlink()
    return result
