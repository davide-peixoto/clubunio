"""Read existing DEV client flow using one disposable identity; never sends mail."""
import base64
from http.cookiejar import CookieJar
from html.parser import HTMLParser
import hashlib
import json
import os
from pathlib import Path
import secrets
import socket
import subprocess
import urllib.error
import urllib.parse
import urllib.request

ISSUER = 'https://auth.clubunio.com/realms/clubunio'
CLIENT = 'clubunio-verein-dev'
REDIRECT = 'https://dev.clubunio.ch/vereinslogin/oidc/callback'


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

    def handle_starttag(self, tag, attrs):
        values = dict(attrs)
        if tag == 'form' and values.get('id') == 'kc-form-login':
            self.action = values.get('action')
        if tag == 'form':
            self.forms.append(values.get('id'))
        if tag == 'input' and values.get('name'):
            self.inputs.append(values['name'])


def browser_request(client, url, values=None):
    body = urllib.parse.urlencode(values).encode() if values is not None else None
    try:
        response = client.open(urllib.request.Request(url, data=body), timeout=20)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        return response.status, response.read().decode(), response.headers


def main():
    assert os.geteuid() == 0 and socket.getfqdn() == 'vps.clubunio.com'
    os.umask(0o077)
    clients = pg("SELECT json_agg(json_build_object('client',c.client_id,'secret',c.secret)) FROM client c JOIN realm r ON r.id=c.realm_id WHERE r.name='clubunio' AND c.client_id IN ('clubunio-migration-dev','clubunio-verein-dev') AND c.enabled")
    clients = {row['client']: row['secret'] for row in clients}
    form = urllib.parse.urlencode({'client_id': 'clubunio-migration-dev', 'client_secret': clients['clubunio-migration-dev'], 'grant_type': 'client_credentials'}).encode()
    with urllib.request.urlopen(urllib.request.Request(ISSUER + '/protocol/openid-connect/token', data=form), timeout=15) as r:
        token = json.load(r)['access_token']
    users = ISSUER.replace('/realms/', '/admin/realms/') + '/users'
    email = 'qa-role-mfa-' + secrets.token_hex(10) + '@example.invalid'
    password = secrets.token_urlsafe(32)
    subject = None
    report = {'client': CLIENT, 'environment': 'dev', 'messages_sent': False}
    try:
        status, _, headers = api('POST', users, {'username': email, 'email': email, 'enabled': True,
            'emailVerified': True, 'firstName': 'Synthetic', 'lastName': 'RoleMfa', 'requiredActions': []}, token)
        assert status == 201
        subject = headers['Location'].rsplit('/', 1)[-1]
        api('PUT', users + '/' + subject + '/reset-password', {'type': 'password', 'value': password, 'temporary': False}, token)
        for strong in [False, True]:
            browser = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(CookieJar()), NoRedirect())
            verifier = secrets.token_urlsafe(48)
            params = {'client_id': CLIENT, 'redirect_uri': REDIRECT, 'response_type': 'code', 'scope': 'openid',
                'nonce': secrets.token_hex(16), 'state': secrets.token_hex(16), 'max_age': '0',
                'code_challenge_method': 'S256', 'code_challenge': base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).decode().rstrip('=')}
            if strong:
                params['claims'] = json.dumps({'id_token': {'acr': {'essential': True, 'values': ['clubunio-mobile-mfa']}}})
            status, html, _ = browser_request(browser, ISSUER + '/protocol/openid-connect/auth?' + urllib.parse.urlencode(params))
            assert status == 200
            parser = LoginForm()
            parser.feed(html)
            assert parser.action and parser.action.startswith(ISSUER + '/login-actions/'), 'Expected password challenge'
            status, html, headers = browser_request(browser, parser.action, {'username': email, 'password': password, 'credentialId': ''})
            location = headers.get('Location', '')
            for _ in range(6):
                if status != 302 or location.startswith(REDIRECT + '?'):
                    break
                assert location.startswith(ISSUER + '/'), 'Unexpected authentication redirect origin'
                status, html, headers = browser_request(browser, location)
                location = headers.get('Location', '')
            reached_callback = status == 302 and location.startswith(REDIRECT + '?')
            next_form = LoginForm()
            next_form.feed(html)
            report['strong_forms' if strong else 'basic_forms'] = {'status': status, 'forms': next_form.forms, 'input_names': next_form.inputs}
            if strong:
                otp_challenge = status == 200 and ('name="totp"' in html or 'id="kc-totp-settings-form"' in html)
                report['strong_requires_factor'] = not reached_callback and otp_challenge
            else:
                report['basic_password_only'] = reached_callback
                if reached_callback:
                    query = urllib.parse.parse_qs(urllib.parse.urlparse(location).query)
                    assert query.get('state') == [params['state']]
                    form = urllib.parse.urlencode({'client_id': CLIENT, 'client_secret': clients[CLIENT], 'grant_type': 'authorization_code',
                        'code': query['code'][0], 'redirect_uri': REDIRECT, 'code_verifier': verifier}).encode()
                    with urllib.request.urlopen(urllib.request.Request(ISSUER + '/protocol/openid-connect/token', data=form), timeout=15) as r:
                        identity = json.load(r)['id_token']
                    payload = identity.split('.')[1]
                    claims = json.loads(base64.urlsafe_b64decode(payload + '=' * (-len(payload) % 4)))
                    assert claims['iss'] == ISSUER and claims['sub'] == subject and claims['nonce'] == params['nonce']
                    report['basic_is_not_mfa'] = claims.get('acr') != 'clubunio-mobile-mfa'
        report['ready'] = all(report.get(key) is True for key in ['basic_password_only', 'basic_is_not_mfa', 'strong_requires_factor'])
    finally:
        if subject:
            api('DELETE', users + '/' + subject, token=token)
            report['synthetic_identity_removed'] = True
    print(json.dumps(report))
    return 0 if report.get('ready') else 2


if __name__ == '__main__':
    try:
        raise SystemExit(main())
    except Exception as error:
        print(json.dumps({'ready': False, 'error': str(error) if isinstance(error, (AssertionError, RuntimeError)) else type(error).__name__}))
        raise SystemExit(1)
