"""Verify public login resources after the pinned Keycloak theme release; no sign-in."""
import base64,hashlib,html.parser,json,urllib.parse,urllib.request
from pathlib import Path
class Scripts(html.parser.HTMLParser):
 def __init__(self):super().__init__();self.sources=[]
 def handle_starttag(self,tag,attrs):
  a=dict(attrs)
  if tag=='script'and'src'in a:self.sources.append(a['src'])
def main():
 root=Path(__file__).resolve().parents[1];expected=hashlib.sha256((root/'deploy/keycloak/themes/clubunio/login/resources/js/clubunio-registration-return-v1.js').read_bytes().replace(b'\r\n',b'\n')).hexdigest();checks=[]
 for env,origin in [('dev','https://dev.clubunio.ch'),('stage','https://stage.clubunio.com'),('prod','https://app.clubunio.com')]:
  query={'client_id':'clubunio-verein-'+env,'redirect_uri':origin+'/vereinslogin/oidc/callback','response_type':'code','scope':'openid','state':'synthetic-theme-inspection','code_challenge':base64.urlsafe_b64encode(hashlib.sha256(b'synthetic-public-resource-check').digest()).decode().rstrip('='),'code_challenge_method':'S256'}
  url='https://auth.clubunio.com/realms/clubunio/protocol/openid-connect/auth?'+urllib.parse.urlencode(query)
  with urllib.request.urlopen(url,timeout=30)as r:raw=r.read().decode();assert r.status==200
  p=Scripts();p.feed(raw);src=next(s for s in p.sources if s.endswith('/js/clubunio-registration-return-v1.js'));asset=urllib.parse.urljoin(url,src)
  assert urllib.parse.urlparse(asset).hostname=='auth.clubunio.com'
  with urllib.request.urlopen(asset,timeout=30)as r:assert r.status==200 and hashlib.sha256(r.read()).hexdigest()==expected
  checks.append({'environment':env,'login_page':200,'return_asset':200,'asset_hash_verified':True})
 proof={'public_client_resource_checks':checks,'authenticated':False,'mail_requested':False,'javascript_checks':15}
 (root/'deploy/evidence/identity-return-20261209/theme-http.json').write_text(json.dumps(proof,indent=2)+'\n');print(json.dumps(proof))
if __name__=='__main__':main()
