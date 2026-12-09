"""Temporary synthetic Keycloak identities; credentials stay in private files, never stdout."""
import base64,importlib.util,json,os,secrets,socket,sys,time,urllib.parse,urllib.request
from pathlib import Path

HOME=Path('/root/clubunio-releases/browser-acceptance-20261204')
SPEC=importlib.util.spec_from_file_location('provider','/root/clubunio-releases/role-mfa-stage-prod-20261203/check-role-mfa-release-provider.py')
p=importlib.util.module_from_spec(SPEC);SPEC.loader.exec_module(p)


def main():
    if os.geteuid()!=0 or socket.getfqdn()!='vps.clubunio.com' or len(sys.argv)!=3:raise RuntimeError('VPS root required')
    env,mode=sys.argv[1:]
    if env not in ['stage','prod'] or mode not in ['prepare','enable','disable']:raise RuntimeError('Invalid scope')
    os.umask(0o077);HOME.mkdir(mode=0o700,exist_ok=True)
    source=p.pg("SELECT json_build_object('secret',c.secret) FROM client c JOIN realm r ON r.id=c.realm_id WHERE r.name='clubunio' AND c.client_id='clubunio-migration-dev' AND c.enabled")
    form=urllib.parse.urlencode({'client_id':'clubunio-migration-dev','client_secret':source['secret'],'grant_type':'client_credentials'}).encode()
    with urllib.request.urlopen(urllib.request.Request(p.ISSUER+'/protocol/openid-connect/token',data=form),timeout=20)as r:token=json.load(r)['access_token']
    users='https://auth.clubunio.com/admin/realms/clubunio/users';path=HOME/('identities-'+env+'.json')
    record=json.loads(path.read_text())if path.exists()else{'target':env,'users':{},'created_at':time.time()}
    if record['target']!=env:raise RuntimeError('Wrong identity file')
    for role in ['office','lead','coach','parent','child']:
        username='qa-browser-'+env+'-'+role+'-20261204@example.invalid'
        if role not in record['users']:
            if mode!='prepare':raise RuntimeError('Incomplete preparation')
            _,existing,_=p.api('GET',users+'?'+urllib.parse.urlencode({'username':username,'exact':'true'}),token=token)
            if existing:raise RuntimeError('Unowned identity collision')
            password=secrets.token_urlsafe(32);raw=secrets.token_hex(16)
            credentials=[{'type':'password','value':password,'temporary':False}]
            if role in ['office','lead']:
                credentials.append({'type':'otp','userLabel':'Temporary isolated QA','secretData':json.dumps({'value':raw}),
                    'credentialData':json.dumps({'subType':'totp','digits':6,'counter':0,'period':30,'algorithm':'HmacSHA1'})})
            _,_,headers=p.api('POST',users,{'username':username,'email':username,'emailVerified':True,'enabled':False,
                'firstName':'QA','lastName':role,'requiredActions':[],'credentials':credentials},token)
            record['users'][role]={'username':username,'password':password,'subject':headers['Location'].rsplit('/',1)[-1],
                'otp_base32':base64.b32encode(raw.encode()).decode()if role in ['office','lead']else None}
            path.write_text(json.dumps(record,indent=2));path.chmod(0o600)
        u=record['users'][role]
        _,identity,_=p.api('GET',users+'/'+u['subject'],token=token)
        if identity['username']!=username:raise RuntimeError('Identity ownership mismatch')
        _,creds,_=p.api('GET',users+'/'+u['subject']+'/credentials',token=token)
        if role in ['office','lead'] and 'otp' not in [c['type']for c in creds]:raise RuntimeError('Prepared MFA factor missing')
        if mode!='prepare':
            p.api('PUT',users+'/'+u['subject'],{'enabled':mode=='enable'},token)
            if mode=='disable':p.api('POST',users+'/'+u['subject']+'/logout',token=token)
    state={'prepare':'prepared_disabled','enable':'enabled','disable':'disabled'}[mode]
    if mode=='prepare':
        record['state']=state;path.write_text(json.dumps(record,indent=2));path.chmod(0o600)
    else:
        (HOME/('identity-state-'+env+'.json')).write_text(json.dumps({'state':state,'checked_at':time.time()}))
    print(json.dumps({'target':env,'identities':len(record['users']),'state':state,'messages_sent':0}))


if __name__=='__main__':main()
