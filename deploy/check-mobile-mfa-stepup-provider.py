"""Read real DEV step-up challenges using a disposable identity; no mail."""
import time,sys,importlib.util,json,secrets,urllib.request,urllib.parse,base64,hashlib
from http.cookiejar import CookieJar
spec=importlib.util.spec_from_file_location('probe','/root/clubunio-releases/web-sso-20261202/provider-probe.py');p=importlib.util.module_from_spec(spec);spec.loader.exec_module(p)
clients=p.pg("SELECT json_agg(json_build_object('client',c.client_id,'secret',c.secret)) FROM client c JOIN realm r ON r.id=c.realm_id WHERE r.name='clubunio' AND c.client_id IN ('clubunio-migration-dev','clubunio-verein-dev') AND c.enabled")
clients={v['client']:v['secret']for v in clients}
def exchange(data):
 with urllib.request.urlopen(urllib.request.Request(p.ISSUER+'/protocol/openid-connect/token',data=urllib.parse.urlencode(data).encode()),timeout=20)as r:return json.load(r)
token=exchange({'grant_type':'client_credentials','client_id':'clubunio-migration-dev','client_secret':clients['clubunio-migration-dev']})['access_token'];users=p.ISSUER.replace('/realms/','/admin/realms/')+'/users';subject=None
report={};browser=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(CookieJar()),p.NoRedirect());redirect=p.REDIRECTS['clubunio-verein-dev']
def follow(result):
 for _ in range(8):
  status,html,headers=result;location=headers.get('Location','')
  if status!=302 or location.startswith(redirect+'?'):return result
  assert location.startswith(p.ISSUER+'/');result=p.browser_request(browser,location)
 raise AssertionError('Redirect limit')
def start(age=None,strong=False,prompt=False):
 verifier=secrets.token_urlsafe(48);params={'client_id':'clubunio-verein-dev','redirect_uri':redirect,'response_type':'code','scope':'openid','state':secrets.token_hex(16),'nonce':secrets.token_hex(16),'code_challenge_method':'S256','code_challenge':base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).decode().rstrip('=')}
 if prompt:params['prompt']='login'
 if age is not None:params['max_age']=str(age)
 if strong:params['claims']=json.dumps({'id_token':{'acr':{'essential':True,'values':['clubunio-mobile-mfa']}}})
 return params,verifier,follow(p.browser_request(browser,p.ISSUER+'/protocol/openid-connect/auth?'+urllib.parse.urlencode(params)))
def form(result):
 f=p.LoginForm();f.feed(result[1]);return f
try:
 email='qa-stepup-'+secrets.token_hex(8)+'@example.invalid';password=secrets.token_urlsafe(32)
 _,_,h=p.api('POST',users,{'username':email,'email':email,'enabled':True,'emailVerified':True,'firstName':'Synthetic','lastName':'Stepup'},token);subject=h['Location'].rsplit('/',1)[-1]
 p.api('PUT',users+'/'+subject+'/reset-password',{'type':'password','value':password,'temporary':False},token)
 params,verifier,result=start(0,prompt=True);f=form(result);assert f.action
 result=follow(p.browser_request(browser,f.action,{'username':email,'password':password,'credentialId':''}));assert result[0]==302
 q=urllib.parse.parse_qs(urllib.parse.urlparse(result[2]['Location']).query)
 exchange({'grant_type':'authorization_code','client_id':params['client_id'],'client_secret':clients[params['client_id']],'code':q['code'][0],'redirect_uri':redirect,'code_verifier':verifier})
 time.sleep(2) # Keycloak max_age is measured in whole seconds.
 _,_,old=start(0,True,True);report['old_max_age_zero_repeats_password']='password'in form(old).inputs;assert report['old_max_age_zero_repeats_password']
 params,verifier,new=start(300,True);f=form(new);report['corrected_stepup_skips_password']='password'not in f.inputs;report['corrected_stepup_requires_mfa']='kc-totp-settings-form'in f.actions;assert all(report.values())
 raw=f.values['totpSecret'];secret=base64.b32encode(raw.encode()).decode();result=follow(p.browser_request(browser,f.actions['kc-totp-settings-form'],{'totpSecret':raw,'userLabel':'Disposable QA','totp':p.otp_code(secret)}));assert result[0]==302
 q=urllib.parse.parse_qs(urllib.parse.urlparse(result[2]['Location']).query);tokens=exchange({'grant_type':'authorization_code','client_id':params['client_id'],'client_secret':clients[params['client_id']],'code':q['code'][0],'redirect_uri':redirect,'code_verifier':verifier})
 _,keys,_=p.api('GET',p.ISSUER+'/protocol/openid-connect/certs');claims=p.verify_identity(tokens['id_token'],keys['keys'],subject,params['nonce'],params['client_id']);assert claims['acr']=='clubunio-mobile-mfa';report['signed_mfa_identity_verified']=True
finally:
 if subject:p.api('DELETE',users+'/'+subject,token=token);report['synthetic_user_removed']=True
print(json.dumps(report))
