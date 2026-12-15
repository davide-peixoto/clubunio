"""Private authenticated SMTP submission to a single Exchange Graph mailbox."""

import asyncio
import base64
from email import policy
from email.parser import BytesParser
import hmac
import ipaddress
import json
import logging
import os
from pathlib import Path
import signal
import ssl
import threading
import time
from urllib.error import HTTPError, URLError
from urllib.parse import urlencode
from urllib.request import HTTPRedirectHandler, Request, build_opener
from uuid import UUID

from aiosmtpd.controller import Controller
from aiosmtpd.smtp import AuthResult, LoginPassword


FROM = 'noreply@clubunio.com'
REPLY_TO = 'info@clubunio.com'
SEND_URL = 'https://graph.microsoft.com/v1.0/users/' + FROM + '/sendMail'
PRIVATE_NETWORKS = tuple(map(ipaddress.ip_network, ('10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16')))


class RejectRedirects(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        # Authorization and the app secret belong only to the configured Microsoft endpoints.
        return None


class GraphMail:
    def __init__(self, tenant, client, secret):
        self.token_url = f'https://login.microsoftonline.com/{UUID(tenant)}/oauth2/v2.0/token'
        self.credentials = urlencode({
            'client_id': str(UUID(client)), 'client_secret': secret,
            'grant_type': 'client_credentials', 'scope': 'https://graph.microsoft.com/.default',
        }).encode()
        self.http = build_opener(RejectRedirects)
        self.lock = threading.Lock()
        self.token = None
        self.refresh_at = 0

    def access_token(self):
        with self.lock:
            if self.token and time.monotonic() < self.refresh_at:
                return self.token
            request = Request(self.token_url, data=self.credentials, headers={
                'Content-Type': 'application/x-www-form-urlencoded',
            })
            with self.http.open(request, timeout=10) as response:
                result = json.load(response)
            self.token = result['access_token']
            self.refresh_at = time.monotonic() + max(0, int(result['expires_in']) - 60)
            return self.token

    def send(self, mime):
        try:
            token = self.access_token()
        except (OSError, KeyError, ValueError):
            logging.warning('Exchange token unavailable')
            return '451 4.3.0 Exchange token unavailable'
        request = Request(SEND_URL, data=base64.b64encode(mime), headers={
            'Authorization': 'Bearer ' + token, 'Content-Type': 'text/plain',
        })
        try:
            with self.http.open(request, timeout=15) as response:
                if response.status == 202:
                    return '250 2.0.0 Accepted by Microsoft Graph'
        except HTTPError as error:
            logging.warning('Graph send rejected, HTTP %d', error.code)
            if error.code == 401:
                with self.lock:
                    if self.token == token:
                        self.refresh_at = 0
            if error.code in (400, 413, 422):
                return '554 5.6.0 Graph rejected this message'
        except (URLError, OSError):
            logging.warning('Graph send outcome unavailable')
        return '451 4.3.0 Graph submission did not confirm acceptance'


def prepare_mime(content, envelope_from, recipients):
    message = BytesParser(policy=policy.SMTP).parsebytes(content)
    sender = message.get_all('From', [])
    if (message.defects or envelope_from.casefold() != FROM or len(sender) != 1
            or sender[0].defects or len(sender[0].addresses) != 1
            or sender[0].addresses[0].addr_spec.casefold() != FROM
            or any(key.casefold() == 'sender' or key.casefold().startswith('resent-') for key in message.keys())):
        raise ValueError('Unexpected sender or message headers')
    envelope = {address.casefold(): address for address in recipients}
    visible = set()
    for header in ('To', 'Cc'):
        values = message.get_all(header, [])
        if len(values) > 1 or any(value.defects for value in values):
            raise ValueError('Ambiguous recipient headers')
        visible.update(address.addr_spec.casefold() for value in values for address in value.addresses)
    if not envelope or not visible.issubset(envelope):
        raise ValueError('MIME recipients must belong to the SMTP envelope')
    del message['Bcc']
    bcc = [address for key, address in envelope.items() if key not in visible]
    if bcc:
        message['Bcc'] = ', '.join(bcc)
    del message['Reply-To']
    message['Reply-To'] = REPLY_TO
    return message.as_bytes()


class Relay:
    def __init__(self, graph):
        self.graph = graph
        self.slots = threading.BoundedSemaphore(4)

    def submit(self, mime):
        try:
            return self.graph.send(mime)
        finally:
            self.slots.release()

    async def handle_DATA(self, server, session, envelope):
        if not session.authenticated:
            return '530 5.7.0 Authentication required'
        try:
            mime = prepare_mime(envelope.original_content, envelope.mail_from, envelope.rcpt_tos)
        except (ValueError, TypeError):
            return '550 5.7.1 Invalid sender or recipient headers'
        if not self.slots.acquire(blocking=False):
            return '451 4.3.2 Relay busy'
        # Keep the slot until the HTTP request ends, even if an SMTP client disconnects.
        return await asyncio.shield(asyncio.to_thread(self.submit, mime))


def smtp_auth(users):
    credentials = {user.encode(): password.encode() for user, password in users.items()}
    if (not credentials or any(len(password) < 32 for password in credentials.values())
            or len(set(credentials.values())) != len(credentials)):
        raise ValueError('Use distinct internal SMTP credentials of at least 32 characters')

    def authenticate(server, session, envelope, mechanism, data):
        # aiosmtpd's auth_require_tls checks STARTTLS only. An implicit TLS
        # listener must still prove that its transport is encrypted.
        if not session.ssl and server.transport.get_extra_info('ssl_object') is None:
            return AuthResult(success=False, handled=False)
        if isinstance(data, LoginPassword):
            expected = credentials.get(data.login)
            if expected is not None and hmac.compare_digest(expected, data.password):
                return AuthResult(success=True)
        return AuthResult(success=False, handled=False)

    return authenticate


def main():
    config_path = Path(os.environ['CLUBUNIO_GRAPH_RELAY_CONFIG'])
    settings = json.loads(config_path.read_text())
    secret = (config_path.parent / settings['client_secret_file']).read_text().strip()
    if not secret:
        raise ValueError('Missing Entra credential')
    tls = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    tls.minimum_version = ssl.TLSVersion.TLSv1_2
    tls.load_cert_chain(config_path.parent / settings['certificate'], config_path.parent / settings['certificate_key'])
    graph = GraphMail(settings['tenant_id'], settings['client_id'], secret)
    relay = Relay(graph)
    authenticate = smtp_auth(settings['smtp_users'])
    stop = threading.Event()
    for sig in (signal.SIGINT, signal.SIGTERM):
        signal.signal(sig, lambda *_: stop.set())
    controllers = []
    try:
        for listener in settings['listeners']:
            address = ipaddress.ip_address(listener['host'])
            if not (address.is_loopback or any(address in network for network in PRIVATE_NETWORKS)):
                raise ValueError('The relay may bind only to loopback or an internal IPv4 address')
            implicit = listener['tls'] == 'implicit'
            if not implicit and listener['tls'] != 'starttls':
                raise ValueError('All listeners require TLS')
            controller = Controller(
                relay, hostname=str(address), port=int(listener['port']),
                ssl_context=tls if implicit else None, tls_context=None if implicit else tls,
                require_starttls=not implicit, auth_require_tls=not implicit,
                auth_required=True, authenticator=authenticate, data_size_limit=2 * 1024 * 1024,
                timeout=25, command_call_limit=120, ident='ClubUnio relay',
            )
            controller.start()
            controllers.append(controller)
        if not controllers:
            raise ValueError('Configure at least one internal listener')
        stop.wait()
    finally:
        for controller in reversed(controllers):
            controller.stop()


if __name__ == '__main__':
    main()
