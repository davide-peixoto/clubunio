import unittest
from unittest.mock import patch
import backup_health as h


class Watch(unittest.TestCase):
    def test_freshness(self):
        for hours,ok in [(-1,False),(0,True),(25,True),(27,False)]:
            stamp=(h.NOW-h.dt.timedelta(hours=hours)).strftime(h.erp.STAMP)
            self.assertEqual(h.fresh(stamp,26),ok)

    def test_retention(self):
        items=[(h.NOW-h.dt.timedelta(days=i)).strftime(h.erp.STAMP) for i in range(500)]
        keep=h.retention(items)
        self.assertTrue(set(items[:30])<=keep)
        self.assertGreaterEqual(len({s[:6] for s in keep}),12)
        self.assertLess(len(keep),len(items))
        self.assertEqual(set(items[:7]),h.retention(items[:7]))

    def test_changed_inventory(self):
        with patch.object(h,'read',return_value=dict(verified=True,snapshot=h.NOW.strftime(h.erp.STAMP),sites=['first'],files=[1,2,3])):
            with patch.object(h.erp,'inventory',return_value={'first':'host'}):
                self.assertTrue(h.sites_ok())
            with patch.object(h.erp,'inventory',return_value={'first':'host','next':'host'}):
                self.assertFalse(h.sites_ok())

    def test_notify(self):
        import tempfile, json
        import backup_notify as n
        from pathlib import Path
        from types import SimpleNamespace
        with tempfile.TemporaryDirectory() as d, patch.object(h.erp,'BASE',Path(d)), patch.object(h.erp,'run',return_value=b'admin@clubunio.com'), patch.object(n.subprocess,'run',return_value=SimpleNamespace(stdout=b'accepted',returncode=0)) as send:
            issue = {'failed':[],'legacy_borg_ok':False,'secret':'unrelated'}
            n.notify(issue)
            n.notify(issue)
            self.assertEqual(send.call_count,1)
            self.assertNotIn('unrelated',json.loads(send.call_args.kwargs['input'])['body'])
            n.notify(dict(failed=[],legacy_borg_ok=True))
            self.assertEqual(send.call_count,2)
            with patch.object(h.erp,'run',return_value=b'a@clubunio.com\\nb@clubunio.com'),self.assertRaises(ValueError):
                n.notify(issue)
            self.assertEqual(send.call_count,2)

    def test_failed_job(self):
        with patch.object(h.erp,'run',side_effect=[b'active',b'enabled',b'exit-code']):
            self.assertFalse(h.service('erp-offsite'))


if __name__=='__main__':
    unittest.main()
