"""A disposable Stage IdP on the synthetic club network. No published ports."""
import base64, json, os, secrets, socket, subprocess, uuid
from pathlib import Path

name='cu-master-qa-keycloak'
network='cu-erp-stage-960126_default'
host='identity.cu-stage.test'
root=Path('/opt/cu-master-qa/idp-check')
image='sha256:7ffd007a957c14f968512e36a61ea99d4cda822f9a7a1a187a962b1da6765ad6'
flow='b22f51e8-819d-4735-b3f1-13f3577d9fa5'


def run(*args,**kwargs):
    return subprocess.run(args,capture_output=True,check=True,**kwargs).stdout


def fixture():
    alias='clubunio-web-sso-1h-v2'
    def execute(typ,priority,requirement='REQUIRED',child=False,config=None):
        obj=dict(authenticatorFlow=child,priority=priority,requirement=requirement,userSetupAllowed=False)
        obj['flowAlias' if child else 'authenticator']=typ
        if config:
            obj['authenticatorConfig']=config
        return obj
    def group(label,steps,top=False):
        return dict(id=flow if top else str(uuid.uuid4()),alias=label,providerId='basic-flow',
                    topLevel=top,builtIn=False,authenticationExecutions=steps)
    steps=[group(alias,[execute('auth-cookie',0,'ALTERNATIVE'),execute('club-login',1,'ALTERNATIVE',True)],True),
           group('club-login',[execute('password',0,'CONDITIONAL',True),execute('second-factor',1,'CONDITIONAL',True)])]
    configs=[]
    for level,label,provider in [(1,'password','auth-username-password-form'),(2,'second-factor','auth-otp-form')]:
        configs.append(dict(alias=label,config={'loa-condition-level':str(level),'loa-max-age':'36000'}))
        steps.append(group(label,[execute('conditional-level-of-authentication',0,config=label),execute(provider,1)]))
    return dict(realm='clubunio',enabled=True,sslRequired='all',registrationAllowed=False,
                browserFlow=alias,authenticationFlows=steps,authenticatorConfig=configs,
                otpPolicyAlgorithm='HmacSHA1',otpPolicyType='totp',otpPolicyDigits=6,otpPolicyPeriod=30)


def main():
    if socket.gethostname().split('.')[0]!='svs-pi-server' or Path.cwd()!=root or os.getuid()!=1000:
        raise RuntimeError('Stage only')
    if run('docker','network','inspect',network,'--format','{{.Internal}}').strip()!=b'true':
        raise RuntimeError('private network required')
    os.umask(0o077)
    p=root/'private'
    p.mkdir(exist_ok=True)
    if (p/'service').exists():
        raise RuntimeError('previous test exists')
    (p/'realm.json').write_text(json.dumps(fixture()))
    run('openssl','req','-x509','-newkey','rsa:3072','-nodes','-subj','/CN='+host,
        '-addext','subjectAltName=DNS:'+host,'-days','2','-keyout',str(p/'server.key'),'-out',str(p/'server.crt'))
    secret=secrets.token_urlsafe(48)
    (p/'service').write_text(secret)
    env=dict(os.environ,KC_BOOTSTRAP_ADMIN_CLIENT_SECRET=secret)
    run('docker','run','-d','--pull','never','--network',network,'--network-alias',host,'--name',name,
        '--memory','1200m','--user','1000:0','-e','KC_BOOTSTRAP_ADMIN_CLIENT_ID=stage-fixture',
        '-e','KC_BOOTSTRAP_ADMIN_CLIENT_SECRET','-v',str(p/'realm.json')+':/opt/keycloak/data/import/clubunio-realm.json:ro',
        '-v',str(p/'server.key')+':/tmp/qa.key:ro','-v',str(p/'server.crt')+':/tmp/qa.crt:ro',
        image,'start','--import-realm','--hostname=https://'+host+':8443','--http-enabled=false',
        '--https-certificate-file=/tmp/qa.crt','--https-certificate-key-file=/tmp/qa.key',
        '--cache=local','--db=dev-file',env=env)
    print('private IdP started')


if __name__=='__main__':
    main()
