from copy import deepcopy
from unittest import TestCase,main
from annual import preview
from register import payload
from unittest.mock import patch
import relay


class StageContract(TestCase):
    def setUp(self):
        self.job={"request":"a","tenant":345,"stage":"site","managed":False,"template":"ch-club-v1",
                  "data":{"mode":"annual","vat":"no","cutoff":"2026-12-19","fiscal_year_start":"2026-01-01"}}
        self.src={"tenant":345,"request":"a","currency":"CHF","parties":{"1":{"type":"Customer","name":"Test"}},
                  "invoices":[{"kind":"Sales Invoice","id":"S1","total":125,"party":"1","date":"2026-03-01",
                              "lines":[{"description":"A","account":"3300","cents":100},{"description":"B","account":"3300","cents":25}]}],
                  "allocations":[{"kind":"payment","invoice":"S1","id":"P1","date":"2026-04-01","cents":100}],
                  "outstanding":{"S1":25}}

    def test_scoped_client(self):
        c=payload(self.job,"test")
        self.assertEqual(c["redirectUris"],["https://erp-345-stage.clubunio.com/api/method/clubunio_accounting.sso.callback"])
        self.assertFalse(c["publicClient"] or c["implicitFlowEnabled"] or c["directAccessGrantsEnabled"] or c["serviceAccountsEnabled"] or c["fullScopeAllowed"])
        self.assertEqual(c["attributes"]["pkce.code.challenge.method"],"S256")
        self.assertEqual(c["attributes"]["minimum.acr.value"],"clubunio-mobile-mfa")
        for n in [253,-1,"345",True]:
            with self.assertRaises(ValueError):
                payload(dict(self.job,tenant=n),"test")

    def test_bound_snapshot(self):
        self.assertEqual(preview(self.job,self.src),preview(self.job,deepcopy(self.src)))
        for field,value in (("tenant",253),("request","b"),("currency","EUR"),("outstanding",{"S1":24})):
            with self.assertRaises(ValueError):
                preview(self.job,dict(self.src,**{field:value}))

    def test_orchestration_stops_if_revision_changes(self):
        orchestrate=relay.run
        with patch.object(relay,"run") as step, patch.object(relay,"read") as read:
            job=dict(self.job,revision=4)
            read.side_effect=[job,dict(job,revision=5)]
            with self.assertRaises(ValueError):
                orchestrate(job,"onboard")
            step.assert_called_once_with(job,"prepare")

    def test_orchestration_is_ordered_and_never_activates(self):
        orchestrate=relay.run
        job=dict(self.job,revision=4)
        with patch.object(relay,"run") as step, patch.object(relay,"read",return_value=job):
            orchestrate(job,"onboard")
            self.assertEqual([call.args[1] for call in step.call_args_list],["prepare","register","public","bind"])
            for forbidden in (dict(job,tenant=253),dict(job,managed=True),dict(job,stage="access")):
                with self.assertRaises(ValueError):
                    orchestrate(forbidden,"onboard")

    def test_rejects_duplicate_partial_and_late_rows(self):
        for field,new in (("id","S1"),("invoice","S2"),("date","2027-01-01"),("cents",126)):
            bad=deepcopy(self.src)
            bad["allocations"][0][field]=new
            with self.assertRaises(ValueError):
                preview(self.job,bad)
        for lines in ([],[{"description":"A","cents":124}]):
            bad=deepcopy(self.src)
            bad["invoices"][0]["lines"]=lines
            with self.assertRaises(ValueError):
                preview(self.job,bad)


if __name__=="__main__":
    main()
