"""Offline synthetic signed ID tokens in the isolated Stage operator only."""
from unittest.mock import patch
import json
import time

import jwt
from cryptography.hazmat.primitives.asymmetric import rsa
from clubunio_accounting import sso, policy
from clubunio_accounting.binding import CLIENT, ENV, PUBLIC_HOST


def verify_identity():
    if ENV!='stage':
        raise ValueError('synthetic identity restricted to Stage')
    key=rsa.generate_private_key(public_exponent=65537,key_size=2048)
    jwk=json.loads(jwt.algorithms.RSAAlgorithm.to_jwk(key.public_key()))
    jwk.update(kid='stage',alg='RS256')
    now=int(time.time())
    claims=dict(sub='synthetic',iss=sso.ISSUER,aud=CLIENT,azp=CLIENT,nonce='n',
                exp=now+120,iat=now,acr=sso.MFA_ACR)
    tx={'verifier':'test','nonce':'n'}
    creds={'client_id':CLIENT,'client_secret':'ephemeral'}
    for changes in [{},{'acr':'0'},{'acr':None},{'iss':'invalid'},{'aud':'wrong-client'},
                    {'azp':'another'},{'nonce':'no'},{'exp':now-120}]:
        token=jwt.encode({**claims,**changes},key,algorithm='RS256',headers={'kid':'stage'})
        with patch.object(sso,'private_json',side_effect=[{'id_token':token},{'keys':[jwk]}]):
            try:
                received=sso.exchange_claims(PUBLIC_HOST,creds,tx,'synthetic-code')
                if changes or received!=claims:
                    raise RuntimeError('unexpected token acceptance')
            except sso.AccessDenied:
                if not changes:
                    raise
    for role in policy.PROFILES:
        modules=policy.allowed([role])
        if 'Setup' in modules or policy.landing({'roles':[role]})=='/desk/setup/home':
            raise ValueError('setup visible')
    if policy.allowed(['sales','purchase'])!={'Selling','Buying'}:
        raise ValueError('combined roles')
    f=policy.frappe
    if f.conf.get('clubunio_sealed'):
        for operation in ('before_insert','on_trash','before_rename'):
            try:
                policy.company_guard(f._dict(name='Other'),operation)
            except f.PermissionError:
                pass
            else:
                raise ValueError('unprotected company')
        for dt in ('Company','Print Format','Letter Head','Email Template'):
            with patch.object(f,'get_roles',return_value=['Sales User']):
                if policy.setup_permission(f._dict(doctype=dt),user='clubunio-oidc-test',ptype='write'):
                    raise ValueError('setup write')
        if not f.conf.get('disable_password_login') or not f.conf.get('pause_scheduler'):
            raise ValueError('authentication boundary')
    try:
        policy.selected({'roles':['invalid']})
    except Exception as exc:
        if not isinstance(exc,policy.frappe.PermissionError):
            raise
    else:
        raise ValueError('role validation')
    print('Synthetic OIDC: 8 claims cases; module checks passed')
