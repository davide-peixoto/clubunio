"""Verify public DE/EN help and sealed image hashes over HTTPS, without sign-in."""
import concurrent.futures
import hashlib
import http.cookiejar
import json
from pathlib import Path
import sys
import urllib.parse
import urllib.request


def main():
    target = sys.argv[1]
    assert target in ['stage', 'prod']
    base = 'https://' + ('stage.clubunio.com' if target == 'stage' else 'app.clubunio.com')
    cookies = http.cookiejar.CookieJar()
    session = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cookies))
    checks = 0
    for locale in ['de', 'en']:
        html = session.open(base + '/help', timeout=30).read().decode()
        token = next((cookie.value for cookie in cookies if cookie.name == 'XSRF-TOKEN'), None)
        assert token, 'Expected CSRF-protected language selection'
        body = urllib.parse.urlencode({'locale': locale}).encode()
        session.open(urllib.request.Request(base + '/language', data=body, headers={
            'Referer': base + '/help', 'X-XSRF-TOKEN': urllib.parse.unquote(token)}), timeout=30).close()
        for surface, count in [('app', 34), ('web', 60)]:
            path = '/help?surface=' + surface
            request = urllib.request.Request(base + path, headers={'Accept': 'application/json'})
            with session.open(request, timeout=30) as response:
                assert response.status == 200 and response.headers['Content-Language'] == locale
                data = json.load(response)['data']
            assert len(data['faq']) == count and 'material_inventory' in data['faq']
            title = data['faq']['material_inventory']['title']
            assert ('Material' if locale == 'de' else 'equipment') in title
            html = session.open(base + path, timeout=30).read().decode()
            assert title in html and '<video' not in html
            query = urllib.parse.urlencode({'surface': surface, 'q': title})
            response = session.open(urllib.request.Request(base + '/help?' + query, headers={'Accept': 'application/json'}), timeout=30)
            assert 'material_inventory' in json.load(response)['data']['faq']
            checks += 3
    manifest = json.loads((Path(__file__).resolve().parents[1] / 'deploy/CLUBUNIO-WIKI-EXTENSION-20261203-MANIFEST.json').read_text())

    def verify_image(item):
        with urllib.request.urlopen(base + '/support-media/' + item['path'], timeout=30) as response:
            assert response.status == 200 and response.headers['Content-Type'].startswith('image/png')
            assert hashlib.sha256(response.read()).hexdigest() == item['sha256']
        return 1

    with concurrent.futures.ThreadPoolExecutor(max_workers=6) as pool:
        checks += sum(pool.map(verify_image, manifest['assets']))
    with urllib.request.urlopen(base + '/up', timeout=30) as response:
        assert response.status == 200
        checks += 1
    print(json.dumps({'target': target, 'passed': True, 'https_checks': checks, 'image_hashes': len(manifest['assets']), 'authenticated': False}))


if __name__ == '__main__':
    main()
