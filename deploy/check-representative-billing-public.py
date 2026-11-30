"""DEV-only anonymous DE/EN form contract; never submits a registration."""
from html.parser import HTMLParser
from http.cookiejar import CookieJar
import json
from urllib.parse import urlencode, urlsplit
from urllib.request import build_opener, HTTPCookieProcessor, Request

ORIGIN = 'https://dev.clubunio.ch'
FORM = ORIGIN + '/join/sv-sissach'


class FormParser(HTMLParser):
    def __init__(self):
        super().__init__()
        self.csrf = None
        self.html_language = None
        self.selects = {}

    def handle_starttag(self, tag, attrs):
        data = dict(attrs)
        if tag == 'html':
            self.html_language = data.get('lang')
        if tag == 'input' and data.get('name') == '_token':
            self.csrf = data.get('value')
        if tag == 'select' and data.get('name'):
            self.selects[data['name']] = data


def checked_response(opener, request):
    with opener.open(request, timeout=30) as response:
        if response.status != 200 or urlsplit(response.url).netloc != 'dev.clubunio.ch':
            raise RuntimeError('Unexpected DEV response')
        body = response.read(2_000_001)
        if len(body) > 2_000_000:
            raise RuntimeError('Oversized public form response')
        parser = FormParser()
        parser.feed(body.decode('utf-8'))
        return parser, response.headers


def main():
    opener = build_opener(HTTPCookieProcessor(CookieJar()))
    parser, _ = checked_response(opener, Request(FORM))
    results = []
    for locale, label in [('de', 'Mitglied selbst'), ('en', 'Member personally')]:
        if not parser.csrf:
            raise RuntimeError('Public form CSRF token missing')
        request = Request(ORIGIN + '/language', data=urlencode({'locale': locale, '_token': parser.csrf}).encode(),
                          headers={'Referer': FORM, 'Content-Type': 'application/x-www-form-urlencoded'})
        parser, headers = checked_response(opener, request)
        select = parser.selects.get('billing_recipient_key', {})
        if (parser.html_language != locale or headers.get('Content-Language') != locale
                or 'required' not in select or 'data-intake-billing' not in select
                or select.get('data-self-label') != label or 'billing_recipient_id' in parser.selects):
            raise RuntimeError('Canonical public form contract failed for ' + locale)
        results.append({'locale': locale, 'status': 200, 'canonical_dropdown': True,
                        'legacy_picker_absent': True, 'localized_labels': True})
    print(json.dumps({'environment': 'dev', 'checks': results, 'registrations_submitted': 0,
                      'authenticated_accounts_used': 0}))


if __name__ == '__main__':
    main()
