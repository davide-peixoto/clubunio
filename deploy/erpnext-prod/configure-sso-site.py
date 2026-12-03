"""Executed inside an initialized Frappe site, on a clone before production."""
import json

def configure(payload):
    import frappe
    assert payload['email']=='info@clubunio.com'
    assert payload['client_id']=='clubunio-erp-prod'
    assert payload['issuer']=='https://auth.clubunio.com/realms/clubunio'
    assert payload['subject']=='48d137f6-a22c-44f7-b682-2860e1230cdc'
    assert frappe.db.get_single_value('Website Settings','disable_signup')==1
    assert frappe.db.count('Company')==0
    frappe.set_user('Administrator')
    roles=frappe.get_all('Role',filters={'disabled':0,'desk_access':1},pluck='name')
    roles=[r for r in roles if r not in ['Administrator','Guest','All','System User','Employee']]
    assert 'System Manager' in roles and 'Sales Manager' in roles
    user=frappe.get_doc('User',payload['email']) if frappe.db.exists('User',payload['email']) else frappe.new_doc('User')
    user.update({'email':payload['email'],'first_name':payload.get('first_name') or 'ClubUnio','last_name':payload.get('last_name') or '',
                 'enabled':1,'user_type':'System User','send_welcome_email':0,'language':'de','time_zone':'Europe/Zurich'})
    user.flags.no_welcome_mail=True
    linked=user.get_social_login_userid('keycloak')
    assert not linked or linked==payload['subject'], 'Existing identity differs'
    if not linked:user.set_social_login_userid('keycloak',userid=payload['subject'],username=payload['email'])
    current={r.role for r in user.roles}
    for role in roles:
        if role not in current:user.append('roles',{'role':role})
    user.save(ignore_permissions=True)
    provider=frappe.get_doc('Social Login Key','keycloak') if frappe.db.exists('Social Login Key','keycloak') else frappe.new_doc('Social Login Key')
    provider.update({'provider_name':'Keycloak','social_login_provider':'Keycloak','enable_social_login':1,'custom_base_url':1,
        'base_url':payload['issuer'],'client_id':payload['client_id'],'client_secret':payload['client_secret'],'sign_ups':'Deny',
        'authorize_url':'/protocol/openid-connect/auth','access_token_url':'/protocol/openid-connect/token',
        'api_endpoint':'/protocol/openid-connect/userinfo','user_id_property':'sub',
        'redirect_url':'/api/method/frappe.integrations.oauth2_logins.login_via_keycloak',
        'auth_url_data':json.dumps({'response_type':'code','scope':'openid email profile','acr_values':'clubunio-mobile-mfa'})})
    provider.save(ignore_permissions=True)
    # Keep the initial autoname/keycloak callback; only brand the display label.
    provider.db_set('provider_name','ClubUnio',update_modified=False)
    frappe.db.commit()
    frappe.clear_cache()
    loaded=frappe.get_doc('User',payload['email'])
    missing=set(roles)-set(frappe.get_roles(loaded.name))
    assert not missing, 'Missing roles: '+json.dumps(sorted(missing))
    assert loaded.get_social_login_userid('keycloak')==payload['subject'], 'Subject mapping differs'
    assert frappe.get_doc('Social Login Key','keycloak').get_password('client_secret')==payload['client_secret']
    return {'user':payload['email'],'user_type':loaded.user_type,'desk_roles':len(roles),'system_manager':'System Manager' in frappe.get_roles(loaded.name),
            'sales_manager':'Sales Manager' in frappe.get_roles(loaded.name),'subject_linked':True,'signup_disabled':True,'company_count':0,'provider':'keycloak'}
