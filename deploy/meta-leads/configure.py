"""Owner-only prerequisite for the future gated release, not run automatically."""


def configure():
    import frappe
    from meta_model import require
    frappe.set_user('Administrator')
    require(frappe.db.exists('User', 'website-crm@clubunio.com'), 'existing_crm_role_required')
    field = frappe.get_meta('CRM Note').get_field('custom_clubunio_request_id')
    require(field and field.unique and int(field.length) >= 64, 'unique_crm_request_id_required')
    if not frappe.db.exists('UTM Source', 'Meta Lead Ads'):
        frappe.get_doc({'doctype': 'UTM Source', 'name': 'Meta Lead Ads', 'slug': 'meta-lead-ads',
                        'description': 'ClubUnio Facebook/Instagram instant-form inquiries'}).insert()
    frappe.set_user('website-crm@clubunio.com')
    for permission in ['read', 'write', 'create']:
        require(frappe.has_permission('Lead', permission), 'existing_crm_role_required')
    for doctype in ['Customer', 'Quotation', 'Sales Invoice', 'Payment Entry', 'Bank Transaction']:
        require(not frappe.has_permission(doctype, 'create'), 'crm_role_too_broad')
    frappe.db.commit()
    return {'source_ready': True, 'existing_lead_role_only': True}
