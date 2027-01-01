"""Owner-sales rules; no network, secrets or database imports."""
import datetime as dt
import hashlib
import json
from urllib.parse import urlsplit

COMPANY = 'Clubunio'
OWNER = 'info@clubunio.com'
WORKER = 'sales-crm@clubunio.com'
CASE = 'ClubUnio Sales Case'
MAIL = 'ClubUnio Sales Mail'
SETTINGS = 'ClubUnio Sales Settings'
ROLE = 'ClubUnio Sales'
WORKER_ROLE = 'ClubUnio Sales Worker'
STAGES = ['New enquiry', 'Contact planned', 'Demo scheduled', 'Demo completed',
          'Offer preparation', 'Offer sent', 'Follow-up', 'Accepted', 'Won',
          'On hold', 'Lost', 'Do Not Contact']
KINDS = ['invitation', 'demo_confirmation', 'demo_reminder', 'after_demo',
         'offer', 'followup_1', 'followup_2', 'order_confirmation', 'closure']
PRICES = [(50, 29), (150, 49), (500, 99), (1000, 149)]
TERMINAL = {'Won', 'Lost', 'Do Not Contact', 'On hold'}


def business_date(start, days):
    day = dt.date.fromisoformat(str(start)[:10])
    for _ in range(days):
        day += dt.timedelta(days=1)
        while day.weekday() >= 5:
            day += dt.timedelta(days=1)
    return day.isoformat()


def allowed_booking(url):
    if not url:
        return True
    parsed = urlsplit(url)
    return parsed.scheme == 'https' and parsed.hostname in {
        'bookings.cloud.microsoft', 'outlook.office.com', 'outlook.office365.com', 'book.ms', 'www.microsoft.com'
    } and not parsed.username and not parsed.password and not parsed.fragment


def snapshot(case, mail, quotation_modified=None, order_modified=None):
    values = dict(case=case.name, case_modified=str(case.modified), company=case.company, lead=case.lead, stage=case.stage,
                  recipient=mail.recipient, subject=mail.subject, body=mail.body,
                  kind=mail.kind, quotation=case.quotation, order=case.sales_order,
                  quotation_modified=str(quotation_modified or ''), order_modified=str(order_modified or ''),
                  last_response_at=str(case.last_response_at or ''))
    return json.dumps(values, ensure_ascii=False, sort_keys=True, separators=(',', ':'))


def fingerprint(value):
    return hashlib.sha256(value.encode()).hexdigest()
