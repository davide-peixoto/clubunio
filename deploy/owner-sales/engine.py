"""Private operator CRM worker. Drafts and internal tasks; sends only approved mail."""
import datetime as dt
from email.message import EmailMessage
from email.utils import formatdate
import hashlib
import json

from policy import CASE, MAIL, SETTINGS, COMPANY, OWNER, WORKER, TERMINAL, business_date, snapshot


def draft(case, kind, key):
    import frappe
    if frappe.db.exists(MAIL, {'draft_key': key}):
        return False
    lead = frappe.get_doc('Lead', case.lead)
    template = frappe.get_doc('Email Template', 'ClubUnio Sales ' + kind + ' ' + case.language.upper())
    frappe.get_doc(dict(doctype=MAIL, company=COMPANY, sales_case=case.name, kind=kind,
        case_revision=case.modified,
        language=case.language, status='Draft', recipient=lead.email_id,
        subject=frappe.render_template(template.subject, {'doc': case}),
        body=frappe.render_template(template.response_html, {'doc': case}), draft_key=key)).insert()
    return True


def task(case):
    import frappe
    existing = frappe.get_all('ToDo', filters={'reference_type': CASE, 'reference_name': case.name,
        'allocated_to': OWNER, 'status': 'Open'}, pluck='name')
    if case.stage in TERMINAL:
        for name in existing:
            frappe.db.set_value('ToDo', name, 'status', 'Closed')
        return 0
    language = case.language
    description = frappe._('ClubUnio Sales', lang=language) + ': ' + frappe.utils.escape_html(case.club_name or '') + ' · ' + frappe._(case.stage, lang=language)
    due = case.next_follow_up or business_date(frappe.utils.today(), 1)
    if existing:
        # Only this case's own task, never unrelated assignments.
        old = frappe.db.get_value('ToDo', existing[0], ['date', 'description'], as_dict=True)
        if str(old.date) != str(due) or old.description != description:
            frappe.db.set_value('ToDo', existing[0], {'date': due, 'description': description})
        return 0
    frappe.get_doc(dict(doctype='ToDo', allocated_to=OWNER, assigned_by=WORKER,
        description=description, date=due, priority='Medium', reference_type=CASE,
        reference_name=case.name, status='Open')).insert()
    return 1


def sync(today=None):
    import frappe
    frappe.set_user(WORKER)
    today = today or frappe.utils.today()
    settings = frappe.get_doc(SETTINGS)
    if settings.company != COMPANY:
        raise RuntimeError('operator_company_required')
    stats = dict(cases_created=0, drafts_created=0, tasks_created=0, demos_created=0)
    for row in frappe.get_all('Lead', filters={'company': COMPANY, 'disabled': 0},
                              fields=['name', 'email_id', 'status', 'language']):
        if row.status == 'Do Not Contact' or not row.email_id or row.email_id.endswith('.invalid'):
            continue
        if not frappe.db.exists(CASE, {'lead': row.name}):
            lead = frappe.get_doc('Lead', row.name)
            pilot = any('921305237728072' in (n.note or '') for n in lead.notes)
            frappe.get_doc(dict(doctype=CASE, company=COMPANY, lead=lead.name, stage='New enquiry',
                language=row.language if row.language in ('de', 'en') else 'de', account_manager=OWNER,
                pilot_enquiry=int(pilot), booking_url=settings.booking_url,
                demo_duration=settings.demo_duration,
                next_follow_up=business_date(today, 1))).insert()
            stats['cases_created'] += 1
    for name in frappe.get_all(CASE, filters={'company': COMPANY}, pluck='name'):
        case = frappe.get_doc(CASE, name)
        lead = frappe.get_doc('Lead', case.lead)
        if lead.company != COMPANY:
            raise RuntimeError('case_scope_conflict')
        if lead.status == 'Do Not Contact' or lead.disabled:
            if case.stage != 'Do Not Contact':
                case.stage = 'Do Not Contact'; case.save()
        if case.stage == 'Won' and frappe.db.get_value('Sales Order', case.sales_order, 'docstatus') != 1:
            case.stage = 'On hold'
            case.close_reason = frappe._('Sales order cancelled; review booking.', lang=case.language)
            case.save()
        stats['tasks_created'] += task(case)
        case.reload()
        if case.stage in TERMINAL:
            for mail in frappe.get_all(MAIL, filters={'sales_case': case.name,
                'status': ['in', ['Draft', 'Approved']]}, fields=['name', 'kind']):
                if (case.stage == 'Won' and mail.kind == 'order_confirmation') or (case.stage == 'Lost' and mail.kind == 'closure'):
                    continue
                frappe.db.set_value(MAIL, mail.name, 'status', 'Cancelled')
        else:
            if case.stage == 'New enquiry':
                stats['drafts_created'] += int(draft(case, 'invitation', case.name + ':invitation'))
            if case.stage == 'Demo scheduled':
                if not case.demo_event:
                    event = frappe.get_doc(dict(doctype='Event', subject=frappe._('ClubUnio demo', lang=case.language), event_type='Private',
                        starts_on=case.demo_starts, ends_on=case.demo_ends, send_reminder=0,
                        reference_doctype=CASE, reference_docname=case.name, description=case.meeting_url or '',
                        event_participants=[dict(reference_doctype='User',reference_docname=OWNER,email=OWNER)]))
                    event.insert()
                    case.demo_event = event.name; case.save()
                    stats['demos_created'] += 1
                else:
                    event = frappe.get_doc('Event', case.demo_event)
                    if (str(event.starts_on) != str(case.demo_starts) or str(event.ends_on) != str(case.demo_ends)
                        or (event.description or '') != (case.meeting_url or '')):
                        event.starts_on = case.demo_starts; event.ends_on = case.demo_ends
                        event.description = case.meeting_url or ''; event.save()
                key = case.name + ':demo:' + str(case.demo_starts)
                stats['drafts_created'] += int(draft(case, 'demo_confirmation', key))
                starts = frappe.utils.getdate(case.demo_starts)
                if starts == frappe.utils.getdate(frappe.utils.add_days(today, 1)):
                    stats['drafts_created'] += int(draft(case, 'demo_reminder', key + ':reminder'))
            if case.stage == 'Demo completed':
                stats['drafts_created'] += int(draft(case, 'after_demo', case.name + ':after-demo:' + str(case.demo_starts)))
            if case.stage == 'Offer preparation' and case.quotation and case.commercial_review and case.terms_reference:
                q = frappe.get_doc('Quotation', case.quotation)
                if q.docstatus == 1:
                    stats['drafts_created'] += int(draft(case, 'offer', case.name + ':offer:' + q.name + ':' + str(q.modified)))
            inbound = frappe.get_all('Communication', filters={'sent_or_received': 'Received',
                'reference_doctype': ['in', [CASE, 'Lead']], 'reference_name': ['in', [case.name, case.lead]]},
                fields=['communication_date'], order_by='communication_date desc', limit=1)
            latest = inbound[0].communication_date if inbound else None
            if latest and (not case.last_response_at or frappe.utils.get_datetime(latest) > frappe.utils.get_datetime(case.last_response_at)):
                case.last_response_at = latest; case.next_follow_up = None; case.save()
            replied = case.last_response_at and (not case.last_outbound_at or
                frappe.utils.get_datetime(case.last_response_at) >= frappe.utils.get_datetime(case.last_outbound_at))
            if (case.stage in ['Contact planned', 'Offer sent', 'Follow-up'] and case.last_outbound_at and
                case.next_follow_up and str(case.next_follow_up) <= str(today) and not replied and case.followup_count < 2):
                kind = 'followup_' + str(case.followup_count + 1)
                stats['drafts_created'] += int(draft(case, kind, case.name + ':' + kind + ':' + str(case.last_outbound_at)))
        if case.stage == 'Won':
            stats['drafts_created'] += int(draft(case, 'order_confirmation', case.name + ':order:' + case.sales_order))
    frappe.db.commit()
    return stats


def deliver_one(name, smtp_factory=None):
    """At-most-once attempt. An ambiguous result requires human review, never retry."""
    import frappe
    frappe.set_user(WORKER)
    mail = frappe.get_doc(MAIL, name)
    if mail.status != 'Approved':
        return 'ignored'
    settings = frappe.get_doc(SETTINGS)
    if settings.company != COMPANY or not settings.delivery_enabled:
        return 'disabled'
    case = frappe.get_doc(CASE, mail.sales_case)
    lead = frappe.get_doc('Lead', case.lead)
    allowed = (mail.company == case.company == lead.company == COMPANY and
        mail.approved_by == OWNER and mail.approved_at and not lead.disabled and
        lead.status != 'Do Not Contact' and case.stage not in ['On hold', 'Do Not Contact'] and
        (case.stage != 'Lost' or mail.kind == 'closure') and
        mail.recipient.strip().lower() == (lead.email_id or '').strip().lower())
    quote_modified = frappe.db.get_value('Quotation', case.quotation, 'modified') if case.quotation else None
    order_modified = frappe.db.get_value('Sales Order', case.sales_order, 'modified') if case.sales_order else None
    if not allowed or json.loads(mail.approval_snapshot or '{}') != json.loads(snapshot(case, mail, quote_modified, order_modified)):
        mail.status = 'Review'; mail.delivery_message = frappe._('Approval is stale or contact is blocked. Review a new draft if appropriate.',lang=mail.language); mail.save()
        frappe.db.commit(); return 'review'
    # Persist before touching SMTP. A crash after this point must never resend.
    mail.status = 'Sending'
    mail.message_id = '<cu-sales-' + hashlib.sha256(mail.name.encode()).hexdigest() + '@clubunio.com>'
    mail.save(); frappe.db.commit()
    try:
        account = frappe.get_doc('Email Account', 'ClubUnio Versand')
        if account.company != COMPANY or not account.enable_outgoing or account.email_id != 'noreply@clubunio.com':
            raise RuntimeError('mail_account_scope_changed')
        message = EmailMessage()
        message['From'] = 'ClubUnio | Davide <' + account.email_id + '>'
        message['Reply-To'] = OWNER
        message['To'] = mail.recipient
        message['Subject'] = mail.subject
        message['Message-ID'] = mail.message_id
        message['Date'] = formatdate(localtime=False)
        message.set_content(frappe.utils.strip_html(mail.body))
        message.add_alternative(mail.body, subtype='html')
        if mail.kind == 'offer':
            quote = frappe.get_doc('Quotation', case.quotation)
            if quote.company != COMPANY or quote.docstatus != 1 or quote.grand_total <= 0:
                raise RuntimeError('quotation_not_released')
            pdf = frappe.get_print('Quotation', quote.name, print_format='ClubUnio Sales Offer', as_pdf=True)
            message.add_attachment(pdf, maintype='application', subtype='pdf', filename=quote.name + '.pdf')
        if smtp_factory is None and frappe.local.site != 'erp.clubunio.com':
            raise RuntimeError('real_delivery_forbidden_on_test_site')
        smtp = smtp_factory(account) if smtp_factory else account.get_smtp_server()
        smtp.timeout = 20
        current = frappe.db.get_value('Lead', case.lead, ['company','status','disabled','email_id'], as_dict=True)
        current_case_modified = frappe.db.get_value(CASE, case.name, 'modified')
        approved_case_modified = json.loads(mail.approval_snapshot)['case_modified']
        if (current.company != COMPANY or current.disabled or current.status == 'Do Not Contact' or
            current.email_id.strip().lower() != mail.recipient.strip().lower() or str(current_case_modified) != approved_case_modified):
            raise RuntimeError('approval_changed_before_smtp')
        refused = smtp.session.sendmail(account.email_id, [mail.recipient], message.as_bytes())
        if refused:
            raise RuntimeError('recipient_refused')
        communication = frappe.get_doc(dict(doctype='Communication', company=COMPANY,
            communication_type='Communication', communication_medium='Email', subject=mail.subject,
            content=mail.body, sender=account.email_id, recipients=mail.recipient,
            sent_or_received='Sent', status='Open', delivery_status='Sent',
            reference_doctype=CASE, reference_name=case.name, message_id=mail.message_id,
            email_account=account.name, communication_date=frappe.utils.now_datetime()))
        communication.insert()
        mail.communication = communication.name; mail.status = 'Sent'
        mail.sent_at = frappe.utils.now_datetime(); mail.delivery_message = frappe._('Accepted by the mail server; inbox delivery is not yet confirmed.',lang=mail.language); mail.save()
        case.last_outbound_at = mail.sent_at
        if mail.kind == 'invitation' and case.stage == 'New enquiry':
            case.stage = 'Contact planned'
        if mail.kind == 'offer':
            case.offer_sent_at = mail.sent_at; case.stage = 'Offer sent'; case.followup_count = 0
        if mail.kind in ['followup_1', 'followup_2']:
            case.followup_count = int(mail.kind[-1])
            if case.stage == 'Offer sent':
                case.stage = 'Follow-up'
        if mail.kind in ['invitation', 'offer', 'followup_1']:
            case.next_follow_up = business_date(mail.sent_at, 4 if mail.kind == 'followup_1' else 3)
        elif mail.kind == 'followup_2':
            case.next_follow_up = None
        case.save(); frappe.db.commit()
        return 'sent'
    except Exception:
        frappe.db.rollback()
        # Sending is already durable; preserve the message ID for manual reconciliation.
        mail.reload(); mail.status = 'Review'; mail.delivery_message = frappe._('Delivery is uncertain. Check the message ID before creating another email.',lang=mail.language)
        mail.save(); frappe.db.commit()
        return 'review'


def run():
    import frappe
    stats = sync()
    stats.update(sent=0, review=0)
    # A prior interrupted Sending attempt is never retried automatically.
    for name in frappe.get_all(MAIL, filters={'company': COMPANY, 'status': 'Sending'}, pluck='name'):
        language=frappe.db.get_value(MAIL,name,'language')
        frappe.db.set_value(MAIL, name, {'status': 'Review', 'delivery_message': frappe._('Delivery is uncertain. Check the message ID before creating another email.',lang=language)})
        stats['review'] += 1
    frappe.db.commit()
    # The host must durably claim each attempt before dispatching it. This
    # separate journal also prevents duplicates after restoring an older ERP DB.
    enabled=frappe.get_doc(SETTINGS).delivery_enabled
    stats['delivery_paused']=not bool(enabled)
    stats['approved'] = frappe.get_all(MAIL, filters={'company': COMPANY, 'status': 'Approved'}, pluck='name', limit=3) if enabled else []
    stats['review'] = frappe.db.count(MAIL, {'company': COMPANY, 'status': 'Review'})
    return stats
