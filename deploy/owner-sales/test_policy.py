import json
from pathlib import Path
import re
import os
import tempfile
import unittest

from policy import business_date, allowed_booking, PRICES, KINDS


class Tests(unittest.TestCase):
    def test_business_days_and_prices(self):
        self.assertEqual(business_date('2027-01-01', 3), '2027-01-06')
        self.assertEqual(business_date('2027-01-08', 4), '2027-01-14')
        self.assertEqual([m * 12 for _, m in PRICES], [348, 588, 1188, 1788])

    def test_booking_urls_reject_lookalikes(self):
        self.assertTrue(allowed_booking(''))
        self.assertTrue(allowed_booking('https://outlook.office.com/book/example'))
        for url in ['http://outlook.office.com/book/a', 'https://outlook.office.com.evil.invalid/',
                    'https://outlook.office.com@evil.invalid/', 'javascript:alert(1)']:
            self.assertFalse(allowed_booking(url))

    @unittest.skipUnless(os.name == 'posix', 'Native journal uses POSIX durability')
    def test_delivery_intent_survives_process_restart_and_blocks_replay(self):
        from worker import claim
        with tempfile.TemporaryDirectory() as directory:
            name = 'CU-MAIL-2027-00001'
            self.assertTrue(claim(directory, name))
            self.assertFalse(claim(directory, name))
            self.assertEqual(json.loads((Path(directory)/(name+'.intent')).read_text())['mail'], name)
            with self.assertRaises(RuntimeError):claim(directory, '../another-file')

    def test_all_templates_and_user_visible_messages_have_both_languages(self):
        root = Path(__file__).parent
        copy = json.loads((root / 'copy.json').read_text())
        self.assertEqual(set(copy['emails']), set(KINDS))
        for kind, variants in copy['emails'].items():
            self.assertEqual(set(variants), {'de', 'en'})
            self.assertTrue(all(v.get('body') and v.get('subject') for v in variants.values()))
        for name in ['guards.py', 'api.py']:
            for message in re.findall(r"(?:frappe\.)?_\('([^']+)'", (root / name).read_text()):
                self.assertIn(message, copy['translations'], (name, message))
        for name in ['case.js', 'mail.js', 'lead.js', 'list.js']:
            for message in re.findall(r"__\('([^']+)'", (root / name).read_text()):
                self.assertIn(message, copy['translations'], (name, message))
        for key, value in copy['translations'].items():
            self.assertEqual(set(re.findall(r'\{[0-9]+\}', key)), set(re.findall(r'\{[0-9]+\}', value)))


if __name__ == '__main__':
    unittest.main()
