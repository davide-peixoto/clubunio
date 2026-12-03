"""Password-only native pairing check for the exact DEV Store admin exception; OTP pages fail. No secrets printed."""
import json, pathlib, requests, secrets, hashlib, urllib.parse
from bs4 import BeautifulSoup
creds=json.loads((pathlib.Path.home()/'Documents/ClubUnio-Private/FC-Horizon-DEV-Store-Admin-Zugang.json').read_text())
origin=creds['origin']; api=origin+'/api/mobile/v1/'
assert origin=='https://dev.clubunio.ch' and creds['tenant_id']==19490 and len(creds['accounts'])==2
for entry in creds['accounts']:
    s=requests.Session(); s.headers['Accept']='application/json'
    proof=secrets.token_hex(32)
    r=s.post(api+'session/security/begin',json={'proof_hash':hashlib.sha256(proof.encode()).hexdigest(),'native':True},timeout=30)
    assert r.status_code==200, ('begin',r.status_code)
    pair=r.json()['data']
    s.headers['Accept']='text/html'
    r=s.get(origin+'/vereinslogin/oidc/mobile/native',params={'pair':pair['pair'],'confirmation':pair['confirmation'],'locale':'en'},timeout=30)
    assert urllib.parse.urlsplit(r.url).hostname=='auth.clubunio.com', ('loginpage',r.status_code)
    soup=BeautifulSoup(r.text,'html.parser'); form=soup.find('form',id='kc-form-login')
    assert form is not None, 'Expected password login form'
    action=urllib.parse.urljoin(r.url,form['action']); assert urllib.parse.urlsplit(action).hostname=='auth.clubunio.com'
    fields={i['name']:i.get('value','') for i in form.select('input[name]')}
    fields.update(username=entry['username'],password=entry['password'],credentialId='')
    r=s.post(action,data=fields,allow_redirects=False,timeout=30)
    callback=None
    for i in range(12):
        if r.is_redirect:
            url=urllib.parse.urljoin(r.url,r.headers['Location'])
            if url.startswith('clubunio-auth://signin'):
                callback=urllib.parse.parse_qs(urllib.parse.urlsplit(url).query); break
            assert urllib.parse.urlsplit(url).hostname in ['auth.clubunio.com','dev.clubunio.ch'], 'Unexpected redirect host'
            r=s.get(url,allow_redirects=False,timeout=30)
        else:
            title=BeautifulSoup(r.text,'html.parser').find('title')
            raise RuntimeError('Login did not complete: '+str(r.status_code)+' '+(title.get_text() if title else 'no page title'))
    assert callback and callback['pair'][0]==pair['pair'], 'Missing native callback'
    s.headers['Accept']='application/json'
    r=s.post(api+'session/security/redeem',json={'pair':pair['pair'],'proof':proof,'return_secret':callback['return_secret'][0]},timeout=30)
    assert r.status_code==200, ('redeem',r.status_code)
    token=r.json()['data']['token']; s.headers['Authorization']='Bearer '+token
    try:
        context=s.get(api+'context',timeout=30); assert context.status_code==200, ('context',context.status_code)
        assert [t['id'] for t in context.json()['data']['tenants']]==[19490], 'Cross-tenant exposure'
        results={}
        for path in ['profile','clubs/19490/bootstrap','clubs/19490/my-teams','clubs/19490/planning/events','clubs/19490/members','clubs/19490/expenses','clubs/4/bootstrap']:
            r=s.get(api+path,timeout=30); results[path]=r.status_code
            assert r.status_code==(403 if path=='clubs/4/bootstrap' else 200), (path,r.status_code)
        print(json.dumps({'store':entry['store'],'native_pairing_login':True,'mfa_required':False,'endpoints':results,'context_keys':list(context.json().get('data',{}))}))
    finally:
        r=s.delete(api+'session',timeout=30); assert r.status_code==200; print('Test session revoked: '+str(r.status_code))
