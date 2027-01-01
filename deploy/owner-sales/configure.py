"""Owner-only native ERP configuration. No mail or financial transactions."""
import json
import base64
import hashlib

from policy import CASE, MAIL, SETTINGS, COMPANY, OWNER, WORKER, ROLE, WORKER_ROLE, STAGES, KINDS, PRICES


def setup(package):
    import frappe
    import secrets
    from frappe.custom.doctype.custom_field.custom_field import create_custom_fields
    frappe.set_user('Administrator')
    if not frappe.db.exists('Company', COMPANY):
        raise RuntimeError('operator_company_missing')
    if frappe.local.site != 'erp.clubunio.com' and not package.get('isolated_test'):
        raise RuntimeError('operator_site_required')
    changes = []

    def ensure(dt, name, values):
        if frappe.db.exists(dt, name):
            doc = frappe.get_doc(dt, name)
            for key, value in values.items():
                if isinstance(value, (list, dict)):
                    continue
                if dt == 'Workspace' and key == 'content':
                    if json.loads(doc.content) != json.loads(value):
                        raise RuntimeError('existing_workspace_content_conflict')
                    continue
                if str(doc.get(key) or '') != str(value or ''):
                    raise RuntimeError('existing_configuration_conflict:' + dt + ':' + key)
            return doc
        doc = frappe.get_doc(dict(doctype=dt, name=name, **values))
        doc.insert()
        changes.append((dt, doc.name))
        return doc

    for role in (ROLE, WORKER_ROLE):
        ensure('Role', role, dict(role_name=role, desk_access=int(role == ROLE)))
    owner = frappe.get_doc('User', OWNER)
    if ROLE not in frappe.get_roles(OWNER):
        owner.append('roles', {'role': ROLE}); owner.save()
    if not frappe.db.exists('User', WORKER):
        frappe.get_doc(dict(doctype='User', email=WORKER, first_name='ClubUnio sales worker',
            enabled=1, user_type='System User', send_welcome_email=0,
            new_password=secrets.token_urlsafe(64), roles=[{'role': WORKER_ROLE}])).insert()
    user = frappe.get_doc('User', WORKER)
    if user.api_key or {r.role for r in user.roles} - {WORKER_ROLE, 'All', 'Guest', 'Desk User', 'System User'}:
        raise RuntimeError('worker_role_conflict')

    def field(name, label, kind='Data', **kw):
        return dict(fieldname=name, label=label, fieldtype=kind, **kw)
    case_fields = [
        field('title', 'Title', read_only=1),
        field('company', 'Company', 'Link', options='Company', default=COMPANY, reqd=1, read_only=1),
        field('lead', 'Lead', 'Link', options='Lead', reqd=1, unique=1, in_list_view=1),
        field('stage', 'Sales stage', 'Select', options='\n'.join(STAGES), default=STAGES[0], reqd=1, in_list_view=1, in_standard_filter=1),
        field('club_name', 'Club name', read_only=1, in_list_view=1),
        field('contact_name', 'Contact name', read_only=1),
        field('recipient', 'Recipient', options='Email', read_only=1),
        field('language', 'Language', 'Select', options='de\nen', default='de', reqd=1),
        field('account_manager', 'Account manager', 'Link', options='User', default=OWNER, reqd=1, read_only=1),
        field('pilot_enquiry', 'Pilot enquiry', 'Check', read_only=1),
        field('pilot_approved', 'Pilot place approved', 'Check'),
        field('package', 'Membership package', 'Select', options='\n50\n150\n500\n1000'),
        field('member_count', 'Member count', 'Int'),
        field('next_follow_up', 'Next follow-up', 'Date', in_list_view=1),
        field('demo_section', 'Demo', 'Section Break'),
        field('demo_duration', 'Demo duration (minutes)', 'Int', default='30', read_only=1),
        field('proposed_times', 'Proposed times', 'Small Text'),
        field('booking_url', 'Bookings link', options='URL', length=1000),
        field('demo_starts', 'Demo starts', 'Datetime'), field('demo_ends', 'Demo ends', 'Datetime'),
        field('meeting_url', 'Teams meeting link', options='URL', length=2000),
        field('demo_event', 'Demo calendar event', 'Link', options='Event', read_only=1),
        field('demo_notes', 'Demo outcome', 'Small Text'),
        field('offer_section', 'Quotation', 'Section Break'),
        field('opportunity', 'Opportunity', 'Link', options='Opportunity'),
        field('quotation', 'Quotation', 'Link', options='Quotation'),
        field('commercial_review', 'Commercial review completed', 'Check'),
        field('terms_reference', 'Contract terms reference', 'Small Text'),
        field('offer_sent_at', 'Offer sent at', 'Datetime'),
        field('accepted_on', 'Acceptance date', 'Date'),
        field('acceptance_evidence', 'Acceptance evidence', 'Small Text'),
        field('customer', 'Customer', 'Link', options='Customer'),
        field('sales_order', 'Sales Order', 'Link', options='Sales Order'),
        field('last_response_at', 'Last response', 'Datetime', read_only=1),
        field('last_outbound_at', 'Last outbound email', 'Datetime', read_only=1),
        field('followup_count', 'Follow-up count', 'Int', read_only=1),
        field('close_reason', 'Close or pause reason', 'Small Text'),
    ]
    mail_fields = [
        field('company', 'Company', 'Link', options='Company', default=COMPANY, reqd=1, read_only=1),
        field('sales_case', 'Sales case', 'Link', options=CASE, reqd=1, in_list_view=1),
        field('case_revision', 'Sales case revision', 'Datetime', read_only=1, hidden=1),
        field('kind', 'Email type', 'Select', options='\n'.join(KINDS), reqd=1, in_list_view=1),
        field('language', 'Language', 'Select', options='de\nen', reqd=1),
        field('status', 'Status', 'Select', options='Draft\nApproved\nSending\nSent\nReview\nCancelled', default='Draft', reqd=1, read_only=1, in_list_view=1),
        field('recipient', 'Recipient', options='Email', reqd=1), field('subject', 'Subject', 'Small Text', reqd=1),
        field('body', 'Content', 'Text Editor', reqd=1),
        field('draft_key', 'Draft key', unique=1, read_only=1, hidden=1),
        field('approved_by', 'Approved by', 'Link', options='User', read_only=1),
        field('approved_at', 'Approved at', 'Datetime', read_only=1),
        field('approval_snapshot', 'Approval snapshot', 'Code', options='JSON', read_only=1, hidden=1),
        field('communication', 'Communication', 'Link', options='Communication', read_only=1),
        field('message_id', 'Message ID', read_only=1),
        field('sent_at', 'Sent at', 'Datetime', read_only=1),
        field('delivery_message', 'Delivery message', 'Small Text', read_only=1),
    ]
    settings_fields = [field('company', 'Company', 'Link', options='Company', default=COMPANY, read_only=1),
        field('booking_url', 'Bookings link', options='URL', length=1000),
        field('demo_duration', 'Demo duration (minutes)', 'Int', default='30'),
        field('timezone', 'Timezone', default='Europe/Zurich', read_only=1),
        field('delivery_enabled', 'Delivery enabled', 'Check', default='1')]
    permissions = [dict(role=ROLE, read=1, write=1, create=1, print=1, email=1, report=1, export=1),
                   dict(role=WORKER_ROLE, read=1, write=1, create=1, print=1)]
    for name, fields, single in [(CASE, case_fields, 0), (MAIL, mail_fields, 0), (SETTINGS, settings_fields, 1)]:
        ensure('DocType', name, dict(module='CRM', custom=1, issingle=single, track_changes=1,
            autoname='' if single else ('CU-SALES-.YYYY.-.#####' if name == CASE else 'CU-MAIL-.YYYY.-.#####'),
            title_field='title' if name == CASE else ('subject' if name == MAIL else ''),
            fields=fields, permissions=permissions, sort_field='modified', sort_order='DESC'))
    settings = frappe.get_doc(SETTINGS)
    if not frappe.db.get_single_value(SETTINGS, 'company'):
        settings.company = COMPANY; settings.timezone = 'Europe/Zurich'; settings.demo_duration = 30
        settings.booking_url = package['bookings']['url']
        settings.delivery_enabled = 1; settings.save()
    if settings.company != COMPANY:
        raise RuntimeError('settings_company_conflict')
    logo = base64.b64decode(package['logo'])
    from frappe.utils.file_manager import save_file, get_content_hash
    existing_logo = frappe.db.get_value('File', {'content_hash': get_content_hash(logo), 'is_private': 0, 'is_folder': 0}, 'name')
    if existing_logo:
        uploaded = frappe.get_doc('File', existing_logo)
        if hashlib.sha256(uploaded.get_content()).digest() != hashlib.sha256(logo).digest():
            raise RuntimeError('existing_logo_conflict')
    else:
        uploaded = save_file('clubunio-sales-logo-v1.png', logo, SETTINGS, SETTINGS, is_private=0)
    logo_path = uploaded.file_url
    if not logo_path or not logo_path.startswith('/files/') or not logo_path.endswith('.png'):
        raise RuntimeError('logo_url_conflict')
    for dt in ['Opportunity', 'Quotation', 'Sales Order']:
        create_custom_fields({dt: [dict(fieldname='custom_clubunio_sales_case', label='Sales case',
            fieldtype='Link', options=CASE, insert_after='company',
            depends_on='eval:doc.company=="Clubunio"', no_copy=1)]})

    # The worker cannot create quotations, customers, invoices, orders or payments.
    for dt, rights in [('Lead', {'read': 1}), ('ToDo', {'create': 1}),
                       ('Event', {'write': 1, 'create': 1}),
                       ('Communication', {'create': 1}),
                       ('Quotation', {'read': 1, 'print': 1}), ('Sales Order', {'read': 1, 'print': 1}),
                       ('Email Template', {'read': 1}), ('Email Account', {'read': 1})]:
        if not frappe.db.exists('Custom DocPerm', {'parent': dt, 'role': WORKER_ROLE}):
            if not frappe.db.count('Custom DocPerm', {'parent': dt}):
                # Frappe uses the custom permission set as a replacement, not
                # an additive overlay. Preserve every standard permission first.
                keys = {f.fieldname for f in frappe.get_meta('Custom DocPerm').fields} - {
                    'parent','parenttype','parentfield','doctype','name'}
                for permission in frappe.get_meta(dt).permissions:
                    preserved = {k: permission.get(k) for k in keys if permission.get(k) is not None}
                    frappe.get_doc(dict(doctype='Custom DocPerm', parent=dt, parenttype='DocType',
                        parentfield='permissions', **preserved)).insert()
            frappe.get_doc(dict(doctype='Custom DocPerm', parent=dt, parenttype='DocType',
                parentfield='permissions', role=WORKER_ROLE, permlevel=0, **rights)).insert()
    if not frappe.db.exists('User Permission', {'user': WORKER, 'allow': 'Company', 'for_value': COMPANY}):
        frappe.get_doc(dict(doctype='User Permission',user=WORKER,allow='Company',for_value=COMPANY,
            apply_to_all_doctypes=1,is_default=1)).insert()

    guards = package['guards']
    scripts = [('ClubUnio Sales Case Guard', CASE, 'Before Validate', guards + "\nguard(doc, 'case')\n"),
               ('ClubUnio Sales Mail Guard', MAIL, 'Before Validate', guards + "\nguard(doc, 'mail')\n")]
    for dt in ['Opportunity', 'Quotation', 'Sales Order']:
        scripts += [('ClubUnio Sales ' + dt + ' Guard', dt, 'Before Validate', guards + "\nguard(doc, 'linked')\n"),
                    ('ClubUnio Sales ' + dt + ' Link', dt, 'After Save', guards + "\nguard(doc, 'saved')\n")]
    for name, dt, event, script in scripts:
        ensure('Server Script', name, dict(script_type='DocType Event', reference_doctype=dt,
            doctype_event=event, disabled=0, script=script))
    for dt, type_field, name_field in [('ToDo','reference_type','reference_name'),
                                      ('Event','reference_doctype','reference_docname'),
                                      ('Communication','reference_doctype','reference_name')]:
        scoped = "if frappe.session.user == 'sales-crm@clubunio.com':\n    if doc.get('" + type_field + "') != 'ClubUnio Sales Case' or not doc.get('" + name_field + "') or frappe.db.get_value('ClubUnio Sales Case', doc.get('" + name_field + "'), 'company') != 'Clubunio':\n        frappe.throw(_('ClubUnio sales is restricted to the operator company.'))\n"
        ensure('Server Script','ClubUnio Sales Worker '+dt+' Scope',dict(script_type='DocType Event',
            reference_doctype=dt,doctype_event='Before Validate',disabled=0,script=scoped))
    ensure('Server Script', 'ClubUnio Sales Actions', dict(script_type='API', api_method='clubunio_sales_action',
        allow_guest=0, disabled=0, script=guards + '\n' + package['api']))
    # Settings are owner-only and cannot change the company boundary.
    ensure('Server Script', 'ClubUnio Sales Settings Guard', dict(script_type='DocType Event',
        reference_doctype=SETTINGS, doctype_event='Before Validate', disabled=0,
        script="if doc.company != 'Clubunio' or doc.timezone != 'Europe/Zurich':\n    frappe.throw(_('ClubUnio sales is restricted to the operator company.'))\nif doc.booking_url and not (doc.booking_url.startswith('https://bookings.cloud.microsoft/') or doc.booking_url.startswith('https://outlook.office.com/') or doc.booking_url.startswith('https://outlook.office365.com/') or doc.booking_url.startswith('https://book.ms/')):\n    frappe.throw(_('Enter a verified Microsoft Bookings HTTPS link.'))\nif doc.demo_duration not in [15,30,45,60,90,120]:\n    frappe.throw(_('Choose a demo duration between 15 and 120 minutes.'))\n"))
    for dt, name, script in [(CASE, 'ClubUnio Sales Case UI', package['case_js']),
                             (MAIL, 'ClubUnio Sales Mail UI', package['mail_js']),
                             ('Lead', 'ClubUnio Sales Lead UI', package['lead_js'])]:
        ensure('Client Script', name, dict(dt=dt, view='Form', enabled=1, script=script))
    ensure('Client Script', 'ClubUnio Sales Pipeline UI', dict(dt=CASE, view='List', enabled=1, script=package['list_js']))

    copy = package['copy']
    for source, german in copy['translations'].items():
        for lang, translated in [('de', german), ('en', source)]:
            if lang == 'en' or frappe._(source, lang=lang) != source:
                # Keep ERPNext's existing translations; do not alter other modules' wording.
                continue
            name = frappe.db.get_value('Translation', {'language': lang, 'source_text': source, 'context': 'ClubUnio Sales'})
            if not name:
                # Frappe labels look up the unqualified source; do not override an existing translation.
                existing = frappe.db.get_value('Translation', {'language': lang, 'source_text': source})
                if not existing:
                    frappe.get_doc(dict(doctype='Translation', language=lang, source_text=source,
                        translated_text=translated)).insert()
    for kind, variants in copy['emails'].items():
        for lang, parts in variants.items():
            html = package['email_html'].replace('@@logo_url@@', 'https://erp.clubunio.com' + logo_path)
            for key, value in parts.items():
                html = html.replace('@@' + key + '@@', value)
            if lang == 'en':
                html = html.replace('/de/privacy', '/en/privacy')
            ensure('Email Template', 'ClubUnio Sales ' + kind + ' ' + lang.upper(),
                dict(subject=parts['subject'], reference_doctype=CASE, use_html=1, response_html=html))

    ensure('Price List', 'ClubUnio Annual CHF', dict(price_list_name='ClubUnio Annual CHF', selling=1, buying=0,
        currency='CHF', enabled=1))
    for limit, monthly in PRICES:
        code = 'CU-SUB-' + str(limit)
        ensure('Item', code, dict(item_code=code, item_name='ClubUnio ' + str(limit),
            item_group='All Item Groups', stock_uom='Nos', is_stock_item=0, is_sales_item=1,
            include_item_in_manufacturing=0, description='ClubUnio annual subscription, up to ' + str(limit) + ' members.'))
        existing = frappe.db.get_value('Item Price', {'item_code': code, 'price_list': 'ClubUnio Annual CHF'})
        if existing:
            if frappe.db.get_value('Item Price', existing, 'price_list_rate') != monthly * 12:
                raise RuntimeError('existing_price_conflict')
        else:
            frappe.get_doc(dict(doctype='Item Price', item_code=code, price_list='ClubUnio Annual CHF',
                currency='CHF', price_list_rate=monthly * 12, selling=1)).insert()
    ensure('Item', 'CU-PILOT-APP', dict(item_code='CU-PILOT-APP', item_name='ClubUnio club app setup',
        item_group='All Item Groups', stock_uom='Nos', is_stock_item=0, is_sales_item=1,
        include_item_in_manufacturing=0, description=copy['translations'].get('One-time standard club app setup with club logo and colours. No custom development or external fees. Annual subscription remains payable.')))
    ensure('Print Format', 'ClubUnio Sales Offer', dict(doc_type='Quotation', standard='No',
        custom_format=1, print_format_type='Jinja', html=package['quotation_html'].replace('@@logo_url@@', 'https://erp.clubunio.com' + logo_path), disabled=0))
    # Existing global/company print defaults and letterheads remain untouched.
    blocks = [dict(id='cu-sales-header', type='header', data={'text': '<span>ClubUnio Sales</span>', 'col': 12}),
              dict(id='cu-sales-card', type='card', data={'card_name': 'ClubUnio Sales', 'col': 12})]
    ensure('Kanban Board', 'ClubUnio Sales Pipeline', dict(kanban_board_name='ClubUnio Sales Pipeline',
        reference_doctype=CASE, field_name='stage', private=0, is_standard='No', module='CRM',
        filters=json.dumps([[CASE, 'company', '=', COMPANY]]), fields=json.dumps(['club_name','contact_name','next_follow_up']),
        columns=[dict(column_name=stage,status='Active',indicator=('Green' if stage=='Won' else
            'Red' if stage in ['Lost','Do Not Contact'] else 'Orange' if stage=='On hold' else 'Blue')) for stage in STAGES]))
    links = [dict(type='Card Break', label='ClubUnio Sales')]
    for label, dt in [('Sales case', CASE), ('Awaiting review', MAIL), ('ToDo', 'ToDo'),
                      ('Lead', 'Lead'), ('Opportunity', 'Opportunity'), ('Quotation', 'Quotation'),
                      ('Sales Order', 'Sales Order'), ('ClubUnio Sales Settings', SETTINGS)]:
        links.append(dict(type='Link', label=label, link_type='DocType', link_to=dt))
    ensure('Workspace', 'ClubUnio Sales', dict(label='ClubUnio Sales', title='ClubUnio Sales',
        module='CRM', public=0, for_user=OWNER, is_hidden=0,
        content=json.dumps(blocks), links=links,
        shortcuts=[dict(type='DocType', link_to=CASE, label='Sales case', doc_view='Kanban',
                        kanban_board='ClubUnio Sales Pipeline',color='Blue'),
                   dict(type='DocType', link_to=MAIL, label='Awaiting review', doc_view='List',
                        stats_filter=json.dumps({'status': 'Draft'}), color='Orange')]))
    frappe.db.commit(); frappe.clear_cache()
    return {'configured': True, 'created': len(changes), 'company': COMPANY, 'email_templates': 18,
            'financial_transactions_created': 0, 'outbound_messages_sent': 0}
