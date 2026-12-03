"""Exercise an explicitly allowed Stage/PROD client with one disposable identity; never sends mail.

Run as root on the identity VPS. Secrets stay in process memory. Requires the
system cryptography package. This does not change client configuration or roles.
"""
import base64
import argparse
from http.cookiejar import CookieJar
from html.parser import HTMLParser
import hashlib
import json
import os
import secrets
import socket
import struct
import time
import hmac
import re
import traceback
from pathlib import Path
import subprocess
import urllib.error
import urllib.parse
import urllib.request
from cryptography.hazmat.primitives.asymmetric import rsa, padding
from cryptography.hazmat.primitives import hashes

ISSUER = 'https://auth.clubunio.com/realms/clubunio'
CLIENT = 'clubunio-verein-stage'
REDIRECTS = {
    'clubunio-verein-stage': 'https://stage.clubunio.com/vereinslogin/oidc/callback',
    'clubunio-platform-stage': 'https://stage.clubunio.com/platform/oidc/callback',
    'clubunio-verein-prod': 'https://app.clubunio.com/vereinslogin/oidc/callback',
    'clubunio-platform-prod': 'https://app.clubunio.com/platform/oidc/callback',
}
RELEASE_CLIENTS = tuple(REDIRECTS)


def pg(statement):
    r = subprocess.run(['runuser', '-u', 'postgres', '--', 'psql', '-X', '-At', '-v', 'ON_ERROR_STOP=1', '-d', 'keycloak'], input=statement.encode(), capture_output=True)
    if r.returncode:
        raise RuntimeError('Identity metadata read failed')
    return json.loads(r.stdout)


def api(method, url, data=None, token=None):
    headers = {'Accept': 'application/json'}
    if token:
        headers['Authorization'] = 'Bearer ' + token
    body = None
    if data is not None:
        headers['Content-Type'] = 'application/json'
        body = json.dumps(data).encode()
    try:
        with urllib.request.urlopen(urllib.request.Request(url, data=body, headers=headers, method=method), timeout=15) as r:
            raw = r.read()
            return r.status, json.loads(raw) if raw else None, r.headers
    except urllib.error.HTTPError as error:
        raise RuntimeError('Identity API HTTP ' + str(error.code)) from None


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


class LoginForm(HTMLParser):
    action = None

    def __init__(self):
        super().__init__()
        self.forms = []
        self.inputs = []
        self.values = {}
        self.actions = {}

    def handle_starttag(self, tag, attrs):
        values = dict(attrs)
        if tag == 'form' and values.get('id') == 'kc-form-login':
            self.action = values.get('action')
        if tag == 'form':
            self.forms.append(values.get('id'))
            self.actions[values.get('id')] = values.get('action')
        if tag == 'input' and values.get('name'):
            self.inputs.append(values['name'])
            self.values[values['name']] = values.get('value', '')


def decode64(value):
    return base64.urlsafe_b64decode(value + '=' * (-len(value) % 4))


def verify_identity(identity, keys, subject, nonce, client):
    header, payload, signature = identity.split('.')
    metadata = json.loads(decode64(header))
    assert metadata['alg'] == 'RS256', 'Unexpected token algorithm'
    key = next(key for key in keys if key['kid'] == metadata['kid'] and key['kty'] == 'RSA')
    public = rsa.RSAPublicNumbers(int.from_bytes(decode64(key['e']), 'big'), int.from_bytes(decode64(key['n']), 'big')).public_key()
    public.verify(decode64(signature), (header + '.' + payload).encode(), padding.PKCS1v15(), hashes.SHA256())
    claims = json.loads(decode64(payload))
    assert claims['iss'] == ISSUER and claims['sub'] == subject and claims['nonce'] == nonce
    audience = claims['aud'] if isinstance(claims['aud'], list) else [claims['aud']]
    assert client in audience and claims.get('azp', client) == client
    assert claims['exp'] > time.time() and claims['iat'] <= time.time() + 30
    assert abs(time.time() - claims['auth_time']) < 120, 'Expected fresh authentication'
    return claims


def otp_code(secret, timestamp=None):
    counter = int((time.time() if timestamp is None else timestamp) // 30)
    secret = secret.replace(' ', '').upper()
    digest = hmac.new(base64.b32decode(secret + '=' * (-len(secret) % 8)), struct.pack('>Q', counter), hashlib.sha1).digest()
    offset = digest[-1] & 15
    return str((int.from_bytes(digest[offset:offset + 4], 'big') & 0x7fffffff) % 1000000).zfill(6)


def browser_request(client, url, values=None):
    body = urllib.parse.urlencode(values).encode() if values is not None else None
    try:
        response = client.open(urllib.request.Request(url, data=body), timeout=20)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        return response.status, response.read().decode(), response.headers


def main():
    arguments = argparse.ArgumentParser()
    arguments.add_argument('--client', choices=RELEASE_CLIENTS, default=CLIENT)
    client_id = arguments.parse_args().client
    redirect = REDIRECTS[client_id]
    platform = client_id.startswith('clubunio-platform-')
    assert os.geteuid() == 0 and socket.getfqdn() == 'vps.clubunio.com'
    os.umask(0o077)
    clients = pg("SELECT json_agg(json_build_object('client',c.client_id,'secret',c.secret)) FROM client c JOIN realm r ON r.id=c.realm_id WHERE r.name='clubunio' AND c.client_id IN ('clubunio-migration-dev','clubunio-verein-stage','clubunio-platform-stage','clubunio-verein-prod','clubunio-platform-prod') AND c.enabled")
    clients = {row['client']: row['secret'] for row in clients}
    form = urllib.parse.urlencode({'client_id': 'clubunio-migration-dev', 'client_secret': clients['clubunio-migration-dev'], 'grant_type': 'client_credentials'}).encode()
    with urllib.request.urlopen(urllib.request.Request(ISSUER + '/protocol/openid-connect/token', data=form), timeout=15) as r:
        token = json.load(r)['access_token']
    users = ISSUER.replace('/realms/', '/admin/realms/') + '/users'
    email = 'qa-role-mfa-' + secrets.token_hex(10) + '@example.invalid'
    password = secrets.token_urlsafe(32)
    subject = None
    _, keyset, _ = api('GET', ISSUER + '/protocol/openid-connect/certs')
    report = {'client': client_id, 'environment': client_id.rsplit('-', 1)[-1], 'messages_sent': False}
    otp_secret = None
    try:
        status, _, headers = api('POST', users, {'username': email, 'email': email, 'enabled': True,
            'emailVerified': True, 'firstName': 'Synthetic', 'lastName': 'RoleMfa', 'requiredActions': []}, token)
        assert status == 201
        subject = headers['Location'].rsplit('/', 1)[-1]
        api('PUT', users + '/' + subject + '/reset-password', {'type': 'password', 'value': password, 'temporary': False}, token)
        for scenario in (['enroll', 'mfa'] if platform else ['basic', 'enroll', 'mfa']):
            if scenario == 'mfa':
                # Realm rejects reuse, including the code consumed by enrollment.
                time.sleep(30 - time.time() % 30 + 0.5)
            strong = scenario != 'basic'
            browser = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(CookieJar()), NoRedirect())
            verifier = secrets.token_urlsafe(48)
            params = {'client_id': client_id, 'redirect_uri': redirect, 'response_type': 'code', 'scope': 'openid',
                'nonce': secrets.token_hex(16), 'state': secrets.token_hex(16), 'max_age': '0',
                'code_challenge_method': 'S256', 'code_challenge': base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).decode().rstrip('=')}
            if strong:
                params['claims'] = json.dumps({'id_token': {'acr': {'essential': True, 'values': ['clubunio-mobile-mfa']}}})
            status, html, _ = browser_request(browser, ISSUER + '/protocol/openid-connect/auth?' + urllib.parse.urlencode(params))
            assert status == 200
            parser = LoginForm()
            parser.feed(html)
            assert parser.action and parser.action.startswith(ISSUER + '/login-actions/'), 'Expected password challenge'
            if scenario == ('enroll' if platform else 'basic'):
                status, html, _ = browser_request(browser, parser.action, {'username': email, 'password': secrets.token_urlsafe(32), 'credentialId': ''})
                rejected = LoginForm()
                rejected.feed(html)
                assert status == 200 and rejected.action and rejected.action.startswith(ISSUER + '/login-actions/'), 'Invalid password accepted'
                report['invalid_password_rejected'] = True
                parser = rejected
            status, html, headers = browser_request(browser, parser.action, {'username': email, 'password': password, 'credentialId': ''})
            location = headers.get('Location', '')
            for _ in range(6):
                if status != 302 or location.startswith(redirect + '?'):
                    break
                assert location.startswith(ISSUER + '/'), 'Unexpected authentication redirect origin'
                status, html, headers = browser_request(browser, location)
                location = headers.get('Location', '')
            next_form = LoginForm()
            next_form.feed(html)
            reached_callback = status == 302 and location.startswith(redirect + '?')
            if strong:
                assert not reached_callback and status == 200, 'Strong login bypassed factor'
                form_id = 'kc-totp-settings-form' if scenario == 'enroll' else 'kc-otp-login-form'
                assert form_id in next_form.actions, 'Expected factor challenge'
                action = next_form.actions[form_id]
                assert action.startswith(ISSUER + '/login-actions/')
                report['strong_requires_factor' if scenario == 'enroll' else 'configured_factor_required'] = True
                if platform and scenario == 'enroll':
                    report['platform_requested_mfa_requires_factor'] = True
                if scenario == 'enroll':
                    raw_secret = next_form.values['totpSecret']
                    otp_secret = base64.b32encode(raw_secret.encode()).decode()
                    values = {'totpSecret': raw_secret, 'userLabel': 'Disposable release QA', 'totp': otp_code(otp_secret)}
                else:
                    wrong = str((int(otp_code(otp_secret)) + 111111) % 1000000).zfill(6)
                    status, html, headers = browser_request(browser, action, {'otp': wrong})
                    rejected = LoginForm()
                    rejected.feed(html)
                    assert status == 200 and form_id in rejected.actions, 'Invalid factor accepted'
                    report['invalid_factor_rejected'] = True
                    action = rejected.actions[form_id]
                    assert action.startswith(ISSUER + '/login-actions/')
                    values = {'otp': otp_code(otp_secret)}
                status, html, headers = browser_request(browser, action, values)
                location = headers.get('Location', '')
                for _ in range(6):
                    if status != 302 or location.startswith(redirect + '?'):
                        break
                    assert location.startswith(ISSUER + '/')
                    status, html, headers = browser_request(browser, location)
                    location = headers.get('Location', '')
                reached_callback = status == 302 and location.startswith(redirect + '?')
            if not reached_callback:
                diagnostic = LoginForm()
                diagnostic.feed(html)
                errors = re.findall(r'<(?:span|div)[^>]*id="(?:input-error[^" ]*|kc-error-message)"[^>]*>(.*?)</(?:span|div)>', html, re.S)
                errors = [re.sub('<[^>]+>', '', error).strip() for error in errors]
                raise RuntimeError('Authentication did not finish: ' + scenario + ' HTTP ' + str(status) + ' forms=' + str(diagnostic.forms) + ' fields=' + str(diagnostic.inputs) + ' errors=' + str(errors))
            if reached_callback:
                query = urllib.parse.parse_qs(urllib.parse.urlparse(location).query)
                assert query.get('state') == [params['state']]
                form = urllib.parse.urlencode({'client_id': client_id, 'client_secret': clients[client_id], 'grant_type': 'authorization_code',
                    'code': query['code'][0], 'redirect_uri': redirect, 'code_verifier': verifier}).encode()
                with urllib.request.urlopen(urllib.request.Request(ISSUER + '/protocol/openid-connect/token', data=form), timeout=15) as r:
                    identity = json.load(r)['id_token']
                claims = verify_identity(identity, keyset['keys'], subject, params['nonce'], client_id)
                report[scenario + '_signed_claims_valid'] = True
                report[scenario + '_acr'] = claims.get('acr')
                if strong:
                    allowed = ['2', 'clubunio-mobile-mfa'] if platform and scenario == 'enroll' else ['clubunio-mobile-mfa']
                    assert claims.get('acr') in allowed, 'Missing strong assurance'
                    report[scenario + '_completed'] = True
                else:
                    report['basic_password_only'] = True
                    report['basic_is_not_mfa'] = claims.get('acr') == '1'
        required = ['platform_requested_mfa_requires_factor'] if platform else ['basic_password_only', 'basic_is_not_mfa']
        report['ready'] = all(report.get(key) is True for key in required + ['invalid_password_rejected', 'strong_requires_factor', 'configured_factor_required', 'invalid_factor_rejected', 'enroll_completed', 'mfa_completed'])
    finally:
        if subject:
            api('DELETE', users + '/' + subject, token=token)
            report['synthetic_identity_removed'] = True
    if report.get('ready'):
        report['checked_at'] = time.time()
        home = Path('/root/clubunio-releases/role-mfa-stage-prod-20261203')
        home.mkdir(mode=0o700, exist_ok=True)
        (home / ('provider-' + client_id + '.json')).write_text(json.dumps(report, indent=2))
    print(json.dumps(report))
    return 0 if report.get('ready') else 2


if __name__ == '__main__':
    try:
        raise SystemExit(main())
    except Exception as error:
        print(json.dumps({'ready': False, 'error': str(error) if isinstance(error, (AssertionError, RuntimeError)) else type(error).__name__, 'lines': [frame.lineno for frame in traceback.extract_tb(error.__traceback__) if frame.filename == __file__]}))
        raise SystemExit(1)
