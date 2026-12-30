#!/usr/bin/env python3
"""Check production's SSO-only public entry and the corresponding read-only Frappe policy."""
import json
import os
import subprocess
import urllib.error
import urllib.parse
import urllib.request


NATIVE = """
import frappe, json, os
os.chdir('sites')
frappe.init(site='erp.clubunio.com', sites_path=os.getcwd())
frappe.connect()
try:
    account = frappe.get_doc('User', 'info@clubunio.com')
    roles = {row.role for row in account.roles}
    assert account.enabled == 1 and account.user_type == 'System User'
    assert {'System Manager', 'Sales Manager'} <= roles
    assert any(x.provider == 'keycloak' and x.userid == '48d137f6-a22c-44f7-b682-2860e1230cdc'
               for x in account.social_logins)
    provider = frappe.get_doc('Social Login Key', 'keycloak')
    assert provider.enable_social_login == 1 and provider.sign_ups == 'Deny'
    assert provider.user_id_property == 'sub'
    print(json.dumps(dict(stored_roles=len(roles), subject_linked=True, social_signup_denied=True)))
finally:
    frappe.destroy()
"""


def check():
    if os.geteuid() != 0 or not __debug__:
        raise RuntimeError("Requires the production operator and enabled assertions")
    origin = 'https://erp.clubunio.com'
    for version in ('', 'v1/', 'v2/'):
        try:
            urllib.request.urlopen(origin + '/api/' + version + 'method/login', timeout=15)
        except urllib.error.HTTPError as error:
            assert error.code == 404
        else:
            raise AssertionError('Public ERP password login must stay disabled')
    for language in ('de', 'en'):
        with urllib.request.urlopen(origin + '/login?_lang=' + language, timeout=20) as response:
            assert response.status == 200
            url = response.geturl()
            assert url.startswith('https://auth.clubunio.com/realms/clubunio/protocol/openid-connect/auth?')
            assert b'reset-credentials' in response.read()
        q = urllib.parse.parse_qs(urllib.parse.urlparse(url).query)
        assert q['response_type'] == ['code'] and q['state'] and 'openid' in q['scope'][0].split()
        assert q['client_id'] == ['clubunio-erp-prod'] and q['acr_values'] == ['clubunio-mobile-mfa']
        assert q['redirect_uri'] == [origin + '/api/method/frappe.integrations.oauth2_logins.login_via_keycloak']
    native = subprocess.check_output(['docker', 'exec', 'clubunio-erp-prod-backend-1',
                                      'env/bin/python', '-B', '-c', NATIVE], timeout=60)
    return dict(json.loads(native), oauth_client_and_callback='pass', mfa_acr='clubunio-mobile-mfa',
                public_password_login='blocked', reset_link='pass', human_mfa='not_performed')


if __name__ == '__main__':
    print(json.dumps(check()))
