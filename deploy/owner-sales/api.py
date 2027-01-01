# Native authenticated Frappe Server Script API; concatenated after guards.py.
if frappe.session.user != 'info@clubunio.com':
    frappe.throw(_('Only the ClubUnio sales owner may use this action.'))
case = frappe.get_doc('ClubUnio Sales Case', frappe.form_dict.sales_case)
case.check_permission('write')
lead = guard(case, 'scope')
action = frappe.form_dict.action
if (lead.status == 'Do Not Contact' or lead.disabled) and action not in ['cancel_mail', 'reply']:
    frappe.throw(_('This lead must not be contacted.'))
if action == 'draft':
    kind = frappe.form_dict.kind
    allowed = ['invitation', 'demo_confirmation', 'demo_reminder', 'after_demo', 'offer', 'followup_1', 'followup_2', 'order_confirmation', 'closure']
    if kind not in allowed:
        frappe.throw(_('Invalid sales email type.'))
    if kind == 'order_confirmation' and case.stage != 'Won':
        frappe.throw(_('Confirm the booking before preparing its confirmation.'))
    template = frappe.get_doc('Email Template', 'ClubUnio Sales ' + kind + ' ' + case.language.upper())
    body = frappe.render_template(template.response_html, {'doc': case})
    subject = frappe.render_template(template.subject, {'doc': case})
    matching = frappe.get_all('ClubUnio Sales Mail', filters={'sales_case': case.name, 'kind': kind, 'status': 'Draft'}, fields=['name','case_revision','body','subject','recipient'])
    existing = [row.name for row in matching if row.case_revision and frappe.utils.get_datetime(row.case_revision) == frappe.utils.get_datetime(case.modified) and row.body == body and row.subject == subject and row.recipient == lead.email_id]
    if existing:
        mail = frappe.get_doc('ClubUnio Sales Mail', existing[0])
    else:
        mail = frappe.get_doc({'doctype': 'ClubUnio Sales Mail', 'company': 'Clubunio', 'sales_case': case.name,
            'case_revision': case.modified, 'kind': kind, 'language': case.language, 'status': 'Draft', 'recipient': lead.email_id,
            'subject': subject, 'body': body, 'draft_key': 'manual:' + frappe.utils.generate_hash(length=32)})
        mail.insert()
    frappe.response['message'] = {'doctype': mail.doctype, 'name': mail.name}
elif action == 'opportunity':
    if case.opportunity:
        opportunity = frappe.get_doc('Opportunity', case.opportunity)
    else:
        opportunity = frappe.get_doc({'doctype': 'Opportunity', 'company': 'Clubunio',
            'opportunity_from': 'Lead', 'party_name': case.lead, 'contact_email': lead.email_id,
            'custom_clubunio_sales_case': case.name, 'currency': 'CHF', 'language': case.language})
        opportunity.insert()
    frappe.response['message'] = {'doctype': opportunity.doctype, 'name': opportunity.name}
elif action == 'quotation':
    if not case.package:
        frappe.throw(_('Choose the membership package first.'))
    rates = {'50': 348, '150': 588, '500': 1188, '1000': 1788}
    if case.package not in rates:
        frappe.throw(_('Choose the membership package first.'))
    if case.pilot_approved:
        guard(case, 'case')
    item = 'CU-SUB-' + case.package
    description = _('ClubUnio annual subscription, up to {0} members. Standard scope as agreed. Includes software for one signage screen; no hardware.', lang=case.language).replace('{0}', case.package)
    items = [{'item_code': item, 'qty': 1, 'rate': rates[case.package], 'description': description}]
    if case.pilot_approved:
        items.append({'item_code': 'CU-PILOT-APP', 'qty': 1, 'rate': 0,
            'description': _('One-time standard club app setup with club logo and colours. No custom development or external fees. Annual subscription remains payable.', lang=case.language)})
    quote = frappe.get_doc({'doctype': 'Quotation', 'company': 'Clubunio', 'quotation_to': 'Lead',
        'party_name': case.lead, 'custom_clubunio_sales_case': case.name,
        'opportunity': case.opportunity, 'order_type': 'Sales', 'currency': 'CHF',
        'selling_price_list': 'ClubUnio Annual CHF', 'transaction_date': frappe.utils.today(),
        'valid_till': frappe.utils.add_days(frappe.utils.today(), 14), 'language': case.language,
        'contact_email': lead.email_id, 'items': items,
        'terms': _('Annual billing. Contract start, scope, tax treatment and applicable terms must be reviewed before release.', lang=case.language)})
    quote.insert()
    frappe.response['message'] = {'doctype': quote.doctype, 'name': quote.name}
elif action == 'reply':
    case.last_response_at = frappe.utils.now_datetime()
    case.next_follow_up = None
    case.save()
    frappe.response['message'] = {'doctype': case.doctype, 'name': case.name}
elif action == 'cancel_mail':
    mail = frappe.get_doc('ClubUnio Sales Mail', frappe.form_dict.mail)
    if mail.sales_case != case.name or mail.company != 'Clubunio' or mail.status != 'Approved':
        frappe.throw(_('Only an approved email for this case may be cancelled.'))
    mail.status = 'Cancelled'
    mail.save()
    frappe.response['message'] = {'doctype': mail.doctype, 'name': mail.name}
else:
    frappe.throw(_('Invalid sales action.'))
