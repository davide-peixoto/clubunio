"""Real Frappe checks, exclusively in a restored isolated ERP site."""
def acceptance(package):
    import frappe
    import hashlib
    import json
    import sys
    import types

    model = types.ModuleType('meta_model')
    exec(package['model'], model.__dict__)
    sys.modules['meta_model'] = model
    namespace = {}
    exec(package['configure'], namespace)
    configure = namespace['configure']
    exec(package['intake'], namespace)
    ingest = namespace['ingest']

    def rows(doctype, names=None):
        where = ''
        args = ()
        if names is not None:
            if not names:
                return []
            where = ' WHERE name IN (' + ','.join(['%s'] * len(names)) + ')'
            args = tuple(names)
        values = frappe.db.sql('SELECT * FROM `tab' + doctype + '`' + where + ' ORDER BY name', args, as_dict=True)
        return hashlib.sha256(json.dumps(values, default=str, sort_keys=True).encode()).hexdigest()

    unchanged = ['Company', 'Account', 'Customer', 'Supplier', 'Opportunity', 'Quotation',
                 'Sales Invoice', 'Payment Entry', 'Bank Transaction', 'Communication', 'Email Queue']
    before = {table: rows(table) for table in unchanged}
    original_leads = frappe.get_all('Lead', pluck='name')
    original_notes = frappe.get_all('CRM Note', pluck='name')
    lead_before = rows('Lead', original_leads)
    notes_before = rows('CRM Note', original_notes)
    setup = configure()
    assert configure() == setup
    assert all(rows(table) == before[table] for table in unchanged)

    config = dict(page_id=model.PAGE, form_id=model.FORM, locale='de',
                  fields=dict(name='full_name', email='email', club='club', role='role', phone='phone_number'))
    def payload(identity, email='meta-qa@example.invalid'):
        raw = dict(id=identity, form_id=model.FORM, created_time='2026-12-31T16:00:00Z', field_data=[
            dict(name='full_name', values=['Synthetic Meta Contact']),
            dict(name='email', values=[email]), dict(name='club', values=['Synthetic Meta Club']),
            dict(name='role', values=['Volunteer <script>unsafe()</script>']),
            dict(name='phone_number', values=['+410123456789'])])
        return model.normalise(raw, config)

    first = ingest(payload('99999900001'), package['copy'])
    repeated = ingest(payload('99999900001'), package['copy'])
    assert first['lead'] == repeated['lead'] and repeated['duplicate']
    lead = frappe.get_doc('Lead', first['lead'])
    assert len(lead.notes) == 1 and '&lt;script&gt;' in lead.notes[0].note
    assert lead.utm_source == 'Meta Lead Ads' and lead.lead_owner == 'info@clubunio.com'
    assert lead.mobile_no == '+410123456789'

    english = payload('99999900002')
    english.update(locale='en', name='Do not overwrite existing name', club='Do not overwrite existing club')
    again = ingest(english, package['copy'])
    lead.reload()
    assert again['lead'] == first['lead'] and len(lead.notes) == 2
    assert lead.first_name == 'Synthetic Meta Contact' and lead.company_name == 'Synthetic Meta Club'
    assert package['copy']['en']['intro'] in lead.notes[1].note

    frappe.set_user('Administrator')
    lead.status = 'Do Not Contact'
    lead.save()
    frappe.db.commit()
    ingest(payload('99999900003'), package['copy'])
    lead.reload()
    assert lead.status == 'Do Not Contact' and len(lead.notes) == 3

    # A manually entered contact is reused without changing its original source.
    frappe.set_user('Administrator')
    manual = frappe.get_doc(dict(doctype='Lead', first_name='Synthetic Manual Contact',
                                 company_name='Synthetic Manual Club', email_id='meta-manual@example.invalid',
                                 lead_owner='info@clubunio.com'))
    manual.insert()
    frappe.db.commit()
    reused = ingest(payload('99999900004', 'meta-manual@example.invalid'), package['copy'])
    manual.reload()
    assert reused['lead'] == manual.name and len(manual.notes) == 1
    assert manual.first_name == 'Synthetic Manual Contact' and not manual.utm_source

    # Two contacts to the same email must be held for manual review.
    frappe.set_user('Administrator')
    # The real site prevents new duplicate emails by default. Model a legacy
    # duplicate in this isolated fixture using ERPNext's own explicit setting,
    # then restore the setting before testing the importer's stricter guard.
    duplicate_setting = frappe.db.get_single_value('CRM Settings', 'allow_lead_duplication_based_on_emails')
    frappe.db.set_single_value('CRM Settings', 'allow_lead_duplication_based_on_emails', 1)
    second = frappe.get_doc(dict(doctype='Lead', first_name='Synthetic Duplicate Contact',
                                company_name='Synthetic Duplicate Club', email_id='meta-manual@example.invalid'))
    try:
        second.insert()
    finally:
        frappe.db.set_single_value('CRM Settings', 'allow_lead_duplication_based_on_emails', duplicate_setting)
    frappe.db.commit()
    assert frappe.db.get_single_value('CRM Settings', 'allow_lead_duplication_based_on_emails') == duplicate_setting
    try:
        ingest(payload('99999900005', 'meta-manual@example.invalid'), package['copy'])
    except model.BridgeError as error:
        assert str(error) == 'ambiguous_existing_contact'
        frappe.db.rollback()
    else:
        raise AssertionError('Ambiguous email was silently accepted')

    # Pilot inquiries reuse the demo contact without overwriting contact details.
    pilot_config = dict(config, form_id=model.PILOT_FORM,
                        fields={k:v for k,v in config['fields'].items() if k in ('name','email','club')})
    for locale in ('de', 'en'):
        raw = dict(id='9999990010' + str(len(lead.notes)), form_id=model.PILOT_FORM,
                   created_time='2027-01-01T12:00:00Z', field_data=[
                       dict(name='full_name', values=['Pilot must not overwrite']),
                       dict(name='email', values=['meta-qa@example.invalid']),
                       dict(name='club', values=['Pilot must not overwrite'])])
        pilot_payload = model.normalise(raw, dict(pilot_config, locale=locale))
        result = ingest(pilot_payload, package['copy'])
        assert result['lead'] == first['lead']
        assert ingest(pilot_payload, package['copy'])['duplicate']
        lead.reload()
        assert lead.status == 'Do Not Contact' and lead.mobile_no == '+410123456789'
        assert lead.first_name == 'Synthetic Meta Contact' and lead.company_name == 'Synthetic Meta Club'
        assert package['copy'][locale]['pilot_intro'] in lead.notes[-1].note
    pilot_payload.update(meta_id='99999900201', request_id=model.request_id('99999900201', model.PILOT_FORM),
                         email='pilot-new@example.invalid')
    result = ingest(pilot_payload, package['copy'])
    new_pilot = frappe.get_doc('Lead', result['lead'])
    assert not new_pilot.mobile_no and not new_pilot.job_title and len(new_pilot.notes) == 1
    assert ingest(pilot_payload, package['copy'])['duplicate']

    assert rows('Lead', original_leads) == lead_before
    assert rows('CRM Note', original_notes) == notes_before
    assert all(rows(table) == before[table] for table in unchanged)
    return dict(native_erp=True, setup_idempotent=True, replay_idempotent=True, pilot_form=True,
                existing_contact_reused=True, existing_source_preserved=True,
                ambiguous_email_held=True, do_not_contact_preserved=True, de_en_notes=True,
                html_escaped=True, original_phone_preserved=True, original_leads_unchanged=len(original_leads),
                original_notes_unchanged=len(original_notes), protected_tables_unchanged=len(unchanged),
                no_mail_or_financial_writes=True)
