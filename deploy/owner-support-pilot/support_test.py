"""Offline contract tests. Run with python -B deploy/owner-support-pilot/support_test.py."""
import unittest
from types import SimpleNamespace

import support


class Site:
    def __init__(self):
        self.local = SimpleNamespace(site=support.SITE)
        self.db = SimpleNamespace(get_value=lambda *args: 1)
        self.rows = [{"doctype": "Issue Priority", "name": "High", "description": "Existing"}]
        self.links = {"issue_type": "Issue Type", "priority": "Issue Priority"}

    def get_meta(self, doctype):
        return SimpleNamespace(
            get_field=lambda key: SimpleNamespace(fieldtype="Link", options=self.links[key]),
            autoname="Prompt", has_field=lambda key: key == "description",
        )

    def get_all(self, doctype, filters, fields):
        return [SimpleNamespace(**{key: row.get(key) for key in fields}) for row in self.rows
                if row["doctype"] == doctype and all(row[key] in values for key, (_, values) in filters.items())]

    def get_doc(self, row):
        return SimpleNamespace(insert=lambda: self.rows.append(dict(row)))


class SupportTest(unittest.TestCase):
    def setUp(self):
        self.site = Site()

    def test_preserve_retry_and_translations(self):
        original = self.site.rows[0].copy()
        self.assertEqual(51, support.run(self.site, "check")["missing"])
        with self.assertRaises(RuntimeError):
            support.run(self.site, "verify")
        self.assertEqual([original], self.site.rows)
        self.assertEqual(51, support.run(self.site, "apply")["inserted"])
        self.assertEqual(0, support.run(self.site, "verify")["missing"])
        self.assertEqual(0, support.run(self.site, "apply")["inserted"])
        self.assertEqual(original, self.site.rows[0])
        labels = {(r["source_text"], r["language"]): r["translated_text"]
                  for r in self.site.rows if r["doctype"] == "Translation"}
        self.assertEqual(34, len(labels))
        for key in (*support.TYPES, *support.PRIORITIES):
            for lang in ("de", "en"):
                self.assertTrue(labels[key, lang].startswith(key + " · "))
        self.assertIn("Kritisch", labels["CU-P1", "de"])
        self.assertIn("Critical", labels["CU-P1", "en"])
        self.assertEqual(52, len(self.site.rows))

    def test_reject_foreign_site_and_schema(self):
        self.site.local.site = "erp.clubunio.com"
        with self.assertRaises(RuntimeError):
            support.run(self.site, "apply")
        self.site.local.site = support.SITE
        self.site.links["issue_type"] = "Other"
        with self.assertRaises(RuntimeError):
            support.run(self.site, "apply")
        self.assertEqual(1, len(self.site.rows))

    def test_no_writes_before_full_collision_check(self):
        self.site.rows.append({"doctype": "Translation", "language": "en",
                               "source_text": "CU-P4", "translated_text": "Existing"})
        with self.assertRaises(RuntimeError):
            support.run(self.site, "apply")
        self.assertEqual(2, len(self.site.rows))
        self.site.rows[-1] = {"doctype": "Issue Priority", "name": "CU-P4", "description": "Existing"}
        with self.assertRaises(RuntimeError):
            support.run(self.site, "apply")
        self.assertEqual(2, len(self.site.rows))

    def test_resume_incomplete_set_and_reject_duplicate(self):
        support.run(self.site, "apply")
        self.site.rows.pop()
        self.assertEqual(1, support.run(self.site, "apply")["inserted"])
        self.site.rows.append(self.site.rows[-1].copy())
        with self.assertRaises(RuntimeError):
            support.run(self.site, "verify")


if __name__ == "__main__":
    unittest.main()
