import importlib.util
import re
import sqlite3
import unittest
from datetime import date
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import Mock, patch


def load_dashboard(frappe):
    path = Path(__file__).parent / "frappe-app" / "clubunio_accounting" / "dashboard.py"
    spec = importlib.util.spec_from_file_location("clubunio_dashboard_test", path)
    module = importlib.util.module_from_spec(spec)
    modules = {
        "frappe": frappe,
        "frappe.utils": SimpleNamespace(getdate=lambda: date(2026, 12, 15)),
        "erpnext.accounts.utils": SimpleNamespace(get_fiscal_year=Mock()),
        "clubunio_accounting.sso": SimpleNamespace(
            AccessDenied=PermissionError, deny=Mock(side_effect=PermissionError),
            site_context=lambda: ("synthetic-site", "synthetic-uuid"),
        ),
    }
    with patch.dict("sys.modules", modules):
        spec.loader.exec_module(module)
    return module


class DashboardTest(unittest.TestCase):
    def setUp(self):
        self.db = sqlite3.connect(":memory:")
        self.db.row_factory = sqlite3.Row
        self.addCleanup(self.db.close)
        self.db.executescript("""
            CREATE TABLE `tabAccount` (name TEXT, company TEXT, is_group INT, root_type TEXT, account_type TEXT);
            CREATE TABLE `tabGL Entry` (account TEXT, company TEXT, debit INT, credit INT, is_cancelled INT,
                posting_date DATE, finance_book TEXT, is_opening TEXT, voucher_type TEXT, cost_center TEXT);
            CREATE TABLE `tabCost Center` (name TEXT, company TEXT, lft INT, rgt INT);
            CREATE TABLE `tabBudget` (company TEXT, docstatus INT, budget_against TEXT, cost_center TEXT, account TEXT,
                budget_start_date DATE, budget_end_date DATE, budget_amount INT);
            INSERT INTO `tabAccount` VALUES
                ('Bank', 'Club', 0, 'Asset', 'Bank'), ('Cash', 'Club', 0, 'Asset', 'Cash'),
                ('Stock', 'Club', 0, 'Asset', 'Stock'), ('Dues', 'Club', 0, 'Income', ''),
                ('Training', 'Club', 0, 'Expense', '');
            INSERT INTO `tabCost Center` VALUES ('Main', 'Club', 1, 6), ('Youth', 'Club', 2, 3), ('Events', 'Club', 4, 5);
            INSERT INTO `tabBudget` VALUES ('Club', 1, 'Cost Center', 'Youth', 'Training', '2026-07-01', '2027-06-30', 750),
                ('Club', 0, 'Project', 'Events', 'Training', '2026-07-01', '2027-06-30', 999),
                ('Club', 2, 'Project', 'Events', 'Training', '2026-07-01', '2027-06-30', 999),
                ('Other', 1, 'Project', 'Events', 'Training', '2026-07-01', '2027-06-30', 999);
            INSERT INTO `tabGL Entry` VALUES
                ('Bank', 'Club', 600, 0, 0, '2026-06-01', '', 'Yes', 'Journal Entry', ''),
                ('Bank', 'Club', 150, 200, 0, '2026-10-01', 'Default', 'No', 'Journal Entry', ''),
                ('Cash', 'Club', 60, 0, 0, '2026-10-01', NULL, 'No', 'Journal Entry', ''),
                ('Bank', 'Club', 999, 0, 0, '2027-03-01', '', 'No', 'Journal Entry', ''),
                ('Bank', 'Club', 999, 0, 0, '2026-10-01', 'Tax', 'No', 'Journal Entry', ''),
                ('Stock', 'Club', 90, 0, 0, '2026-10-01', '', 'No', 'Journal Entry', ''),
                ('Cash', 'Other', 999, 0, 0, '2026-10-01', '', 'No', 'Journal Entry', ''),
                ('Training', 'Club', 25, 0, 0, '2026-06-30', '', 'No', 'Journal Entry', 'Youth'),
                ('Training', 'Club', 150, 10, 0, '2026-10-01', 'Default', 'No', 'Journal Entry', 'Youth'),
                ('Training', 'Club', 20, 0, 0, '2026-10-01', '', 'No', 'Journal Entry', 'Events'),
                ('Training', 'Club', 999, 0, 1, '2026-10-01', '', 'No', 'Journal Entry', 'Youth'),
                ('Training', 'Club', 999, 0, 0, '2026-10-01', '', 'Yes', 'Journal Entry', 'Youth'),
                ('Training', 'Club', 999, 0, 0, '2026-10-01', '', 'No', 'Period Closing Voucher', 'Youth'),
                ('Dues', 'Club', 0, 100, 0, '2026-10-01', '', 'No', 'Sales Invoice', 'Youth');
        """)
        self.frappe = SimpleNamespace(
            whitelist=lambda **options: lambda method: method,
            db=SimpleNamespace(sql=self.query),
            session=SimpleNamespace(user="clubunio-connector@synthetic-site"),
            get_request_header=Mock(return_value="token synthetic:synthetic"),
            get_all=Mock(return_value=[SimpleNamespace(name="Club", default_currency="CHF", default_finance_book="Default")]),
        )
        self.dashboard = load_dashboard(self.frappe)
        self.dashboard.get_fiscal_year.return_value = ("2026-27", date(2026, 7, 1), date(2027, 6, 30))

    def query(self, sql, params, as_dict=False):
        params = {key: value.isoformat() if isinstance(value, date) else value for key, value in params.items()}
        rows = self.db.execute(re.sub(r"%\((\w+)\)s", r":\1", sql), params).fetchall()
        if not as_dict:
            return rows
        scopes = [SimpleNamespace(**dict(row)) for row in rows]
        for scope in scopes:
            scope.budget_start_date = date.fromisoformat(scope.budget_start_date)
            scope.budget_end_date = date.fromisoformat(scope.budget_end_date)
        return scopes

    def test_summary_uses_current_company_and_book_with_distinct_liquidity_and_fiscal_scopes(self):
        self.assertEqual(self.dashboard.summary("Club"), {
            "site_uuid": "synthetic-uuid", "company": "Club", "currency": "CHF", "as_of": "2026-12-15",
            "cash_cents": 61000, "result_cents": -6000,
            "budget": {"amount_cents": 75000, "booked_cents": 14000},
        })
        self.dashboard.get_fiscal_year.assert_called_once_with(date(2026, 12, 15), company="Club", raise_on_missing=False)

    def test_ambiguous_unsupported_or_absent_budget_is_never_reported_as_zero(self):
        for scope, start, center in [
            ("Cost Center", "2026-07-01", "Main"),
            ("Cost Center", "2025-07-01", "Events"),
            ("Project", "2026-07-01", "Events"),
        ]:
            with self.subTest(scope=scope, start=start, center=center):
                self.db.execute(
                    "INSERT INTO `tabBudget` VALUES ('Club', 1, ?, ?, 'Training', ?, '2027-06-30', 200)",
                    (scope, center, start),
                )
                self.assertIsNone(self.dashboard.summary("Club")["budget"])
                self.db.execute("DELETE FROM `tabBudget` WHERE budget_amount = 200")
        self.db.execute("DELETE FROM `tabBudget`")
        self.assertIsNone(self.dashboard.summary("Club")["budget"])

    def test_missing_fiscal_year_preserves_cash_but_hides_period_metrics(self):
        self.dashboard.get_fiscal_year.return_value = False
        summary = self.dashboard.summary("Club")
        self.assertEqual(summary["cash_cents"], 61000)
        self.assertIsNone(summary["result_cents"])
        self.assertIsNone(summary["budget"])

    def test_wrong_company_or_session_is_denied_before_any_ledger_query(self):
        self.frappe.db.sql = Mock(side_effect=AssertionError("ledger access denied"))
        with self.assertRaises(PermissionError):
            self.dashboard.summary("Other")
        self.frappe.session.user = "Administrator"
        with self.assertRaises(PermissionError):
            self.dashboard.summary("Club")
        self.frappe.db.sql.assert_not_called()


if __name__ == "__main__":
    unittest.main()
