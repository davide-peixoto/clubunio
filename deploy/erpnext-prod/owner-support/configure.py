"""Native owner-only ERP support integration. No invoices, payments or email activation."""
import secrets

USER='owner-interface@clubunio.com'
ROLE='ClubUnio Owner Interface'

def existing_secret(user, supplied):
    from frappe.utils import password
    check = getattr(password, "check_api_secret", None)
    if check is None:
        return user.get_password("api_secret")
    if not supplied or supplied.get("api_key") != user.api_key:
        raise ValueError("Existing owner credentials required")
    secret = supplied.get("api_secret")
    if not secret or not check(user.name, secret):
        raise ValueError("Owner secret does not match. No key rotated.")
    return secret


def configure(copy, supplied=None):
    import frappe
    from frappe.custom.doctype.custom_field.custom_field import create_custom_fields
    frappe.set_user('Administrator')
    deny={key:0 for key in ['read','write','create','delete','submit','cancel','amend','email','print','export','import','share','report','select']}
    if not frappe.db.exists('Role',ROLE):frappe.get_doc({'doctype':'Role','role_name':ROLE,'desk_access':0}).insert()
    if not frappe.db.exists('DocType','ClubUnio Support Reply'):
        frappe.get_doc({'doctype':'DocType','name':'ClubUnio Support Reply','module':'Custom','custom':1,'autoname':'hash',
            'is_submittable':1,'track_changes':1,'fields':[
                {'fieldname':'issue','fieldtype':'Link','options':'Issue','label':'Issue','reqd':1,'in_list_view':1},
                {'fieldname':'body','fieldtype':'Long Text','label':'Reply','reqd':1},
                {'fieldname':'visible_to_club','fieldtype':'Check','label':'Visible to club','default':'0','in_list_view':1,
                    'description':'Only checked and submitted replies are delivered to the club. Drafts and internal notes remain private.'}],
            'permissions':[{'role':'System Manager','read':1,'write':1,'create':1,'delete':1,'submit':1,'cancel':1},
                {'role':ROLE,**deny,'read':1}]}).insert()
    create_custom_fields({
        'Customer':[{'fieldname':'custom_clubunio_owner_reference','label':'ClubUnio owner reference','fieldtype':'Data','length':140,'unique':1}],
        'Issue':[{'fieldname':'custom_clubunio_owner_reference','label':'ClubUnio owner reference','fieldtype':'Data','length':140,'unique':1,'read_only':1},
            {'fieldname':'custom_clubunio_tenant_reference','label':'ClubUnio club reference','fieldtype':'Data','length':140,'read_only':1},
            {'fieldname':'custom_clubunio_platform_url','label':'ClubUnio support link','fieldtype':'Data','length':500,'read_only':1}],
        'Comment':[{'fieldname':'custom_clubunio_owner_reference','label':'ClubUnio owner reference','fieldtype':'Data','length':140,'unique':1,'hidden':1,'read_only':1}],
    })
    for doctype,permissions in [('Customer',{'read':1,'create':1}),('Issue',{'read':1,'create':1,'write':1}),('Comment',{'read':1,'create':1})]:
        rows=frappe.get_all('Custom DocPerm',filters={'parent':doctype,'role':ROLE},fields=['name','read','write','create','submit','cancel','delete'])
        if not rows:frappe.get_doc({'doctype':'Custom DocPerm','parent':doctype,'parenttype':'DocType','parentfield':'permissions','role':ROLE,'permlevel':0,**deny,**permissions}).insert()
        else:
            assert len(rows)==1 and all(not rows[0][k]for k in ['submit','cancel','delete'])
            assert all(bool(rows[0][k])==bool(permissions.get(k,0))for k in ['read','write','create'])
    if not frappe.db.exists('User',USER):
        frappe.get_doc({'doctype':'User','email':USER,'first_name':'ClubUnio Owner Interface','enabled':1,'user_type':'System User',
            'send_welcome_email':0,'new_password':secrets.token_urlsafe(64),'roles':[{'role':ROLE}]}).insert()
    user=frappe.get_doc('User',USER);assert user.enabled and {r.role for r in user.roles}<={ROLE,'All','Guest','Desk User','System User'}
    if not user.api_key:
        from frappe.core.doctype.user.user import generate_keys
        secret=generate_keys(USER)['api_secret'];user.reload()
    else:secret=existing_secret(user, supplied)
    for language,values in copy.items():
        for source,target in values.items():
            found=frappe.db.get_value('Translation',{'language':language,'source_text':source})
            if not found:frappe.get_doc({'doctype':'Translation','language':language,'source_text':source,'translated_text':target}).insert()
            else:assert frappe.db.get_value('Translation',found,'translated_text')==target
    script="""frappe.ui.form.on('Issue', {refresh(frm) {
 if (frm.doc.custom_clubunio_owner_reference) frm.add_custom_button(__('Reply in ClubUnio'), () => {
  frappe.new_doc('ClubUnio Support Reply', {issue: frm.doc.name});
 });
 if (frm.doc.custom_clubunio_platform_url) {
  try {
   const url = new URL(frm.doc.custom_clubunio_platform_url);
   if (['https://app.clubunio.com','https://stage.clubunio.com','https://dev.clubunio.ch'].includes(url.origin) && url.pathname === '/platform/support') {
    frm.add_custom_button(__('Open in ClubUnio'), () => window.open(url.href, '_blank', 'noopener,noreferrer'));
   }
  } catch (_) {}
 }
}});"""
    if not frappe.db.exists('Client Script','ClubUnio Issue Reply'):
        frappe.get_doc({'doctype':'Client Script','name':'ClubUnio Issue Reply','dt':'Issue','view':'Form','enabled':1,'script':script}).insert()
    else:assert frappe.db.get_value('Client Script','ClubUnio Issue Reply','script')==script
    frappe.db.commit();frappe.clear_cache();frappe.set_user(USER)
    assert frappe.has_permission('Customer','create')and frappe.has_permission('Issue','create')and frappe.has_permission('Comment','create')
    for doctype in ['Sales Invoice','Purchase Invoice','Payment Entry','Bank Transaction','Quotation']:
        assert not frappe.has_permission(doctype,'create'),doctype
    assert not frappe.has_permission('ClubUnio Support Reply','submit')
    assert not frappe.has_permission('ClubUnio Support Reply','create')
    frappe.set_user('Administrator')
    return {'api_key':user.api_key,'api_secret':secret,'user':USER,'support_only':True,'financial_permissions':False}
