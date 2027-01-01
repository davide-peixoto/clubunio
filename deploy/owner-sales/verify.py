"""Read-only preservation proof, executed inside the exact owner ERP site."""
def inspect_state():
    import hashlib
    import json
    import frappe
    tables = ['Lead', 'CRM Note', 'Company', 'Account', 'Customer', 'Supplier', 'Opportunity',
              'Quotation', 'Sales Order', 'Sales Invoice', 'Payment Entry', 'Bank Transaction',
              'Communication', 'Email Queue', 'Email Account']
    checks = {}
    for table in tables:
        rows = frappe.get_all(table, fields=['*'], order_by='name')
        checks[table] = dict(count=len(rows), sha256=hashlib.sha256(
            json.dumps(rows, default=str, sort_keys=True).encode()).hexdigest())
    rights=['read','write','create','submit','cancel','delete','email','print']
    permissions={t:{p:frappe.has_permission(t,p,user='info@clubunio.com') for p in rights}
        for t in ['Lead','Opportunity','Quotation','Sales Order','Customer','ToDo','Event','Communication','Email Template','Email Account']}
    return dict(tables=checks, roles=sorted(frappe.get_roles('info@clubunio.com')), permissions=permissions,
        mail_muted=bool(frappe.conf.mute_emails), scheduler_paused=bool(frappe.conf.pause_scheduler))


def verify(before):
    import frappe
    after = inspect_state()
    if before['tables'] != after['tables']:
        changed = [t for t in before['tables'] if before['tables'][t] != after['tables'][t]]
        raise RuntimeError('protected_erp_data_changed:' + ','.join(changed))
    if set(after['roles']) != set(before['roles']) | {'ClubUnio Sales'}:
        raise RuntimeError('existing_roles_changed')
    if after['permissions'] != before['permissions']:
        raise RuntimeError('existing_effective_permissions_changed')
    if not after['mail_muted'] or not after['scheduler_paused']:
        raise RuntimeError('global_delivery_flags_changed')
    cases = frappe.get_all('ClubUnio Sales Case', fields=['name', 'company', 'lead', 'stage'])
    for case in cases:
        lead = frappe.get_doc('Lead', case.lead)
        if case.company != 'Clubunio' or lead.company != 'Clubunio' or lead.status == 'Do Not Contact':
            raise RuntimeError('case_company_boundary_failed')
        if case.stage != 'New enquiry':
            raise RuntimeError('unexpected_initial_stage')
    mails = frappe.get_all('ClubUnio Sales Mail', fields=['name', 'sales_case', 'company', 'status'])
    if any(m.company != 'Clubunio' or m.status != 'Draft' for m in mails):
        raise RuntimeError('unexpected_initial_mail_state')
    return dict(existing_tables_preserved=len(before['tables']), existing_leads_preserved=before['tables']['Lead']['count'],
        existing_notes_preserved=before['tables']['CRM Note']['count'], existing_roles_preserved=True,
        company_boundary=True, cases=len(cases), drafts=len(mails), outbound_messages_sent=0,
        native_mail_queue_unchanged=True, global_mail_and_scheduler_flags_preserved=True)
