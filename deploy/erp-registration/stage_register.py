"""Register only in the isolated test realm. No live endpoints."""
import base64
import json
import os
import secrets
import ssl
from pathlib import Path
from urllib.parse import urlencode,quote
from register import Endpoint, register, validate

ROOT=Path('/qa')
ADMIN='/admin/realms/clubunio'
SITE='96fc74cb-b03c-47c4-b24b-177fe48728a9'


def main():
    os.umask(0o077)
    endpoint=Endpoint('https://identity.cu-stage.test:8443',ssl.create_default_context(cafile='/qa/server.crt'))
    data=urlencode(dict(grant_type='client_credentials',client_id='stage-fixture',
                        client_secret=(ROOT/'service').read_text())).encode()
    admin=endpoint.call('/realms/master/protocol/openid-connect/token','POST',data)['access_token']
    flows=endpoint.call(ADMIN+'/authentication/flows',token=admin)
    print('expected browser flow',any(f['id']=='b22f51e8-819d-4735-b3f1-13f3577d9fa5' for f in flows))
    client=ROOT/'client.json'
    if not client.exists():
        grant=endpoint.call(ADMIN+'/clients-initial-access','POST',dict(count=1,expiration=300),admin,201)
        result=register(endpoint,grant['token'],'stage',960126,SITE,ROOT)
        grants=endpoint.call(ADMIN+'/clients-initial-access',token=admin)
        if any(g['id']==grant['id'] and g['remainingCount']!=0 for g in grants):
            raise ValueError('unexpected registration grant balance')
        print('single-use registration consumed')
    saved=json.loads(client.read_text())
    url=ADMIN+'/clients/'+quote(saved['id'],safe='')
    current=endpoint.call(url,token=admin)
    from oidc_client import proposal
    profile=proposal('stage',960126,SITE)
    if not current['enabled']:
        validate(profile,current)
        current['enabled']=True
        endpoint.call(url,'PUT',current,admin,204)
    profile['enabled']=True
    validate(profile,endpoint.call(url,token=admin))
    print('test client profile verified')
    if not (ROOT/'test-user.json').exists():
        user=dict(username='stage-test-'+secrets.token_hex(4),password=secrets.token_urlsafe(36),
                  otp=base64.b32encode(secrets.token_bytes(20)).decode())
        otp=dict(type='otp',userLabel='Temporary Stage check',secretData=json.dumps({'value':user['otp']}),
                 credentialData=json.dumps(dict(subType='totp',digits=6,counter=0,period=30,algorithm='HmacSHA1',secretEncoding='BASE32')))
        endpoint.call(ADMIN+'/users','POST',dict(username=user['username'],enabled=True,
                      firstName='Stage',lastName='Test',emailVerified=True,email=user['username']+'@example.invalid',
                      credentials=[dict(type='password',value=user['password'],temporary=False),otp]),admin,201)
        rows=endpoint.call(ADMIN+'/users?exact=true&username='+user['username'],token=admin)
        if len(rows)!=1:
            raise RuntimeError('fixture mismatch')
        user['sub']=rows[0]['id']
        with (ROOT/'test-user.json').open('x') as out:
            json.dump(user,out)
    print('synthetic user ready')


if __name__=='__main__':
    main()
