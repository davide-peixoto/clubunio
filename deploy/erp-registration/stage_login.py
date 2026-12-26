"""Real code + PKCE and OTP against a disposable Keycloak on a private Stage network."""
import base64, hashlib, hmac, json, os, secrets, struct, time
from pathlib import Path
from urllib.parse import urlsplit, parse_qs, urlencode
from bs4 import BeautifulSoup
import requests
from unittest.mock import patch
from clubunio_accounting import sso
from oidc_client import ACR,proposal

ORIGIN='https://identity.cu-stage.test:8443'
ISSUER=ORIGIN+'/realms/clubunio'
OIDC=ISSUER+'/protocol/openid-connect'
ROOT=Path('/qa')


def totp(value):
    key=base64.b32decode(value)
    d=hmac.new(key,struct.pack('>Q',int(time.time())//30),hashlib.sha1).digest()
    off=d[-1]&15
    return str((struct.unpack('>I',d[off:off+4])[0]&0x7fffffff)%1000000).zfill(6)


def run():
    account=json.loads((ROOT/'test-user.json').read_text())
    client=json.loads((ROOT/'client.json').read_text())
    spec=proposal('stage',960126,client['site'])
    callback=spec['redirectUris'][0]
    s=requests.Session()
    s.trust_env=False
    s.verify='/qa/server.crt'
    for trial in range(2):
        state,nonce,verifier=secrets.token_urlsafe(32),secrets.token_urlsafe(32),secrets.token_urlsafe(48)
        challenge=base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).rstrip(b'=').decode()
        params=dict(client_id=client['clientId'],scope='openid',response_type='code',state=state,nonce=nonce,
                    redirect_uri=callback,code_challenge_method='S256',code_challenge=challenge,
                    claims=json.dumps({'id_token':{'acr':{'essential':True,'values':[ACR]}}}))
        r=s.get(OIDC+'/auth',params=params,allow_redirects=False,timeout=20)
        steps=[]
        for _ in range(8):
            if r.status_code in (302,303):
                url=r.headers['Location']
                if url.startswith(callback+'?'):
                    break
                if not url.startswith(ORIGIN+'/'):
                    raise RuntimeError('unexpected origin')
                r=s.get(url,allow_redirects=False,timeout=20)
                continue
            if r.status_code!=200 or trial:
                raise RuntimeError('unexpected login response '+str(r.status_code))
            page=BeautifulSoup(r.content,'html.parser')
            form=next((f for f in page.select('form') if f.select_one('input[name=password],input[name=otp]')),None)
            if form is None or not form['action'].startswith(ORIGIN+'/'):
                raise RuntimeError('unknown form')
            values={f['name']:f.get('value','') for f in form.select('input[type=hidden][name]')}
            if form.select_one('input[name=password]') and not steps:
                values.update(username=account['username'],password=account['password'])
                steps.append('password')
            elif form.select_one('input[name=otp]') and steps==['password']:
                if time.time()%30>26:
                    time.sleep(5)
                values['otp']=totp(account['otp'])
                steps.append('TOTP')
            else:
                raise RuntimeError('unexpected authentication challenge')
            r=s.post(form['action'],data=values,allow_redirects=False,timeout=20)
        else:
            raise RuntimeError('no callback')
        if steps!=([] if trial else ['password','TOTP']):
            raise RuntimeError('unexpected MFA sequence')
        args=parse_qs(urlsplit(url).query)
        if args.get('state')!=[state] or 'code' not in args:
            raise RuntimeError('callback')
        if sso.ENV!='stage' or sso.TENANT!=960126 or sso.PUBLIC_HOST!=urlsplit(callback).hostname:
            raise RuntimeError('wrong fixture')
        credentials=dict(client_id=client['clientId'],client_secret=client['secret'])
        with patch.object(sso,'ISSUER',ISSUER),patch.object(sso,'OIDC',OIDC),patch.object(
                requests.adapters,'DEFAULT_CA_BUNDLE_PATH','/qa/server.crt'):
            claims=sso.exchange_claims(sso.PUBLIC_HOST,credentials,dict(verifier=verifier,nonce=nonce),args['code'][0])
        if claims.get('sub')!=account['sub'] or claims.get('nonce')!=nonce or claims.get('acr')!=ACR:
            raise RuntimeError('issuer assertion mismatch')
        print('signed callback verified',steps or ['SSO'],claims['acr'])


if __name__=='__main__':
    run()
