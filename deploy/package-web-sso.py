"""Build an isolated SSO payload by merging only named changes with native sources."""
import base64,hashlib,json,shlex,subprocess,sys,tempfile
from pathlib import Path
NAMES=['app/ClubUnio/Http/PlatformOidcController.php','app/ClubUnio/Http/RequireStrongWebSession.php','app/ClubUnio/Services/KeycloakCodeExchange.php','app/ClubUnio/Services/KeycloakWebAssurance.php','app/ClubUnio/Services/KeycloakWebActivity.php','app/Providers/Filament/ClubUnioPanelProvider.php','config/session.php','config/clubunio-web-sso.php','routes/web.php','resources/views/clubunio/portal/layout.blade.php','resources/views/clubunio/platform/layout.blade.php','resources/views/clubunio/session-activity.blade.php','public/js/clubunio-session-activity.js']
def native_controller(current, base, local):
 if "'fresh_authentication'" in current:
  return add_native_portal(current).encode()
 def once(old,new):
  nonlocal current
  assert current.count(old)==1,'Unrecognized native controller anchor'
  current=current.replace(old,new)
 once('        $state = bin2hex(random_bytes(32));', '        $freshAuthentication = $invitation !== null || $pair !== null || $platformMigration || $stepUp !== null;\n        $state = bin2hex(random_bytes(32));')
 once("'step_up' => $stepUp,", "'step_up' => $stepUp, 'fresh_authentication' => $freshAuthentication,")
 once("'max_age' => 0,", "...($freshAuthentication || ! config('clubunio-web-sso.enabled', false) ? ['max_age' => 0] : []),")
 once("$claims = app(KeycloakCodeExchange::class)->verify($config, $code, $pending['verifier'], $pending['nonce']);", "$exchange = app(KeycloakCodeExchange::class);\n        $claims = $exchange->verify($config, $code, $pending['verifier'], $pending['nonce']);\n        $webTokens = $exchange instanceof KeycloakCodeExchange ? $exchange->webTokens() : null;")
 old=base[base.index('        $clubMfa = $club && KeycloakMobileAssurance::accepts'):base.index("        if ($club && ($pending['platformMigration']")]
 new=local[local.index("        $freshAuthentication = ($pending['fresh_authentication']"):local.index("        if ($club && ($pending['platformMigration']")]
 # Preserve the native portal branch's variable names, now bound to checked assurance.
 new=new.replace('        $clubMfa = $club && $acceptedMfa;', '        $clubMfa = $club && $acceptedMfa;\n        $webMfa = $clubMfa;\n        $local = app(AccountSecurity::class);')
 once(old,new)
 assert current.count('min($claims->exp + 1800, time() + 1800)')==3
 current=current.replace('min($claims->exp + 1800, time() + 1800)','KeycloakWebAssurance::expires($claims)')
 for guard in ["'platform'","'portal'","$config['guard']"]:
  old="$request->session()->put("+(guard+".'.oidc.assurance'" if guard=="$config['guard']"else guard[:-1]+".oidc.assurance'")+", $assurance);"
  # Match the exact already-reviewed canonical source statement instead of guessing indentation.
  if guard=="$config['guard']":old="$request->session()->put($config['guard'].'.oidc.assurance', $assurance);"
  else:old="$request->session()->put("+guard[:-1]+".oidc.assurance', $assurance);"
  once(old,old+chr(10)+'        '+chr(92)+'App'+chr(92)+'ClubUnio'+chr(92)+'Services'+chr(92)+'KeycloakWebActivity::remember($request, '+guard+', $webTokens);')
 return add_native_portal(current).encode()

def add_native_portal(current):
 anchor=chr(92)+'App'+chr(92)+'ClubUnio'+chr(92)+'Services'+chr(92)+"KeycloakWebActivity::remember($request, 'portal', $webTokens);"
 if "$request->session()->put('portal.oidc.account',"not in current:
  assert current.count(anchor)==1
  current=current.replace(anchor,anchor+"\n            $request->session()->put('portal.oidc.account', (int) $actor->id);\n            $request->session()->put('portal.oidc.subject', $claims->sub);\n            $request->session()->put('portal.oidc.origin', $config['origin']);\n            $request->session()->put('portal.oidc.expires', KeycloakWebAssurance::expires($claims));")
 return current

def main():
 env=sys.argv[1];assert env in ['dev','stage','prod'];host='admin@svs-pi-server'if env=='dev'else'root@vps.clubunio.com'
 root='/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1'if env=='dev'else'/home/runcloud/webapps/ClubUnio'+env.capitalize()
 home='/root/clubunio-releases/web-sso-'+env+'-20261202'
 def ssh(command,data=None):return subprocess.check_output(['ssh','-o','BatchMode=yes',host,command],input=data)
 scan="import base64,json,hashlib;from pathlib import Path;r=Path("+repr(root)+");ns="+repr(NAMES)+";print(json.dumps({'files':{n:base64.b64encode((r/n).read_bytes()).decode()if(r/n).is_file()else None for n in ns},'protected':{n:hashlib.sha256((r/n).read_bytes()).hexdigest()for n in ['.env','bootstrap/cache/config.php','composer.lock']}}))"
 prefix='sudo -n 'if env=='dev'else''
 remote=json.loads(ssh(prefix+'python3 -c '+shlex.quote(scan)))
 payload={'environment':env,'root':root,'files':{},'protected':remote['protected']}
 with tempfile.TemporaryDirectory(prefix='clubunio-sso-merge-')as temp:
  for name,encoded in remote['files'].items():
   current=base64.b64decode(encoded)if encoded is not None else None
   after=Path(name).read_bytes().replace(b'\r\n',b'\n')
   base=subprocess.run(['git','show','HEAD:'+name],capture_output=True)
   if current is not None and base.returncode==0:
    paths=[Path(temp)/x for x in ['current','base','local']]
    for path,data in zip(paths,[current.replace(b'\r\n',b'\n'),base.stdout.replace(b'\r\n',b'\n'),after]):path.write_bytes(data)
    merge=subprocess.run(['git','merge-file','-p',*map(str,paths)],capture_output=True)
    if merge.returncode and name=='app/ClubUnio/Http/PlatformOidcController.php' and env=='dev' and b"'fresh_authentication'"in current:
     after=add_native_portal(current.decode().replace('\r\n','\n')).encode()
     assert after==Path(name).read_bytes().replace(b'\r\n',b'\n'),'Unexpected DEV controller divergence'
    elif merge.returncode and name=='app/ClubUnio/Http/PlatformOidcController.php' and env!='dev':
     after=native_controller(current.decode().replace('\r\n','\n'),base.stdout.decode().replace('\r\n','\n'),after.decode())
    elif merge.returncode and name=='app/ClubUnio/Http/RequireStrongWebSession.php' and env!='dev':
     native=current.decode().replace('\r\n','\n').replace('return $next($request);','return $this->next($request, $next);')
     method=after.decode()[after.decode().index('    private function next('):after.decode().rfind('}')]
     after=(native[:native.index('    private function next(')]+method+'}\n'if 'private function next('in native else native[:native.rfind('}')]+method+'}\n').encode()
    elif merge.returncode and name=='app/ClubUnio/Services/KeycloakCodeExchange.php' and b'private ?array $webTokens'in current:
     known=current.decode().replace('\r\n','\n')
     if '$this->webTokens = null;'not in known:known=known.replace("        $endpoint = $config['issuer']", "        $this->webTokens = null;\n        $endpoint = $config['issuer']",1)
     known=known.replace("if (is_string($refresh) && strlen($refresh)","if (is_string($refresh) && $refresh !== '' && strlen($refresh)")
     assert known.encode()==after,'Unrecognized deployed token verifier'
    elif merge.returncode and name=='app/ClubUnio/Services/KeycloakCodeExchange.php':
     old=base.stdout.decode().replace('\r\n','\n')
     method=old[old.index('    /** Same restricted'):old.rfind('}')]
     inline="$rsa = array_values(array_filter($keys['keys'] ?? [], fn ($key) => is_array($key)\n                && ($key['kty'] ?? null) === 'RSA' && ($key['alg'] ?? 'RS256') === 'RS256'\n                && ($key['use'] ?? 'sig') === 'sig'));\n            $claims = JWT::decode($token, JWK::parseKeySet(['keys' => $rsa], 'RS256'));"
     old=old.replace('$claims = self::decodeSignedToken($token, $keys);',inline).replace('\n'+method,'')
     assert current.replace(b'\r\n',b'\n').strip()==old.encode().strip(),'Unrecognized native token verifier'
    else:
     assert merge.returncode==0,'Native merge conflict: '+name
     after=merge.stdout
   elif current is not None:assert current.replace(b'\r\n',b'\n')==after,'Unexpected existing new file'
   if env!='dev'and name=='app/ClubUnio/Http/RequireStrongWebSession.php':
    text=after.decode();old="(config('clubunio-verein-oidc.subjects')[$subject] ?? null) === (int) $actor->id"
    if old in text:
     assert text.count(old)==1
     text=text.replace(old,"(config('clubunio-verein-oidc.subjects')[$subject] ?? (config('clubunio-verein-oidc.invites_enabled') ? app(KeycloakAccountLinks::class)->accountId(config('clubunio-verein-oidc.issuer'), $subject) : null)) === (int) $actor->id")
    after=text.encode()
   payload['files'][name]={'before':hashlib.sha256(current).hexdigest()if current is not None else None,'after':hashlib.sha256(after).hexdigest(),'content':base64.b64encode(after).decode()}
 data=json.dumps(payload).encode();bundle=base64.b64encode(data).decode();installer=base64.b64encode(Path('deploy/install-web-sso.py').read_bytes()).decode()
 command="import base64,os;from pathlib import Path;os.umask(0o077);p=Path("+repr(home)+");p.mkdir(parents=True,exist_ok=True);(p/'payload.json').write_bytes(base64.b64decode("+repr(bundle)+"));(p/'install-web-sso.py').write_bytes(base64.b64decode("+repr(installer)+"))"
 # Input contains own source/config defaults only; no environment contents or secrets.
 ssh(prefix+'python3 -',command.encode())
 print(json.dumps({'environment':env,'root':root,'files':len(NAMES),'home':home,'payload_sha256':hashlib.sha256(data).hexdigest()}))
if __name__=='__main__':main()
