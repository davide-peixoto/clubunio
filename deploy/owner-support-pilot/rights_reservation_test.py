"""Offline gates for the editor nomination. No external services or live accounts."""
from types import SimpleNamespace
import unittest
from unittest.mock import Mock

from rights_reservation import EDITOR, SITE, bind_confirmed_editor, nomination


class ReservationTest(unittest.TestCase):
    def setUp(self):
        self.email = "test-editor@clubunio.com"
        self.selection = nomination(self.email)
        self.login = dict(email=self.email, provider="test-keycloak", subject="test-sub", namespace="clubunio-dev",
                          platform_owner=True, login_confirmed=True, email_verified=True, role=EDITOR,
                          confirmed_issues=["ISSUE-1"])
        self.account = SimpleNamespace(email=self.email, enabled=1, last_login="test-login", api_key=None,
                                       social_logins=[SimpleNamespace(provider="test-keycloak", userid="test-sub")])
        self.site = SimpleNamespace(local=SimpleNamespace(site=SITE), get_doc=Mock(return_value=self.account),
                                    db=SimpleNamespace(exists=Mock(return_value=False)))
        self.bind = Mock()

    def execute(self, *, env="dev", issues=None, **overrides):
        bind_confirmed_editor(self.site, self.bind, self.selection, identity=self.login | overrides,
                              env=env, issues=["ISSUE-1"] if issues is None else issues)

    def test_pending_only_until_explicit_case_and_personal_identity(self):
        self.assertEqual(self.selection["namespaces"], ["clubunio-dev", "clubunio-stage"])
        self.assertIsNone(self.selection["approver"])
        for values in [{"login_confirmed": False}, {"platform_owner": False}, {"email_verified": False},
                       {"namespace": "clubunio-stage"}, {"env": "prod"}, {"subject": "wrong-id"},
                       {"role": "ClubUnio Reply Approver"}, {"email": "other@example.invalid"},
                       {"issues": []}, {"issues": ["ISSUE-2"]}]:
            with self.subTest(values=values), self.assertRaises(RuntimeError):
                self.execute(**values)
        self.bind.assert_not_called()

    def test_no_overwrite_no_api_account_no_unconfirmed_login(self):
        self.site.db.exists.return_value = True
        with self.assertRaises(RuntimeError):
            self.execute()
        self.site.db.exists.return_value = False
        self.account.api_key = "test"
        with self.assertRaises(RuntimeError):
            self.execute()
        self.account.api_key = None
        self.account.last_login = None
        with self.assertRaises(RuntimeError):
            self.execute()
        self.bind.assert_not_called()

    def test_explicit_case_handed_to_existing_scoped_checks(self):
        for env in ("dev", "stage"):
            self.execute(env=env, namespace="clubunio-" + env)
            self.bind.assert_called_once_with(self.email, EDITOR, env, ["ISSUE-1"],
                                              approved={(self.email, env): EDITOR})
            self.bind.reset_mock()


if __name__ == "__main__":
    unittest.main()
