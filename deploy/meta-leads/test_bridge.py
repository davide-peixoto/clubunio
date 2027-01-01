"""Offline synthetic tests: no Meta/ERP calls, no mail and no real contacts."""
import copy
import io
import json
import os
from pathlib import Path
import sys
import tempfile
import types
import unittest
from unittest.mock import patch
import urllib.error

import bridge as b
import intake
import meta_model as m

COPY = json.loads(Path(__file__).with_name('copy.json').read_text())
CONFIG = dict(enabled=True, page_id=m.PAGE, form_id=m.FORM, locale='de',
              fields=dict(name='full_name', email='email', club='club', role='role', phone='phone_number'))


def record(identity='90001'):
    return dict(id=identity, form_id=m.FORM, created_time='2026-12-30T16:40:00+0000', field_data=[
        dict(name='full_name', values=['Synthetic QA Contact']),
        dict(name='email', values=['qa@example.invalid']),
        dict(name='club', values=['QA Club <script>untrusted()</script>']),
        dict(name='role', values=['Volunteer <admin>']),
        dict(name='phone_number', values=['+410123456789']),
    ])


class Response(io.BytesIO):
    def __enter__(self):
        return self
    def __exit__(self, *args):
        self.close()


class FakeGraph:
    def __init__(self, rows):
        self.rows = rows
    def page(self, after, form_id=m.FORM):
        return self.rows, None


class Tests(unittest.TestCase):
    def test_two_forms_preserve_legacy_receipts_and_optional_fields(self):
        pilot = dict(CONFIG, form_id=m.PILOT_FORM,
                     fields={k:v for k,v in CONFIG['fields'].items() if k in ('name','email','club')})
        config = dict(page_id=m.PAGE, forms=[CONFIG, pilot])
        old = record()
        new = record()  # Same numeric ID across forms still has separate identity.
        new['form_id'] = m.PILOT_FORM
        new['field_data'] = new['field_data'][:3]
        legacy = m.request_id(old['id'])
        self.assertEqual(m.normalise(old, config)['request_id'], legacy)
        payload = m.normalise(new, config)
        self.assertNotEqual(payload['request_id'], legacy)
        self.assertEqual((payload['phone'], payload['role']), ('', ''))
        for locale in ('de', 'en'):
            self.assertIn(COPY[locale]['pilot_intro'], m.note(dict(payload, locale=locale), COPY))
        with tempfile.TemporaryDirectory() as temp:
            queue = b.Queue(temp, os.urandom(32))
            queue.store(old)  # Encrypted pre-upgrade pending entry.
            class Both:
                def page(self, after, form_id=m.FORM):
                    return [old if form_id == m.FORM else new], None
            deliveries = []
            def deliver(p):
                deliveries.append(p)
                return dict(lead='CRM-LEAD-2026-90001')
            first = b.cycle(config, Both(), queue, deliver)
            second = b.cycle(config, Both(), queue, deliver)
            self.assertEqual(len(deliveries), 2)
            self.assertEqual(first['pending'], 0)
            self.assertEqual(second['queued'], 0)
            self.assertTrue(all(f['complete'] for f in first['forms'].values()))
            self.assertTrue((Path(temp) / (legacy + '.sent')).exists())

    def test_form_failure_isolated_and_cross_form_response_rejected(self):
        pilot = dict(CONFIG, form_id=m.PILOT_FORM,
                     fields={k:v for k,v in CONFIG['fields'].items() if k in ('name','email','club')})
        config = dict(page_id=m.PAGE, forms=[CONFIG, pilot])
        class FailedDemo:
            def page(self, after, form_id=m.FORM):
                if form_id == m.FORM:
                    raise m.BridgeError('access_denied')
                return [dict(record(), form_id=m.PILOT_FORM)], None
        with tempfile.TemporaryDirectory() as temp:
            result = b.cycle(config, FailedDemo(), b.Queue(temp, os.urandom(32)),
                             lambda p: dict(lead='CRM-LEAD-2026-90001'))
            self.assertEqual(result['delivered'], 1)
            self.assertIn('access_denied', result['errors'])
            self.assertTrue(result['forms'][m.PILOT_FORM]['complete'])
        with tempfile.TemporaryDirectory() as temp:
            result = b.cycle(config, FakeGraph([record()]), b.Queue(temp, os.urandom(32)),
                             lambda p: dict(lead='CRM-LEAD-2026-90001'))
            self.assertIn('unapproved_scope', result['forms'][m.PILOT_FORM]['errors'])
        with self.assertRaisesRegex(m.BridgeError, 'unapproved_scope'):
            b.Graph('synthetic-secret-token-for-offline-test').page(form_id='999')
        with self.assertRaisesRegex(m.BridgeError, 'unapproved_scope'):
            m.validate_config(dict(page_id=m.PAGE, forms=[CONFIG, CONFIG]))

    def test_original_answers_and_both_languages(self):
        for lang in ['de', 'en']:
            config = dict(CONFIG, locale=lang)
            payload = m.normalise(record(), config)
            rendered = m.note(payload, COPY)
            self.assertIn(COPY[lang]['intro'], rendered)
            self.assertIn('&lt;script&gt;', rendered)
            self.assertNotIn('<script>', rendered)
            self.assertEqual(payload['club'], record()['field_data'][2]['values'][0])
            self.assertEqual(payload['phone'], '+410123456789')

    def test_scope_mapping_and_required_validation(self):
        bad = dict(CONFIG, page_id='99')
        with self.assertRaisesRegex(m.BridgeError, 'unapproved_scope'):
            m.normalise(record(), bad)
        bad = copy.deepcopy(CONFIG)
        bad['fields']['club'] = 'REPLACE_WITH_KEY'
        with self.assertRaisesRegex(m.BridgeError, 'mapping_not_verified'):
            m.normalise(record(), bad)
        for edit in ['email', 'full_name', 'club']:
            bad_record = record()
            next(x for x in bad_record['field_data'] if x['name'] == edit)['values'] = []
            with self.assertRaises(m.BridgeError):
                m.normalise(bad_record, CONFIG)
        bad_record = record()
        bad_record['field_data'].append(dict(name='email', values=['another@example.invalid']))
        with self.assertRaisesRegex(m.BridgeError, 'ambiguous_field'):
            m.normalise(bad_record, CONFIG)

    def test_get_only_fixed_origin_and_no_token_in_url(self):
        seen = []
        def open_url(request, timeout):
            seen.append(request)
            return Response(json.dumps({'data': [record()], 'paging': {'next': 'https://evil.invalid/?access_token=hidden',
                                    'cursors': {'after': 'abc+/='}}}).encode())
        graph = b.Graph('synthetic-secret-token-for-offline-test', open_url)
        rows, after = graph.page()
        graph.page(after)
        self.assertEqual(len(rows), 1)
        self.assertEqual(after, 'abc+/=')
        self.assertTrue(all(x.get_method() == 'GET' and x.full_url.startswith(b.ORIGIN + m.FORM + '/leads?') for x in seen))
        self.assertTrue(all('access_token' not in x.full_url and 'evil.invalid' not in x.full_url for x in seen))
        self.assertTrue(all(x.get_header('Authorization').startswith('Bearer ') for x in seen))

    def test_provider_errors_are_sanitized(self):
        for status, expected in [(401, 'access_denied'), (429, 'rate_limit'), (503, 'provider_unavailable')]:
            def fail(request, timeout):
                raise urllib.error.HTTPError(request.full_url, status, 'secret qa@example.invalid', {}, None)
            with self.assertRaisesRegex(m.BridgeError, '^' + expected + '$'):
                b.Graph('synthetic-secret-token-for-offline-test', fail).page()
        with self.assertRaisesRegex(m.BridgeError, 'invalid_response'):
            b.Graph('synthetic-secret-token-for-offline-test', lambda *a, **k: Response(b'{"data": [], "paging": {"cursors": 1}}')).page()

    def test_encryption_retry_recovery_and_no_duplicate_contact(self):
        with tempfile.TemporaryDirectory() as temp:
            queue = b.Queue(temp, os.urandom(32))
            rows = [record()]
            def fail(payload):
                raise m.BridgeError('crm_unavailable')
            first = b.cycle(CONFIG, FakeGraph(rows), queue, fail)
            self.assertEqual(first['pending'], 1)
            self.assertNotIn(b'qa@example.invalid', next(Path(temp).glob('*.pending')).read_bytes())
            sent = []
            def deliver(payload):
                sent.append(payload)
                return dict(lead='CRM-LEAD-2026-90001', duplicate=False)
            second = b.cycle(CONFIG, FakeGraph(rows), queue, deliver)
            third = b.cycle(CONFIG, FakeGraph(rows), queue, deliver)
            self.assertEqual(second['pending'], 0)
            self.assertEqual(len(sent), 1)
            self.assertEqual(third['queued'], 0)
            self.assertNotIn('qa@example.invalid', json.dumps(second))

    def test_invalid_lead_retained_while_other_lead_is_delivered(self):
        with tempfile.TemporaryDirectory() as temp:
            queue = b.Queue(temp, os.urandom(32))
            bad = record()
            bad['field_data'][1]['values'] = ['broken-email']
            result = b.cycle(CONFIG, FakeGraph([bad, record('90002')]), queue,
                             lambda payload: dict(lead='CRM-LEAD-2026-90002'))
            self.assertEqual(result['pending'], 1)
            self.assertEqual(result['delivered'], 1)
            self.assertIn('invalid_email', result['errors'])

    def test_crash_after_crm_commit_does_not_create_second_note(self):
        with tempfile.TemporaryDirectory() as temp:
            queue = b.Queue(temp, os.urandom(32))
            queue.store(record())
            pending = next(Path(temp).glob('*.pending'))
            # The first CRM transaction committed; local acknowledgement was lost.
            unique_notes = {m.request_id('90001')}
            def deliver(payload):
                duplicate = payload['request_id'] in unique_notes
                unique_notes.add(payload['request_id'])
                return dict(lead='CRM-LEAD-2026-90001', duplicate=duplicate)
            result = b.cycle(CONFIG, FakeGraph([record()]), queue, deliver)
            self.assertEqual(result['duplicate'], 1)
            self.assertFalse(pending.exists())
            self.assertEqual(len(unique_notes), 1)

    def test_pagination_is_bounded_and_loop_reported(self):
        with tempfile.TemporaryDirectory() as temp:
            class Loop:
                def page(self, after, form_id=m.FORM):
                    return [], 'same-cursor'
            result = b.cycle(CONFIG, Loop(), b.Queue(temp, os.urandom(32)), lambda p: None)
            self.assertIn('repeated_cursor', result['errors'])

    @unittest.skipUnless(os.name == 'posix', 'POSIX symlink semantics')
    def test_symlink_and_tampered_payload_preserved(self):
        with tempfile.TemporaryDirectory() as temp:
            queue = b.Queue(temp, os.urandom(32))
            queue.store(record())
            pending = next(Path(temp).glob('*.pending'))
            pending.write_bytes(b'corrupt')
            with self.assertRaisesRegex(m.BridgeError, 'unreadable_pending'):
                queue.load(pending)
            self.assertTrue(pending.exists())
            other = Path(temp) / 'protected'
            other.write_text('unchanged')
            target = Path(temp) / (m.request_id('90002') + '.pending')
            target.symlink_to(other)
            with self.assertRaisesRegex(m.BridgeError, 'unsafe_state'):
                queue.store(record('90002'))
            self.assertEqual(other.read_text(), 'unchanged')

    def test_native_existing_contact_and_do_not_contact_preserved(self):
        payload = m.normalise(record(), CONFIG)
        state = dict(notes={}, commits=0, created=0)
        lead = types.SimpleNamespace(name='CRM-LEAD-2026-90001', status='Do Not Contact',
                                     company_name='Keep existing club', notes=[])
        lead.check_permission = lambda action: self.assertIn(action, ['read', 'write'])
        def append(field, values):
            lead.notes.append(values)
            state['notes'][values['custom_clubunio_request_id']] = types.SimpleNamespace(parent=lead.name, parenttype='Lead')
        lead.append, lead.is_new, lead.save = append, lambda: False, lambda: None
        db = types.SimpleNamespace(get_value=lambda *a, **k: state['notes'].get(a[1]['custom_clubunio_request_id']),
                                   commit=lambda: state.update(commits=state['commits'] + 1))
        fake = types.SimpleNamespace(db=db, set_user=lambda value: self.assertEqual(value, 'website-crm@clubunio.com'),
                     get_all=lambda *a, **k: [lead.name], get_doc=lambda *a: lead,
                     utils=types.SimpleNamespace(validate_email_address=lambda *a, **k: None, now_datetime=lambda: '2026-12-31'))
        with patch.dict(sys.modules, {'frappe': fake}):
            first = intake.ingest(payload, COPY)
            second = intake.ingest(payload, COPY)
            self.assertEqual(first['lead'], second['lead'])
            self.assertTrue(second['duplicate'])
            self.assertEqual(len(lead.notes), 1)
            self.assertEqual(lead.status, 'Do Not Contact')
            self.assertEqual(lead.company_name, 'Keep existing club')
            self.assertEqual(state['commits'], 1)
            fake.get_all = lambda *a, **k: ['CRM-LEAD-2026-90001', 'CRM-LEAD-2026-90002']
            payload = m.normalise(record('90003'), CONFIG)
            with self.assertRaisesRegex(m.BridgeError, 'ambiguous_existing_contact'):
                intake.ingest(payload, COPY)

    def test_native_new_lead_uses_crm_role_and_retains_long_role(self):
        original = record()
        original['field_data'][3]['values'] = ['Synthetic volunteer role ' * 20]
        payload = m.normalise(original, CONFIG)
        state = dict(values={}, notes=[], inserted=0, commits=0)
        def insert():
            state['inserted'] += 1
        def commit():
            state['commits'] += 1
        lead = types.SimpleNamespace(name='CRM-LEAD-2026-90001',
            update=lambda values: state['values'].update(values),
            append=lambda field, values: state['notes'].append(values),
            is_new=lambda: True, insert=insert)
        fake = types.SimpleNamespace(
            db=types.SimpleNamespace(get_value=lambda *a, **k: None, commit=commit),
            set_user=lambda user: self.assertEqual(user, 'website-crm@clubunio.com'),
            get_all=lambda *a, **k: [], new_doc=lambda doctype: lead if doctype == 'Lead' else self.fail('Unexpected document'),
            utils=types.SimpleNamespace(validate_email_address=lambda *a, **k: None, now_datetime=lambda: '2026-12-31'))
        with patch.dict(sys.modules, {'frappe': fake}):
            result = intake.ingest(payload, COPY)
        self.assertFalse(result['duplicate'])
        self.assertEqual(state['inserted'], 1)
        self.assertEqual(state['commits'], 1)
        self.assertEqual(state['values']['utm_source'], 'Meta Lead Ads')
        self.assertEqual(state['values']['lead_owner'], 'info@clubunio.com')
        self.assertNotIn('job_title', state['values'])
        self.assertIn(original['field_data'][3]['values'][0], state['notes'][0]['note'])
        self.assertNotIn('newsletter', state['values'])


if __name__ == '__main__':
    unittest.main()
