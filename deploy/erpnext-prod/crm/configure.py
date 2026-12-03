"""Idempotent CRM-only setup, tested on a restored ERP site before the gated release."""
import secrets

def configure(copy):
    import frappe
    from frappe.custom.doctype.custom_field.custom_field import create_custom_fields
    frappe.set_user('Administrator')
    role='ClubUnio Website CRM';user='website-crm@clubunio.com'
    if not frappe.db.exists('Role',role):
        frappe.get_doc({'doctype':'Role','role_name':role,'desk_access':0}).insert()
    existing=frappe.get_all('Custom DocPerm',filters={'role':role},fields=['parent','read','write','create','delete','submit','cancel'])
    assert all(p.parent=='Lead'and not p.delete and not p.submit and not p.cancel for p in existing)
    if not existing:
        frappe.get_doc({'doctype':'Custom DocPerm','parent':'Lead','parenttype':'DocType','parentfield':'permissions',
            'role':role,'permlevel':0,'read':1,'write':1,'create':1}).insert()
    if not frappe.db.exists('User',user):
        frappe.get_doc({'doctype':'User','email':user,'first_name':'ClubUnio Website CRM','enabled':1,
            'user_type':'System User','send_welcome_email':0,'new_password':secrets.token_urlsafe(64),
            'roles':[{'role':role}]}).insert()
    doc=frappe.get_doc('User',user)
    assert {r.role for r in doc.roles}<={role,'All','Guest','Desk User','System User'}
    assert doc.enabled and not doc.api_key
    create_custom_fields({'CRM Note':[{'fieldname':'custom_clubunio_request_id','label':'Website inquiry ID',
        'fieldtype':'Data','length':64,'unique':1,'hidden':1,'read_only':1,'insert_after':'added_on'}]})
    for language in ['de','en']:
        source='Website inquiry ID'
        name=frappe.db.get_value('Translation',{'language':language,'source_text':source})
        if not name:frappe.get_doc({'doctype':'Translation','language':language,'source_text':source,
            'translated_text':copy[language]['field_label']}).insert()
        else:assert frappe.db.get_value('Translation',name,'translated_text')==copy[language]['field_label']
    if not frappe.db.exists('UTM Source','ClubUnio Website'):
        frappe.get_doc({'doctype':'UTM Source','name':'ClubUnio Website','slug':'clubunio-website','description':'https://clubunio.com'}).insert()
    frappe.db.commit();frappe.clear_cache();frappe.set_user(user)
    assert frappe.has_permission('Lead','create')and frappe.has_permission('Lead','read')and frappe.has_permission('Lead','write')
    for doctype in ['Sales Invoice','Payment Entry','Bank Transaction','Quotation','Customer','Supplier']:
        assert not frappe.has_permission(doctype,'create'),doctype
    frappe.set_user('Administrator')
    return {'crm_role_only':True,'no_api_credentials':True,'payment_permissions':False,'unique_request_ids':True}
