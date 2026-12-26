"""Offline checks, no configuration or server access."""
import json
import os
import unittest
from pathlib import Path

os.environ['CLUBUNIO_ERP_POOL']='cu-erp-stage-960126'
from contract import parse_request, technical_site
from oidc_client import proposal, ACR

root=Path(__file__).resolve().parent


class Tests(unittest.TestCase):
    def setUp(self):
        self.raw=(root/'stage-fixture.json').read_bytes()
        self.job=parse_request(self.raw)

    def test_environment(self):
        self.assertEqual(technical_site(self.job),'club-96fc74cbb03c47c4b24b177fe48728a9.erp-stage.internal')
        for key,value in [('environment','prod'),('language','xx'),('tax_profile','vat'),
                          ('site_uuid','../'),('company_abbr','ZZ;'),('fiscal_year_end','2025-04-01'),
                          ('callback','https://example.invalid')]:
            with self.assertRaises(ValueError):
                parse_request(json.dumps({**self.job,key:value}))
        with self.assertRaises(ValueError):
            parse_request('{"environment":"stage","environment":"stage"}')

    def test_profiles(self):
        for env in ('stage','prod'):
            profile=proposal(env,960126,self.job['site_uuid'])
            self.assertFalse(profile['enabled'] or profile['publicClient'] or profile['directAccessGrantsEnabled']
                or profile['implicitFlowEnabled'] or profile['serviceAccountsEnabled'])
            self.assertEqual(profile['clientId'],f'clubunio-erp-{env}-960126')
            self.assertEqual(profile['attributes']['minimum.acr.value'],ACR)
            self.assertEqual(profile['attributes']['pkce.code.challenge.method'],'S256')
            self.assertEqual(len(profile['redirectUris']),1)
            self.assertNotIn('*',profile['redirectUris'][0])
            self.assertEqual('-stage.' in profile['redirectUris'][0],env=='stage')
        for n in [-1,0,253,264,True]:
            with self.assertRaises(ValueError):
                proposal('prod',n,self.job['site_uuid'])

    def test_labels(self):
        doc=json.loads((root/'documents.json').read_text(encoding='utf8'))
        self.assertEqual(len(doc['formats']),15)
        for row in [*doc['formats'].values(),*doc['labels'].values()]:
            self.assertEqual(len(row),2)
            self.assertTrue(all(isinstance(v,str) and v.strip() for v in row))
        chart=json.loads((root/'ch-club-v1.json').read_text(encoding='utf8'))['accounts']
        self.assertEqual(len(chart),10)
        for field in ['number','purpose']:
            self.assertEqual(len({row[field] for row in chart}),len(chart))


if __name__=='__main__':
    unittest.main()
