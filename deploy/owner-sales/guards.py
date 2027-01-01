# One restricted-execution entry point. Nested helpers share a closure because
# Frappe intentionally separates Server Script globals and locals.
def guard(doc, mode):
    # Executed by native Frappe Server Scripts and by the private owner worker.
    # No imports; compatible with Frappe's restricted execution environment.

    def owner_case(case):
        if case.company != 'Clubunio':
            frappe.throw(_('ClubUnio sales is restricted to the operator company.'))
        lead = frappe.get_doc('Lead', case.lead)
        if lead.company != 'Clubunio':
            frappe.throw(_('The lead belongs to another company.'))
        return lead

    def quotation_matches(quote, case):
        if quote.quotation_to == 'Lead':
            return quote.party_name == case.lead
        if quote.quotation_to == 'Customer' and quote.party_name:
            customer = frappe.get_doc('Customer', quote.party_name)
            lead = owner_case(case)
            return customer.get('lead_name') == case.lead or lead.customer == customer.name
        return False


    def case_guard(doc):
        lead = owner_case(doc)
        old = doc.get_doc_before_save()
        if not old:
            if not doc.booking_url:
                doc.booking_url = frappe.db.get_single_value('ClubUnio Sales Settings', 'booking_url')
            doc.demo_duration = frappe.db.get_single_value('ClubUnio Sales Settings', 'demo_duration') or 30
        if old and (old.company != doc.company or old.lead != doc.lead):
            frappe.throw(_('Company and lead cannot be changed.'))
        if lead.disabled or lead.status == 'Do Not Contact':
            if doc.stage != 'Do Not Contact':
                frappe.throw(_('This lead must not be contacted.'))
        doc.contact_name = lead.lead_name or lead.first_name
        doc.club_name = lead.company_name or lead.lead_name
        doc.recipient = lead.email_id
        doc.title = doc.club_name
        if doc.language not in ['de', 'en']:
            frappe.throw(_('Choose German or English.'))
        if doc.demo_starts and doc.demo_ends:
            if frappe.utils.get_datetime(doc.demo_ends) <= frappe.utils.get_datetime(doc.demo_starts):
                frappe.throw(_('The demo must end after it starts.'))
        if doc.demo_starts and frappe.utils.getdate(doc.demo_starts) < frappe.utils.getdate('2027-01-04'):
            frappe.throw(_('Demo bookings start on 4 January 2027.'))
        if doc.stage == 'Demo scheduled' and (not doc.demo_starts or not doc.demo_ends):
            frappe.throw(_('Enter the confirmed demo start and end.'))
        if doc.stage == 'Demo completed' and not doc.demo_notes:
            frappe.throw(_('Record the demo outcome first.'))
        for field, doctype in [('opportunity', 'Opportunity'), ('quotation', 'Quotation'), ('sales_order', 'Sales Order')]:
            target = doc.get(field)
            if target:
                linked = frappe.get_doc(doctype, target)
                if linked.company != 'Clubunio' or linked.get('custom_clubunio_sales_case') != doc.name:
                    frappe.throw(_('The linked document does not belong to this sales case.'))
        if doc.quotation:
            quote = frappe.get_doc('Quotation', doc.quotation)
            if not quotation_matches(quote, doc):
                frappe.throw(_('The quotation must refer to this lead.'))
        if doc.customer:
            customer = frappe.get_doc('Customer', doc.customer)
            if customer.get('lead_name') != doc.lead and lead.customer != doc.customer:
                frappe.throw(_('The customer must be linked to this lead.'))
        if doc.stage in ['Offer sent', 'Follow-up', 'Accepted', 'Won']:
            if not doc.quotation or quote.docstatus != 1 or not doc.commercial_review or not doc.terms_reference:
                frappe.throw(_('Review the submitted quotation, prices, tax treatment and contract terms first.'))
            if not doc.offer_sent_at:
                frappe.throw(_('The offer has not been sent or recorded as sent.'))
        if doc.stage in ['Accepted', 'Won'] and (not doc.acceptance_evidence or not doc.accepted_on):
            frappe.throw(_('Record the acceptance date and evidence first.'))
        if doc.pilot_approved and doc.stage in ['Accepted', 'Won'] and frappe.utils.getdate(doc.accepted_on) > frappe.utils.getdate('2027-01-31'):
            frappe.throw(_('The pilot offer requires acceptance by 31 January 2027.'))
        if doc.stage == 'Won':
            if not doc.sales_order or linked.docstatus != 1 or not doc.customer or linked.customer != doc.customer:
                frappe.throw(_('A submitted matching sales order is required to confirm the booking.'))
        if doc.pilot_approved and (not old or not old.pilot_approved):
            if frappe.utils.getdate() > frappe.utils.getdate('2027-01-31'):
                frappe.throw(_('The New Year pilot offer has expired.'))
            reserved = frappe.get_all('ClubUnio Sales Case', filters={'company': 'Clubunio',
                'pilot_approved': 1, 'name': ['!=', doc.name], 'stage': ['not in', ['Lost', 'Do Not Contact']]}, limit=10)
            if len(reserved) >= 10:
                frappe.throw(_('All ten pilot places are already reserved.'))
        if doc.booking_url and not (doc.booking_url.startswith('https://bookings.cloud.microsoft/') or doc.booking_url.startswith('https://outlook.office.com/') or
            doc.booking_url.startswith('https://outlook.office365.com/') or doc.booking_url.startswith('https://book.ms/')):
            frappe.throw(_('Enter a verified Microsoft Bookings HTTPS link.'))
        if doc.meeting_url and not (doc.meeting_url.startswith('https://teams.microsoft.com/') or
            doc.meeting_url.startswith('https://teams.live.com/') or doc.meeting_url.startswith('https://teams.cloud.microsoft/')):
            frappe.throw(_('Enter the actual Microsoft Teams meeting link.'))
        if old and old.stage != doc.stage and frappe.session.user != 'sales-crm@clubunio.com':
            transitions = {
                'New enquiry': ['Contact planned', 'Offer preparation', 'On hold', 'Lost', 'Do Not Contact'],
                'Contact planned': ['Demo scheduled', 'Offer preparation', 'On hold', 'Lost', 'Do Not Contact'],
                'Demo scheduled': ['Contact planned', 'Demo completed', 'On hold', 'Lost', 'Do Not Contact'],
                'Demo completed': ['Offer preparation', 'On hold', 'Lost', 'Do Not Contact'],
                'Offer preparation': ['Offer sent', 'On hold', 'Lost', 'Do Not Contact'],
                'Offer sent': ['Follow-up', 'Accepted', 'Offer preparation', 'On hold', 'Lost', 'Do Not Contact'],
                'Follow-up': ['Accepted', 'Offer preparation', 'On hold', 'Lost', 'Do Not Contact'],
                'Accepted': ['Won', 'Offer preparation', 'On hold', 'Lost', 'Do Not Contact'],
                'On hold': ['Contact planned', 'Offer preparation', 'Lost', 'Do Not Contact'],
                'Lost': ['Contact planned', 'Do Not Contact'], 'Do Not Contact': ['Contact planned'],
                'Won': ['On hold']}
            if doc.stage not in transitions.get(old.stage, []):
                frappe.throw(_('Use the next valid step in the sales process.'))
        if doc.stage in ['Lost', 'On hold'] and not doc.close_reason:
            frappe.throw(_('Record the reason for closing or pausing the case.'))


    def mail_guard(doc):
        case = frappe.get_doc('ClubUnio Sales Case', doc.sales_case)
        lead = owner_case(case)
        if doc.company != 'Clubunio':
            frappe.throw(_('ClubUnio sales is restricted to the operator company.'))
        old = doc.get_doc_before_save()
        worker = frappe.session.user == 'sales-crm@clubunio.com'
        if not old:
            doc.case_revision = case.modified
        if old and (old.sales_case != doc.sales_case or old.company != doc.company or old.draft_key != doc.draft_key):
            frappe.throw(_('The mail reference cannot be changed.'))
        if old and old.status != 'Draft':
            for key in ['recipient', 'subject', 'body', 'kind', 'approval_snapshot', 'approved_by', 'approved_at']:
                if str(doc.get(key) or '') != str(old.get(key) or ''):
                    frappe.throw(_('An approved email is immutable. Cancel it and create a new draft.'))
            if not worker and doc.status != old.status and not (old.status == 'Approved' and doc.status == 'Cancelled'):
                frappe.throw(_('Only the private delivery worker may update delivery status.'))
        if doc.status == 'Approved' and (not old or old.status != 'Approved'):
            if frappe.session.user != 'info@clubunio.com':
                frappe.throw(_('Only the ClubUnio sales owner may approve an email.'))
            if not old or old.status != 'Draft':
                frappe.throw(_('Only a saved draft may be approved.'))
            if not doc.case_revision or frappe.utils.get_datetime(doc.case_revision) != frappe.utils.get_datetime(case.modified):
                frappe.throw(_('The case has changed since this draft. Prepare a new draft first.'))
            if lead.disabled or lead.status == 'Do Not Contact' or case.stage in ['On hold', 'Do Not Contact'] or (case.stage == 'Lost' and doc.kind != 'closure'):
                frappe.throw(_('This lead must not be contacted.'))
            stages = {'invitation': ['New enquiry', 'Contact planned'],
                'demo_confirmation': ['Demo scheduled'], 'demo_reminder': ['Demo scheduled'],
                'after_demo': ['Demo completed', 'Offer preparation'], 'offer': ['Offer preparation'],
                'followup_1': ['Contact planned', 'Offer sent', 'Follow-up'],
                'followup_2': ['Contact planned', 'Offer sent', 'Follow-up'],
                'order_confirmation': ['Won'], 'closure': ['Lost']}
            if case.stage not in stages.get(doc.kind, []):
                frappe.throw(_('This email does not match the current sales stage.'))
            if doc.kind in ['followup_1', 'followup_2']:
                if not case.last_outbound_at or (case.last_response_at and frappe.utils.get_datetime(case.last_response_at) >= frappe.utils.get_datetime(case.last_outbound_at)):
                    frappe.throw(_('A reply has been received; review the next step personally.'))
                if case.followup_count >= int(doc.kind[-1]):
                    frappe.throw(_('This follow-up has already been sent.'))
            if not lead.email_id or doc.recipient.strip().lower() != lead.email_id.strip().lower():
                frappe.throw(_('The recipient must match the linked lead.'))
            if '\n' in doc.subject or '\r' in doc.subject or '\n' in doc.recipient or '\r' in doc.recipient:
                frappe.throw(_('Invalid email headers.'))
            if not doc.subject or not doc.body or '{{' in doc.body or '{{' in doc.subject:
                frappe.throw(_('Complete the email before approval.'))
            if len(doc.subject) > 250 or len(doc.body) > 200000:
                frappe.throw(_('Email subject or body is too long.'))
            if doc.kind == 'offer':
                if not case.quotation or not case.commercial_review or not case.terms_reference:
                    frappe.throw(_('Review the submitted quotation, prices, tax treatment and contract terms first.'))
                q = frappe.get_doc('Quotation', case.quotation)
                if q.docstatus != 1 or q.company != 'Clubunio' or q.grand_total <= 0:
                    frappe.throw(_('A submitted paid annual subscription quotation is required.'))
                if not any((row.item_code or '').startswith('CU-SUB-') and row.rate > 0 for row in q.items):
                    frappe.throw(_('A submitted paid annual subscription quotation is required.'))
            if doc.kind == 'order_confirmation':
                if case.stage != 'Won':
                    frappe.throw(_('Confirm the booking before preparing its confirmation.'))
                case_guard(case)
            if doc.kind in ['demo_confirmation', 'demo_reminder'] and (not case.demo_starts or not case.demo_ends):
                frappe.throw(_('Enter the confirmed demo start and end.'))
            doc.approved_by = frappe.session.user
            doc.approved_at = frappe.utils.now_datetime()
            doc.approval_snapshot = json.dumps({'case': case.name, 'case_modified': str(case.modified), 'company': case.company, 'lead': case.lead,
                'stage': case.stage, 'recipient': doc.recipient, 'subject': doc.subject, 'body': doc.body, 'kind': doc.kind,
                'quotation': case.quotation, 'order': case.sales_order,
                'quotation_modified': str(frappe.db.get_value('Quotation', case.quotation, 'modified') or '') if case.quotation else '',
                'order_modified': str(frappe.db.get_value('Sales Order', case.sales_order, 'modified') or '') if case.sales_order else '',
                'last_response_at': str(case.last_response_at or '')})
        if not old and doc.status != 'Draft':
            frappe.throw(_('New emails must start as drafts.'))
        if doc.status in ['Sending', 'Sent', 'Review'] and not worker:
            frappe.throw(_('Only the private delivery worker may update delivery status.'))


    def linked_guard(doc):
        if doc.get('custom_clubunio_sales_case'):
            case = frappe.get_doc('ClubUnio Sales Case', doc.custom_clubunio_sales_case)
            owner_case(case)
            case.check_permission('write')
            if doc.company != 'Clubunio':
                frappe.throw(_('The linked document does not belong to this sales case.'))
            if doc.doctype == 'Opportunity' and (doc.opportunity_from != 'Lead' or doc.party_name != case.lead):
                frappe.throw(_('The opportunity must refer to this lead.'))
            if doc.doctype == 'Quotation' and not quotation_matches(doc, case):
                frappe.throw(_('The quotation must refer to this lead.'))
            if doc.doctype == 'Quotation' and doc.docstatus == 1:
                if any(row.item_code == 'CU-PILOT-APP' for row in doc.items) and not case.pilot_approved:
                    frappe.throw(_('Reserve a valid pilot place before offering the club app setup gift.'))
            if doc.doctype == 'Sales Order':
                if case.stage not in ['Accepted', 'Won'] or not case.customer or doc.customer != case.customer:
                    frappe.throw(_('The sales order must refer to the accepted customer.'))
                if not any(row.prevdoc_docname == case.quotation for row in doc.items):
                    frappe.throw(_('The sales order must derive from the accepted quotation.'))


    def linked_saved(doc):
        if doc.get('custom_clubunio_sales_case'):
            linked_guard(doc)
            fields = {'Opportunity': 'opportunity', 'Quotation': 'quotation', 'Sales Order': 'sales_order'}
            values = {fields[doc.doctype]: doc.name}
            if doc.doctype == 'Quotation' and doc.docstatus == 0:
                values.update({'commercial_review': 0, 'offer_sent_at': None, 'stage': 'Offer preparation'})
            frappe.db.set_value('ClubUnio Sales Case', doc.custom_clubunio_sales_case, values)

    if mode == 'scope':
        return owner_case(doc)
    if mode == 'case':
        return case_guard(doc)
    if mode == 'mail':
        return mail_guard(doc)
    if mode == 'linked':
        return linked_guard(doc)
    if mode == 'saved':
        return linked_saved(doc)
    frappe.throw('invalid_guard_mode')
