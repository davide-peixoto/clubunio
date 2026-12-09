"""Read-only return checks and synthetic unknown signups (must create no identity)."""
import json,sys,urllib.request,urllib.error,uuid
from pathlib import Path
class NoRedirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,*args,**kwargs):return None
def main():
 env=sys.argv[1];origin={'dev':'https://dev.clubunio.ch','stage':'https://stage.clubunio.com','prod':'https://app.clubunio.com'}[env];club={'dev':4,'stage':3,'prod':12}[env]
 result=[];opener=urllib.request.build_opener(NoRedirect)
 for locale in ['de','en']:
  req=urllib.request.Request(origin+'/vereinslogin/oidc/callback',headers={'Accept-Language':locale})
  try:opener.open(req,timeout=30);raise AssertionError('Bare callback must redirect')
  except urllib.error.HTTPError as e:
   assert e.code==302;target=e.headers['Location'];assert target.startswith(origin+'/app/registration/return?')and'club='+str(club)in target and'locale='+locale in target
  with urllib.request.urlopen(target,timeout=30)as r:
   html=r.read().decode();assert r.status==200 and'://registration?origin='in html and'club='+str(club)in html and'nonce='in html and'no-store'in r.headers['Cache-Control']and r.headers['Referrer-Policy']=='no-referrer'
   assert'ClubUnio öffnen'in html if locale=='de'else'Open ClubUnio'in html
  try:urllib.request.urlopen(target+'&next=https%3A%2F%2Fevil.invalid',timeout=30);raise AssertionError('Modified signature accepted')
  except urllib.error.HTTPError as e:assert e.code==403
  email='identity-return-qa-'+uuid.uuid4().hex+'@example.invalid'
  data={'email':email,'first_name':'Unknown','last_name':'Identity','password':uuid.uuid4().hex,'request_key':str(uuid.uuid4())}
  req=urllib.request.Request(origin+'/api/mobile/v1/public/identity/clubs/'+str(club)+'/register',data=json.dumps(data).encode(),headers={'Content-Type':'application/json','Accept':'application/json','Accept-Language':locale})
  with urllib.request.urlopen(req,timeout=30)as r:
   reply=json.load(r);assert r.status==200 and reply['data']['accepted']
  result.append({'locale':locale,'bare_callback':302,'signed_page':200,'modified_link':403,'unknown_registration':200})
 with urllib.request.urlopen(origin+'/up',timeout=30)as r:assert r.status==200
 proof={'target':env,'tenant_id':club,'http_checks':result,'health':200,'synthetic_unknown_email':True,'real_signup_or_mail_requested':False}
 out=Path(__file__).resolve().parents[1]/'deploy/evidence/identity-return-20261209';out.mkdir(parents=True,exist_ok=True);(out/(env+'-http.json')).write_text(json.dumps(proof,indent=2)+'\n');print(json.dumps(proof))
if __name__=='__main__':main()
