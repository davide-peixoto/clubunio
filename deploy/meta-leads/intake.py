"""Native ERPNext intake, called with JSON over stdin by the private worker."""
def ingest(payload, copy):
    import frappe
    from meta_model import note, PAGE, FORMS, request_id, require
    require(payload['page_id'] == PAGE and payload['form_id'] in FORMS, 'unapproved_scope')
    require(payload['request_id'] == request_id(payload['meta_id'], payload['form_id']), 'invalid_pending_identity')
    frappe.set_user('website-crm@clubunio.com')
    old = frappe.db.get_value('CRM Note', {'custom_clubunio_request_id': payload['request_id']},
                              ['parent', 'parenttype'], as_dict=True)
    if old:
        require(old.parenttype == 'Lead', 'unexpected_existing_request')
        frappe.get_doc('Lead', old.parent).check_permission('read')
        return {'lead': old.parent, 'duplicate': True}
    frappe.utils.validate_email_address(payload['email'], throw=True)
    matches = frappe.get_all('Lead', filters={'email_id': payload['email']}, pluck='name', limit=2)
    require(len(matches) <= 1, 'ambiguous_existing_contact')
    if matches:
        lead = frappe.get_doc('Lead', matches[0])
        lead.check_permission('write')
    else:
        lead = frappe.new_doc('Lead')
        values = dict(first_name=payload['name'], company_name=payload['club'], email_id=payload['email'],
                      mobile_no=payload['phone'], lead_owner='info@clubunio.com', language=payload['locale'],
                      utm_source='Meta Lead Ads')
        # Long role descriptions remain complete in the note instead of truncation.
        if len(payload['role']) <= 140:
            values['job_title'] = payload['role']
        lead.update(values)
    lead.append('notes', {'note': note(payload, copy), 'added_by': 'website-crm@clubunio.com',
                           'added_on': frappe.utils.now_datetime(),
                           'custom_clubunio_request_id': payload['request_id']})
    if lead.is_new():
        lead.insert()
    else:
        lead.save()
    frappe.db.commit()
    return {'lead': lead.name, 'duplicate': False}
