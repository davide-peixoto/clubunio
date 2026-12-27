"""Configure only the test company. Expects the dedicated client on stdin."""
import json, sys, frappe
site='erp-dev.clubunio.com'
email='info@clubunio.com'
subject='48d137f6-a22c-44f7-b682-2860e1230cdc'
assert __debug__
frappe.init(site=site,sites_path='/home/frappe/frappe-bench/sites')
frappe.connect()
try:
    assert frappe.local.site==site and frappe.get_all('Company',pluck='name')==['ClubUnio Testfirma']
    assert int(frappe.db.get_single_value('Website Settings','disable_signup'))==1
    assert not frappe.db.exists('User',email) and not frappe.db.exists('Social Login Key','keycloak')
    frappe.set_user('Administrator')
    frappe.flags.mute_emails=True
    config=json.load(sys.stdin)
    assert config['clientId']=='clubunio-erp-owner-stage' and config['secret']
    user=frappe.new_doc('User')
    user.update(dict(email=email,first_name='ClubUnio',last_name='Owner',enabled=1,user_type='System User',
        send_welcome_email=0,language='de',time_zone='Europe/Zurich'))
    user.flags.no_welcome_mail=True
    user.set_social_login_userid('keycloak',userid=subject,username=email)
    for role in ['System Manager','Accounts Manager','Sales Manager','Purchase Manager']:
        user.append('roles',{'role':role})
    user.save(ignore_permissions=True)
    provider=frappe.new_doc('Social Login Key')
    provider.update(dict(provider_name='Keycloak',social_login_provider='Keycloak',enable_social_login=1,
        custom_base_url=1,base_url='https://auth.clubunio.com/realms/clubunio',client_id=config['clientId'],
        client_secret=config['secret'],sign_ups='Deny',authorize_url='/protocol/openid-connect/auth',
        access_token_url='/protocol/openid-connect/token',api_endpoint='/protocol/openid-connect/userinfo',
        user_id_property='sub',redirect_url='/api/method/frappe.integrations.oauth2_logins.login_via_keycloak',
        auth_url_data=json.dumps(dict(response_type='code',scope='openid email profile',acr_values='clubunio-mobile-mfa'))))
    provider.save(ignore_permissions=True)
    assert frappe.get_doc('User',email).get_social_login_userid('keycloak')==subject
    assert frappe.get_doc('Social Login Key','keycloak').get_password('client_secret')==config['secret']
    if sys.argv[1:] == ['apply']:
        frappe.db.commit()
        frappe.clear_cache()
        print('Stage identity enabled')
    else:
        frappe.db.rollback()
        print('Stage rollback verified')
finally:
    frappe.destroy()
