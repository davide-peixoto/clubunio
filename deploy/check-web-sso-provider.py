"""DEV-only provider SSO probe. Disposable IdP user; no real accounts or messages."""
import argparse, base64, hashlib, importlib.util, json, os, secrets, socket, urllib.parse, urllib.request
from http.cookiejar import CookieJar
from pathlib import Path
spec=importlib.util.spec_from_file_location('probe',Path(__file__).with_name('provider-probe.py'))
p=importlib.util.module_from_spec(spec);spec.loader.exec_module(p)

def verify_refresh(identity,keys,subject,nonce,client):
 header,payload,signature=identity.split('.')
 metadata=json.loads(p.decode64(header));assert metadata['alg']=='RS256'
 key=next(k for k in keys if k['kid']==metadata['kid']and k['kty']=='RSA')
 public=p.rsa.RSAPublicNumbers(int.from_bytes(p.decode64(key['e']),'big'),int.from_bytes(p.decode64(key['n']),'big')).public_key()
 public.verify(p.decode64(signature),(header+'.'+payload).encode(),p.padding.PKCS1v15(),p.hashes.SHA256())
 claims=json.loads(p.decode64(payload));aud=claims['aud']if isinstance(claims['aud'],list)else[claims['aud']]
 assert claims['iss']==p.ISSUER and claims['sub']==subject and client in aud and claims.get('azp',client)==client
 assert 'nonce'not in claims or claims['nonce']==nonce
 assert claims['exp']>p.time.time()and abs(p.time.time()-claims['iat'])<120
 return claims

def main():
 args=argparse.ArgumentParser();args.add_argument('--targets',nargs='*',choices=['stage','prod'],default=[]);targets=args.parse_args().targets
 assert os.geteuid()==0 and socket.getfqdn()=='vps.clubunio.com'
 clients=p.pg("SELECT json_agg(json_build_object('client',c.client_id,'secret',c.secret)) FROM client c JOIN realm r ON r.id=c.realm_id WHERE r.name='clubunio' AND c.client_id IN ('clubunio-migration-dev','clubunio-verein-dev','clubunio-sv-sissach-dev','clubunio-platform-dev','clubunio-verein-stage','clubunio-platform-stage','clubunio-verein-prod','clubunio-platform-prod') AND c.enabled")
 clients={v['client']:v['secret']for v in clients}
 for target,origin in [('stage','https://stage.clubunio.com'),('prod','https://app.clubunio.com')]:
  for kind,path in [('verein','vereinslogin'),('platform','platform')]:p.REDIRECTS['clubunio-'+kind+'-'+target]=origin+'/'+path+'/oidc/callback'
 def exchange(data):
  with urllib.request.urlopen(urllib.request.Request(p.ISSUER+'/protocol/openid-connect/token',data=urllib.parse.urlencode(data).encode()),timeout=15)as r:return json.load(r)
 admin=exchange({'client_id':'clubunio-migration-dev','client_secret':clients['clubunio-migration-dev'],'grant_type':'client_credentials'})['access_token']
 users=p.ISSUER.replace('/realms/','/admin/realms/')+'/users';subject=None
 _,keys,_=p.api('GET',p.ISSUER+'/protocol/openid-connect/certs')
 report={'environment':'dev','targets':targets,'messages_sent':False}
 browser=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(CookieJar()),p.NoRedirect())
 def follow(status,html,headers,redirect):
  for _ in range(8):
   location=headers.get('Location','')
   if status!=302 or location.startswith(redirect+'?'):return status,html,headers
   assert location.startswith(p.ISSUER+'/'),'Unexpected redirect'
   status,html,headers=p.browser_request(browser,location)
  raise AssertionError('Too many redirects')
 def start(client,fresh=False,strong=True):
  verifier=secrets.token_urlsafe(48);redirect=p.REDIRECTS[client]
  params={'client_id':client,'redirect_uri':redirect,'response_type':'code','scope':'openid','state':secrets.token_hex(16),'nonce':secrets.token_hex(16),'code_challenge_method':'S256','code_challenge':base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).decode().rstrip('='),'claims':json.dumps({'id_token':{'acr':{'essential':True,'values':['clubunio-mobile-mfa']}}})}
  if not strong:params.pop('claims')
  if fresh:params['max_age']='0'
  result=follow(*p.browser_request(browser,p.ISSUER+'/protocol/openid-connect/auth?'+urllib.parse.urlencode(params)),redirect)
  return params,verifier,result
 def consume(params,verifier,result):
  status,html,headers=result;redirect=params['redirect_uri'];location=headers.get('Location','')
  assert status==302 and location.startswith(redirect+'?'),'Expected callback without more challenges: '+params['client_id']+' status='+str(status)+' heading='+str(p.re.findall(r'<h1[^>]*>(.*?)</h1>',html,p.re.S))
  query=urllib.parse.parse_qs(urllib.parse.urlparse(location).query);assert query['state']==[params['state']]
  tokens=exchange({'client_id':params['client_id'],'client_secret':clients[params['client_id']],'grant_type':'authorization_code','code':query['code'][0],'redirect_uri':redirect,'code_verifier':verifier})
  claims=p.verify_identity(tokens['id_token'],keys['keys'],subject,params['nonce'],params['client_id'])
  assert claims.get('acr')=='clubunio-mobile-mfa','Lost MFA assurance'
  refreshed=exchange({'client_id':params['client_id'],'client_secret':clients[params['client_id']],'grant_type':'refresh_token','refresh_token':tokens['refresh_token']})
  refreshed_claims=verify_refresh(refreshed['id_token'],keys['keys'],subject,params['nonce'],params['client_id'])
  assert refreshed_claims.get('acr')==claims['acr'],'Refresh lost MFA'
  report[params['client_id']+'_refresh_preserves_identity_and_mfa']=True
  return claims
 try:
  email='qa-web-sso-'+secrets.token_hex(10)+'@example.invalid';password=secrets.token_urlsafe(32)
  status,_,headers=p.api('POST',users,{'username':email,'email':email,'enabled':True,'emailVerified':True,'firstName':'Synthetic','lastName':'Sso','requiredActions':[]},admin);assert status==201
  subject=headers['Location'].rsplit('/',1)[-1]
  p.api('PUT',users+'/'+subject+'/reset-password',{'type':'password','value':password,'temporary':False},admin)
  params,verifier,result=start('clubunio-sv-sissach-dev',True)
  form=p.LoginForm();form.feed(result[1]);assert form.action,'Missing password challenge'
  result=follow(*p.browser_request(browser,form.action,{'username':email,'password':password,'credentialId':''}),params['redirect_uri'])
  form=p.LoginForm();form.feed(result[1]);assert 'kc-totp-settings-form'in form.actions,'MFA enrollment bypassed'
  raw=form.values['totpSecret'];otp=base64.b32encode(raw.encode()).decode()
  result=follow(*p.browser_request(browser,form.actions['kc-totp-settings-form'],{'totpSecret':raw,'userLabel':'Disposable SSO QA','totp':p.otp_code(otp)}),params['redirect_uri'])
  original=consume(params,verifier,result);report['password_and_otp_signed']=True
  check_clients=['clubunio-sv-sissach-dev','clubunio-verein-dev','clubunio-platform-dev']+[('clubunio-'+kind+'-'+target)for target in targets for kind in ['verein','platform']]
  for client in check_clients:
   params,verifier,result=start(client);claims=consume(params,verifier,result)
   assert claims['auth_time']==original['auth_time'],'SSO unexpectedly changed authentication time'
   report[client+'_sso_without_password_or_otp']=True
  saved_browser=browser
  for target in ['dev']+targets:
   browser=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(CookieJar()),p.NoRedirect())
   params,_,result=start('clubunio-platform-'+target,True,False)
   form=p.LoginForm();form.feed(result[1]);assert form.action,'Platform missing password'
   result=follow(*p.browser_request(browser,form.action,{'username':email,'password':password,'credentialId':''}),params['redirect_uri'])
   form=p.LoginForm();form.feed(result[1]);assert 'kc-otp-login-form'in form.actions,'Platform accepted password without OTP'
   report['platform_'+target+'_mfa_without_claim']=True
  browser=saved_browser
  _,_,result=start('clubunio-sv-sissach-dev',True);form=p.LoginForm();form.feed(result[1]);assert form.action,'Fresh authentication bypassed';report['fresh_authentication_still_forced']=True
  p.api('POST',users+'/'+subject+'/logout',token=admin)
  _,_,result=start('clubunio-sv-sissach-dev');form=p.LoginForm();form.feed(result[1]);assert form.action,'Revoked SSO reused';report['logout_invalidates_sso']=True
  report['ready']=True
 finally:
  if subject:p.api('DELETE',users+'/'+subject,token=admin);report['synthetic_identity_removed']=True
 print(json.dumps(report))

if __name__=='__main__':main()
