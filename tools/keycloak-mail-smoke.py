#!/usr/bin/env python3
"""Run the exact optimized Keycloak build in a temporary, loopback-only network."""
import email.policy
import hashlib
import html
import http.cookiejar
import json
import os
import re
import secrets
import shutil
import socketserver
import ssl
import subprocess as sp
import sys
import tempfile
import threading
import time
from email.parser import BytesParser
from pathlib import Path
from urllib.parse import urlencode
from urllib.request import build_opener, HTTPCookieProcessor, HTTPSHandler, ProxyHandler, Request

BASE = 'https://127.0.0.1:18443'
MAIL = []
SUBJECTS = {
    'de': ['E-Mail verifizieren', 'Aktualisieren Sie Ihr Konto', 'Passwort zurücksetzen'],
    'en': ['Verify email', 'Update Your Account', 'Reset password'],
}


def require(ok, label):
    if not ok:
        raise RuntimeError(label)


class Sink(socketserver.StreamRequestHandler):
    def handle(self):
        self.request.settimeout(15)
        self.wfile.write(b'220 localhost ESMTP\r\n')
        while line := self.rfile.readline(8192):
            verb = line.split(b' ', 1)[0].strip().upper()
            reply = b'250 OK\r\n'
            if verb == b'DATA':
                self.wfile.write(b'354 send\r\n')
                body = bytearray()
                while True:
                    part = self.rfile.readline(65536)
                    if part == b'.\r\n':
                        break
                    require(part and len(body) < 2000000, 'invalid SMTP data')
                    body.extend(part[1:] if part.startswith(b'..') else part)
                MAIL.append(BytesParser(policy=email.policy.default).parsebytes(bytes(body)))
            elif verb == b'QUIT':
                self.wfile.write(b'221 bye\r\n')
                return
            elif verb not in (b'EHLO', b'HELO', b'MAIL', b'RCPT', b'RSET', b'NOOP'):
                reply = b'502 unsupported\r\n'
            self.wfile.write(reply)


def browser():
    return build_opener(ProxyHandler({}), HTTPCookieProcessor(http.cookiejar.CookieJar()),
                        HTTPSHandler(context=ssl.create_default_context(cafile='probe.crt')))


def request(http, path, status=200, method='GET', body=None, token=None):
    headers = {}
    if token:
        headers['Authorization'] = 'Bearer ' + token
    if isinstance(body, bytes):
        headers['Content-Type'] = 'application/x-www-form-urlencoded'
    elif body is not None:
        headers['Content-Type'] = 'application/json'
        body = json.dumps(body).encode()
    with http.open(Request(BASE + path, data=body, headers=headers, method=method), timeout=25) as r:
        require(r.status == status, f'expected HTTP {status}, got {r.status}')
        return r.read().decode(), r.headers.get('Location')


def check_message(address, subject, number):
    require(len(MAIL) == number, 'missing or duplicate mail')
    m = MAIL[-1]
    require(str(m['To']) == address and str(m['Subject']) == subject, 'recipient or locale mismatch')
    for subtype in ('plain', 'html'):
        part = m.get_body(preferencelist=(subtype,))
        require(part and BASE + '/realms/clubunio/login-actions/action-token?key=' in
                html.unescape(part.get_content()), 'missing action link in ' + subtype)


def flows(password):
    http = browser()
    data = urlencode(dict(client_id='admin-cli', username='probe', password=password,
                          grant_type='password')).encode()
    token = json.loads(request(http, '/realms/master/protocol/openid-connect/token',
                               200, 'POST', data)[0])['access_token']
    realm = dict(realm='clubunio', enabled=True, sslRequired='none', resetPasswordAllowed=True,
                 internationalizationEnabled=True, defaultLocale='de', supportedLocales=['de', 'en'],
                 loginTheme='clubunio', emailTheme='clubunio',
                 smtpServer={'host': '127.0.0.1', 'port': '10250', 'from': 'probe@example.invalid'})
    request(http, '/admin/realms', 201, 'POST', realm, token)
    admin = '/admin/realms/clubunio'
    n = 0
    for theme in ('clubunio-standard', 'sv-sissach-standard'):
        callback = BASE + '/return'
        client = dict(clientId=theme, enabled=True, publicClient=True, protocol='openid-connect',
                      redirectUris=[callback], attributes={'login_theme': theme})
        request(http, admin + '/clients', 201, 'POST', client, token)
        for lang, subjects in SUBJECTS.items():
            address = theme + '-' + lang + '@example.invalid'
            user = dict(username=address, email=address, enabled=True, emailVerified=False,
                        firstName='Synthetic', lastName='Probe', attributes={'locale': [lang]})
            location = request(http, admin + '/users', 201, 'POST', user, token)[1]
            target = admin + '/users/' + location.rsplit('/', 1)[1]
            q = urlencode(dict(client_id=theme, redirect_uri=callback))
            for action, payload, subject in [('send-verify-email', None, subjects[0]),
                                              ('execute-actions-email', ['UPDATE_PASSWORD'], subjects[1])]:
                request(http, target + '/' + action + '?' + q, 204, 'PUT', payload, token)
                n += 1
                check_message(address, subject, n)
                print(theme, lang, action, 'OK', flush=True)
            ui = browser()
            page = request(ui, '/realms/clubunio/protocol/openid-connect/auth?' + q +
                           '&response_type=code&scope=openid&ui_locales=' + lang)[0]
            link = html.unescape(re.search(r'href="([^"]+/login-actions/reset-credentials[^"]*)"', page)[1])
            require(link.startswith((BASE + '/', '/realms/')), 'unexpected reset link')
            page = request(ui, link.removeprefix(BASE))[0]
            form = html.unescape(re.search(r'<form[^>]*action="([^"]+)"', page)[1])
            require(form.startswith((BASE + '/', '/realms/')), 'unexpected reset form')
            request(ui, form.removeprefix(BASE), 200, 'POST', urlencode({'username': address}).encode())
            n += 1
            check_message(address, subjects[2], n)
            print(theme, lang, 'password-reset OK', flush=True)
    require(len(MAIL) == 12, 'mail count')


def run(root):
    require(os.geteuid() != 0 and set(os.listdir('/sys/class/net')) == {'lo'}, 'isolation missing')
    os.umask(0o077)
    os.chdir(tempfile.mkdtemp(dir='/tmp'))
    pg = Path('/usr/lib/postgresql/16/bin')
    for folder in ('lib', 'bin', 'providers', 'themes'):
        shutil.copytree(root / folder, folder)
    Path('conf').mkdir()
    shutil.copyfile(root / 'conf/cache-ispn.xml', 'conf/cache-ispn.xml')
    Path('conf/keycloak.conf').touch()
    sp.run(['openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '1',
            '-subj', '/CN=localhost', '-addext', 'subjectAltName=IP:127.0.0.1',
            '-keyout', 'probe.key', '-out', 'probe.crt'], check=True, stderr=sp.DEVNULL)
    for f in Path('lib/quarkus').glob('*'):
        require(f.read_bytes() == (root / f).read_bytes(), 'build changed')
    sp.run([pg / 'initdb', '--no-locale', '-E', 'UTF8', '-D', 'db', '-A', 'trust',
            '-U', 'probe'], check=True, stdout=sp.DEVNULL)
    ctl = [pg / 'pg_ctl', '-D', 'db', '-w']
    sp.run(ctl + ['-o', '-k /tmp -h 127.0.0.1 -p 15432 -c shared_buffers=32MB',
                  '-l', 'pg.log', 'start'], check=True)
    try:
        password = secrets.token_urlsafe(32)
        env = dict(PATH='/usr/bin:/bin', HOME='/tmp', LANG='C.UTF-8',
                   KC_BOOTSTRAP_ADMIN_USERNAME='probe', KC_BOOTSTRAP_ADMIN_PASSWORD=password,
                   KC_DB_USERNAME='probe', KC_DB_PASSWORD=secrets.token_urlsafe(24),
                   JAVA_OPTS_KC_HEAP='-Xms128m -Xmx640m')
        with socketserver.TCPServer(('127.0.0.1', 10250), Sink) as smtp, open('log', 'wb') as log:
            threading.Thread(target=smtp.serve_forever, daemon=True).start()
            proc = sp.Popen(['bin/kc.sh', 'start', '--optimized', '--db-url=jdbc:postgresql://127.0.0.1:15432/postgres',
                             '--http-host=127.0.0.1', '--https-port=18443',
                             '--https-certificate-file=' + str(Path('probe.crt').resolve()),
                             '--https-certificate-key-file=' + str(Path('probe.key').resolve()),
                             '--hostname=' + BASE, '--cache=local'], env=env, stdout=log, stderr=sp.STDOUT)
            try:
                for _ in range(120):
                    require(proc.poll() is None, 'Keycloak startup failed')
                    try:
                        request(browser(), '/realms/master/.well-known/openid-configuration')
                        break
                    except OSError:
                        time.sleep(1)
                else:
                    raise RuntimeError('startup timeout')
                flows(password)
            finally:
                proc.terminate()
                proc.wait(timeout=45)
                smtp.shutdown()
                text = Path('log').read_text(errors='replace')
                errors = re.findall(r'\b(?:[\w.]+Exception|KC-SERVICES\d+|EmailTemplateProvider\.setRealm)\b', text)
                if ' ERROR ' in text or proc.returncode not in (0, 143, -15):
                    print('diagnostics', sorted(set(errors))[:20])
                    require(False, 'Keycloak runtime failure')
    finally:
        sp.run(ctl + ['-m', 'fast', 'stop'], check=True)


if __name__ == '__main__':
    source = Path(sys.argv[1]).resolve(strict=True)
    if os.geteuid() == 0:
        print('Testing', source, hashlib.sha256((source / 'lib/quarkus/generated-bytecode.jar').read_bytes()).hexdigest(), flush=True)
        sp.run(['systemd-run', '--quiet', '--wait', '--pipe', '--collect', '-p', 'PrivateNetwork=yes',
                '-p', 'PrivateTmp=yes', '-p', 'DynamicUser=yes', '-p', 'ProtectSystem=strict',
                '-p', 'ProtectHome=yes', '-p', 'MemoryMax=1500M', '-p', 'RuntimeMaxSec=300',
                '-p', 'InaccessiblePaths=-/etc/keycloak -/etc/clubunio-keycloak-mail -/run/postgresql',
                '/usr/bin/python3', '-I', '-B', '-', str(source)], input=Path(__file__).read_bytes(), check=True)
    else:
        run(source)
