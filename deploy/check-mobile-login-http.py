"""Public HTTPS smoke: anonymous native pairing -> Keycloak, no login or credentials.

Creates only a normal five-minute pairing challenge. Never prints its values.
"""
import hashlib,json,secrets,sys
from urllib.parse import urlparse,urlencode
from urllib.request import build_opener,HTTPRedirectHandler,HTTPCookieProcessor,Request
from urllib.error import HTTPError
from http.cookiejar import CookieJar

class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs):return None

def main():
    target=sys.argv[1];assert target in ['prod','stage']
    origin={'prod':'https://app.clubunio.com','stage':'https://stage.clubunio.com'}[target]
    client=build_opener(HTTPCookieProcessor(CookieJar()),NoRedirect())
    client.addheaders=[('User-Agent','ClubUnio-Mobile-Login-Release-Smoke'),('Accept','application/json')]
    body=json.dumps({'native':True,'proof_hash':hashlib.sha256(secrets.token_bytes(32)).hexdigest()}).encode()
    response=client.open(Request(origin+'/api/mobile/v1/session/security/begin',data=body,headers={'Content-Type':'application/json'}),timeout=20)
    assert response.status==200,f'{target}: pairing status {response.status}'
    pair=json.loads(response.read())['data']
    try:response=client.open(origin+'/vereinslogin/oidc/mobile/native?'+urlencode({'pair':pair['pair'],'confirmation':pair['confirmation']}),timeout=20)
    except HTTPError as error:response=error
    assert response.status==302,f'{target}: native start status {response.status}'
    assert urlparse(response.headers['Location']).hostname=='auth.clubunio.com'
    print(json.dumps({'target':target,'pairing':200,'native_start':302,'redirect_host':'auth.clubunio.com','real_device_login':False}))

if __name__=='__main__':main()
