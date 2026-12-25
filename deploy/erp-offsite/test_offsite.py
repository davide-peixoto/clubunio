import datetime as dt
import importlib.util
import json
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch
import erp_offsite as e

spec = importlib.util.spec_from_file_location('pg',Path(__file__).resolve().parents[1]/'security-gdrive-backup.py')
pg = importlib.util.module_from_spec(spec)
spec.loader.exec_module(pg)


class Inventory(unittest.TestCase):
    def test_backend_discovery(self):
        main='clubunio-erp-prod-backend-1'
        extra='clubunio-erp-264-prod-web-1'
        rows=f'{main} running\n{extra} running\nclubunio-erp-stage-253-web-1 running\n'
        with patch.object(e,'run',side_effect=[rows.encode(),b'["erp.clubunio.com","second.internal"]',b'["third.internal"]']):
            self.assertEqual(e.inventory(),{e.MAIN:main,'second.internal':main,'third.internal':extra})
        with patch.object(e,'run',side_effect=[rows.encode(),b'["erp.clubunio.com"]',b'["erp.clubunio.com"]']):
            with self.assertRaises(ValueError):
                e.inventory()
        with patch.object(e,'run',return_value=f'{main} exited'.encode()):
            with self.assertRaises(ValueError):
                e.inventory()

class Checks(unittest.TestCase):
    def setUp(self):
        td = tempfile.TemporaryDirectory()
        self.addCleanup(td.cleanup)
        self.root = Path(td.name)
        (self.root/'erpnext-prod').mkdir()
        (self.root/'erpnext-prod/backup.key').write_bytes(b'x'*32)
        self.now = dt.datetime.now(e.UTC)
        self.state = self.root/'erp-crm-drive.json'
        self.remote = {}
        self.sites = {e.MAIN:'clubunio-erp-prod-backend-1','test.internal':'clubunio-erp-264-prod-web-1'}
        for mod, attr, value in [(e,'BASE',self.root),(pg,'BASE',self.root),(e,'inventory',lambda:self.sites),
                (e,'drive',self.drive),(e,'encrypted_site',lambda c,s,k:b'cipher'),(e,'read_crm',lambda k,n:b'crm')]:
            self.enterContext(patch.object(mod,attr,value))

    def drive(self,op,*args):
        if op=='copyto':
            self.assertEqual(args[-1],'--immutable')
            self.assertNotIn(args[1],self.remote)
            self.remote[args[1]]=Path(args[0]).read_bytes()
        else:
            self.assertEqual(op,'cat')
            return self.remote[args[0]]

    def test_new_site_and_recovery_map(self):
        e.snapshot(self.now)
        self.sites['new.internal']='another'
        e.snapshot(self.now)
        info=json.loads(self.state.read_bytes())
        self.assertEqual(set(info['sites']),set(self.sites))
        root=e.REMOTE+info['snapshot']+'/'
        data=self.remote[root+'index.aesgcm']
        self.assertEqual(json.loads(e.AESGCM(b'x'*32).decrypt(data[:12],data[12:],b'clubunio-erp-index-v1')),self.sites)
        self.assertNotIn(b'new.internal',self.remote[root+'manifest.json'])
        self.assertEqual(len(info['files']),5)

    def test_disappeared(self):
        e.snapshot(self.now)
        old=self.state.read_bytes()
        del self.sites['test.internal']
        with self.assertRaises(ValueError):
            e.snapshot(self.now)
        self.assertEqual(old,self.state.read_bytes())

    def test_bad_drive(self):
        with patch.object(e,'drive',return_value=b'wrong'),self.assertRaises(ValueError):
            e.snapshot(self.now)
        self.assertFalse(self.state.exists())

    def test_failure_keeps_other_archives(self):
        with patch.object(e,'read_crm',side_effect=ValueError),self.assertRaises(ValueError):
            e.snapshot(self.now)
        self.assertEqual(len(self.remote),2)
        self.assertFalse(self.state.exists())

    def test_stale(self):
        with self.assertRaises(ValueError):
            e.today((self.now-dt.timedelta(days=1)).strftime(e.STAMP),self.now)

    def test_postgres_day_and_completeness(self):
        for age in (1,0):
            stamp=self.now-dt.timedelta(days=age)
            folder=self.root/stamp.strftime(e.STAMP)
            folder.mkdir()
            names=['clubunio_dev.dump','clubunio_prod.dump','clubunio_stage.dump','keycloak.dump',
                   'postgres-globals.sql','identity-and-private-material']
            names += ['ClubUnio'+t+'.'+part for t in ('Stage','Prod') for part in ('recovery','private-storage')]
            data=b'Salted__fixture'
            files={n+'.enc':{'bytes':len(data),'sha256':e.digest(data)} for n in names}
            for name in files:
                (folder/name).write_bytes(data)
            meta=dict(folder=str(folder),completed_utc=stamp.strftime('%Y-%m-%dT%H:%M:%SZ'),files=files)
            latest=self.root/'latest.json'
            latest.write_text(json.dumps(meta))
            if age:
                with self.assertRaises(ValueError):
                    pg.snapshot()
            else:
                self.assertEqual(pg.snapshot()[1],folder)
                del files['ClubUnioProd.private-storage.enc']
                latest.write_text(json.dumps(meta))
                with self.assertRaises(ValueError):
                    pg.snapshot()


if __name__=='__main__':
    unittest.main()
