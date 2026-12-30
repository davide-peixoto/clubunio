"""Exercise the ERP vhost fragment in a separate loopback-only nginx process."""
import contextlib
import http.client
from http.cookies import SimpleCookie
import json
import re
import socket
import subprocess
import tempfile
import time
from pathlib import Path
from urllib.parse import parse_qs, urlencode, urlsplit

HOME = Path(__file__).resolve().parent
NGINX = '/usr/local/sbin/nginx-rc'
SITE = 'erp.clubunio.com'
AUTH = 'https://auth.clubunio.com/realms/clubunio/protocol/openid-connect/auth?'
CALLBACK = 'https://' + SITE + '/api/method/frappe.integrations.oauth2_logins.login_via_keycloak'
OWNER = '/login?redirect-to=%2Fdesk%2Fsetup%2Fhome'


def request(path, method='GET', headers=None, port=None, body=None, loopback=False):
    if port == 18080:
        conn = http.client.HTTPConnection('127.0.0.1', port, timeout=12)
    else:
        conn = http.client.HTTPSConnection(SITE, timeout=15)
        if loopback or port:
            # Keep TLS hostname validation while connecting only to the local vhost.
            conn._create_connection = lambda addr, *a: socket.create_connection(('127.0.0.1', port or 443), 12)
    try:
        conn.request(method, path, body=body, headers={'Host': SITE, **(headers or {})})
        response = conn.getresponse()
        return response.status, response.headers, response.read()
    finally:
        conn.close()


def recovery(port=None):
    """One technical session. Credentials never leave the host or follow redirects."""
    private = json.loads(Path('/opt/clubunio-erpnext-prod/credentials.json').read_text())
    assert private['user'] == 'Administrator'
    status, headers, body = request('/api/method/login', 'POST',
                                    {'Content-Type': 'application/x-www-form-urlencoded'}, port=18080,
                                    body=urlencode({'usr': private['user'], 'pwd': private['password']}))
    assert status == 200 and json.loads(body)['message'] == 'Logged In'
    cookies = SimpleCookie()
    for value in headers.get_all('Set-Cookie'):
        cookies.load(value)
    session = {'Cookie': 'sid=' + cookies['sid'].value}
    try:
        status, headers, _ = request('/', headers=session, loopback=True, port=port)
        assert status == 302 and headers['Location'] == 'https://' + SITE + '/desk/setup/home'
        status, _, body = request('/api/method/frappe.auth.get_logged_user', headers=session, loopback=True, port=port)
        assert status == 200 and json.loads(body)['message'] == 'Administrator'
        status, _, body = request('/desk/setup/home', headers=session, loopback=True, port=port)
        token = re.search(rb'frappe\.csrf_token\s*=\s*"([^"]+)"', body)
        if token:
            session['X-Frappe-CSRF-Token'] = token.group(1).decode()
        assert status == 200 and token
    finally:
        assert request('/api/method/logout', 'POST', headers=session, port=18080)[0] == 200


def check_redirect(response):
    status, headers, body = response
    assert status == 302 and b'login_email' not in body, status
    assert 'no-store' in headers['Cache-Control'] and headers['Referrer-Policy'] == 'no-referrer'
    assert headers['Location'].startswith(AUTH)
    q = parse_qs(urlsplit(headers['Location']).query)
    state, = q.pop('state')
    assert re.fullmatch('[a-zA-Z0-9_-]{32}', state)
    assert q == dict(client_id=['clubunio-erp-prod'], redirect_uri=[CALLBACK],
                     response_type=['code'], scope=['openid email profile'],
                     acr_values=['clubunio-mobile-mfa'])
    return state


def smoke(port=None):
    def get(path, **kwargs):
        return request(path, port=port, **kwargs)

    states = {check_redirect(get('/', headers={'Accept-Language': lang})) for lang in ('de', 'en')}
    states.add(check_redirect(get('/login')))
    states.add(check_redirect(get('/login/?redirect-to=%2Fdesk', method='HEAD')))
    assert len(states) == 4
    assert get('/_clubunio_login')[0] == 404
    assert get('/api/method/login')[0] == 404
    assert get('/login', method='POST')[0] == 405
    assert json.loads(get('/api/method/ping')[2])['message'] == 'pong'


@contextlib.contextmanager
def sandbox(fragment, fallback):
    with tempfile.TemporaryDirectory(dir=HOME) as folder:
        root = Path(folder)
        with socket.socket() as sock:
            sock.bind(('127.0.0.1', 0))
            port = sock.getsockname()[1]
        config = root / 'test.conf'
        config.write_text(f'''
daemon off;
pid {root}/test.pid;
error_log {root}/error.log warn;
events {{}}
http {{
 access_log off;
 sendfile on;
 aio threads;
 gzip on;
 include /etc/nginx-rc/extra.d/ClubUnioProd.location.http.cloudflare.conf;
 server {{
  listen 127.0.0.1:{port} ssl;
  server_name {SITE};
  include /etc/nginx-rc/extra.d/clubunio-erp.cloudflare.conf;
  ssl_certificate /etc/letsencrypt/live/{SITE}/fullchain.pem;
  ssl_certificate_key /etc/letsencrypt/live/{SITE}/privkey.pem;
  {fragment}
  location / {{ {fallback} }}
 }}
}}
''')
        server = subprocess.Popen([NGINX, '-c', str(config)], stderr=subprocess.PIPE)
        try:
            for _ in range(60):
                if server.poll() is not None:
                    raise RuntimeError(server.stderr.read().decode())
                try:
                    if request('/_clubunio_login', port=port)[0] == 404:
                        break
                except ConnectionRefusedError:
                    pass
                time.sleep(.05)
            else:
                raise RuntimeError('Test listener not ready')
            yield port
        finally:
            server.terminate()
            server.wait(timeout=8)


def rehearse(test_recovery=False):
    fragment = (HOME / 'entry.conf').read_text()
    with sandbox(fragment.replace('@OWNER_SOURCE@', '127.0.0.1'),
                 'proxy_set_header Host erp.clubunio.com; proxy_pass http://127.0.0.1:18080;') as port:
        smoke(port)
        status, _, body = request(OWNER, headers={'Cache-Control': 'no-store'}, port=port)
        assert status == 200 and body.startswith(b'<a href="https://auth.clubunio.com/') and b'form' not in body
        check_redirect(request(OWNER, port=port))
        if test_recovery:
            recovery(port)

    # Synthetic session responses only in this private test listener.
    fake = '''
 location = /_clubunio_login {
  internal;
  if ($cookie_sid = test) { return 302 /desk; }
  if ($cookie_sid = limited) { return 429; }
  return 200 '<a href="https://auth.clubunio.com/realms/clubunio/protocol/openid-connect/auth?client_id=wrong"></a>';
 }
 '''
    with sandbox(fake + fragment[fragment.index(' location ~'):], 'return 418;') as port:
        for path, expected in [('/', '/desk/setup/home'), ('/login?redirect-to=%2Fdesk%2Fproject', '/desk/project'),
                               ('/login?redirect-to=%2F%2Fexample.org', '/desk/setup/home')]:
            status, headers, _ = request(path, headers={'Cookie': 'sid=test'}, port=port)
            assert status == 302 and headers['Location'] == 'https://' + SITE + expected
        assert request('/', port=port)[0] == 503
        assert request('/', port=port, headers={'Cookie': 'sid=limited'})[0] == 429
        assert request(urlsplit(CALLBACK).path, port=port)[0] == 418
    print('Native guest, owner anchor, simulated session, restrictions and callback routing passed')


if __name__ == '__main__':
    if not __debug__:
        raise RuntimeError('Assertions required')
    rehearse()
