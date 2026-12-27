"""No live calls. Exercise client profile and interrupted-registration safeguards."""
import copy
import os
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import patch

sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'erp-master'))
import register
import onboard
from oidc_client import proposal

site='96fc74cb-b03c-47c4-b24b-177fe48728a9'


class Fixture:
    origin=register.ORIGIN
    def __init__(self):
        self.calls=0

    def call(self,path,method,payload,token,status):
        self.calls+=1
        return dict(payload,id='dummy')


class Checks(unittest.TestCase):
    def test_exact_policy(self):
        expected=proposal('prod',960126,site)
        self.assertEqual(expected['redirectUris'],['https://erp-960126.clubunio.com/api/method/clubunio_accounting.sso.callback'])
        register.validate(expected,expected)
        for field,value in [('enabled',True),('publicClient',True),('implicitFlowEnabled',True),
                             ('directAccessGrantsEnabled',True),('serviceAccountsEnabled',True),
                             ('fullScopeAllowed',True),('webOrigins',['*']),('redirectUris',['*']),
                             ('authenticationFlowBindingOverrides',{}),('clientId','other')]:
            with self.assertRaises(ValueError):
                register.validate(expected,dict(expected,**{field:value}))
        for attr in expected['attributes']:
            test=copy.deepcopy(expected)
            del test['attributes'][attr]
            with self.assertRaises(ValueError):
                register.validate(expected,test)

    def test_no_duplicate(self):
        with tempfile.TemporaryDirectory() as d:
            root=Path(d).resolve()
            ep=Fixture()
            real_stat=Path.stat
            def stat(path,*args,**kwargs):
                info=real_stat(path,*args,**kwargs)
                if path==root and os.name=='nt':
                    from types import SimpleNamespace
                    return SimpleNamespace(st_uid=0,st_mode=0o40700)
                return info
            with patch.object(register.os,'getuid',return_value=root.stat().st_uid,create=True),patch.object(Path,'stat',stat):
                register.register(ep,'test','prod',960126,site,root)
                with self.assertRaises(RuntimeError):
                    register.register(ep,'test','prod',960126,site,root)
                self.assertEqual(ep.calls,1)
                self.assertFalse((root/'registration.pending').exists())

    def test_revocation_prevents_credential_access(self):
        for tenant in (253,264,-1,0,True):
            with self.assertRaises(ValueError):
                onboard.issue(lambda sql: self.fail('unexpected SQL'),{'tenant':tenant,'site':site})
        with self.assertRaises(ValueError):
            onboard.issue(lambda sql:'',{'tenant':960126,'site':site})

    def test_arbitrary_issuer_rejected(self):
        with self.assertRaises(ValueError):
            register.Endpoint('https://example.invalid')


if __name__=='__main__':
    unittest.main()
