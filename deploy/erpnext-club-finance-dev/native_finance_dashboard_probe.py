"""Compare the dashboard with rolled-back native CHF postings in the RAM DEV pool."""

import json
import os

import frappe
from erpnext.accounts.utils import get_fiscal_year
from frappe.utils import getdate
from werkzeug.test import EnvironBuilder
from werkzeug.wrappers import Request

from bexio_opening_import import ensure_site
from clubunio_accounting.dashboard import summary
from contract import SITE_SUFFIX
from native_bexio_opening_probe import FIXTURES
from provision import SITES, ensure_pool


def require(condition, message):
    if not condition:
        raise ValueError(message)


def require_denied(company):
    try:
        summary(company)
    except frappe.PermissionError:
        return
    raise ValueError("Finance aggregates visible outside the managed connector and company")


def journal(company, rows):
    doc = frappe.get_doc({
        "doctype": "Journal Entry", "company": company, "voucher_type": "Journal Entry",
        "posting_date": getdate(), "accounts": rows,
    }).insert()
    doc.submit()
    return doc.name


def main():
    ensure_pool()
    os.chdir(SITES)
    site_uuid, company = FIXTURES["b"]
    site = f"club-{site_uuid.replace('-', '')}.{SITE_SUFFIX}"
    frappe.init(site)
    try:
        require(ensure_site(frappe, site_uuid) == company, "Unexpected synthetic company")
        frappe.connect()
        connector = "clubunio-connector@" + site
        request = EnvironBuilder(
            base_url="https://" + site, path="/api/method/clubunio_accounting.dashboard.summary",
            headers={"Authorization": "token synthetic-dashboard-fixture"},
        )
        frappe.local.request = Request(request.get_environ())
        frappe.set_user("Administrator")
        require_denied(company)
        frappe.set_user(connector)
        require_denied("Other Company")
        before = summary(company)
        require(before["budget"] is None and before["cash_cents"] is not None and before["result_cents"] is not None,
                "Synthetic site requires an unused budget and an active fiscal year")
        frappe.set_user("Administrator")
        payment_count = frappe.db.count("Payment Entry")
        center, cash, income = frappe.db.get_value(
            "Company", company, ["cost_center", "default_cash_account", "default_income_account"],
        )
        expense = frappe.db.get_value("Account", {
            "company": company, "root_type": "Expense", "is_group": 0, "disabled": 0,
        }, "name", order_by="lft")
        require(all((center, cash, income, expense)), "Synthetic chart is incomplete")
        fiscal_year, _, _ = get_fiscal_year(getdate(), company=company)
        budget = frappe.get_doc({
            "doctype": "Budget", "company": company, "budget_against": "Cost Center", "cost_center": center,
            "account": expense, "from_fiscal_year": fiscal_year, "to_fiscal_year": fiscal_year,
            "budget_amount": 1000, "applicable_on_booking_actual_expenses": 1,
            "action_if_annual_budget_exceeded": "Warn", "action_if_accumulated_monthly_budget_exceeded": "Ignore",
        }).insert()
        budget.submit()
        frappe.set_user(connector)
        baseline = summary(company)["budget"]
        require(baseline["amount_cents"] == 100000, "Native submitted budget was not selected")

        frappe.set_user("Administrator")
        journal_id = journal(company, [
            {"account": cash, "debit_in_account_currency": 125.50, "cost_center": center},
            {"account": income, "credit_in_account_currency": 125.50, "cost_center": center},
            {"account": expense, "debit_in_account_currency": 45.25, "cost_center": center},
            {"account": cash, "credit_in_account_currency": 45.25, "cost_center": center},
        ])
        frappe.set_user(connector)
        after = summary(company)
        cash_delta = after["cash_cents"] - before["cash_cents"]
        result_delta = after["result_cents"] - before["result_cents"]
        expense_delta = after["budget"]["booked_cents"] - baseline["booked_cents"]
        require(cash_delta == result_delta == 8025 and expense_delta == 4525, "Native book and dashboard differ")
        require(after["budget"]["amount_cents"] == 100000, "Budget changed after posting")
        require(frappe.db.count("Payment Entry") == payment_count, "Unexpected payment entries")

        frappe.db.rollback()
        require(summary(company) == before, "Native ledger changed after rollback")
        require(not frappe.db.exists("Journal Entry", journal_id), "Probe journal persisted")
        require(not frappe.db.exists("Budget", budget.name), "Probe budget persisted")
        print(json.dumps({
            "native_dashboard": True, "cash_delta_cents": cash_delta, "result_delta_cents": result_delta,
            "booked_expense_delta_cents": expense_delta, "annual_budget_cents": 100000,
            "wrong_company_and_user_denied": True, "rollback_verified": True, "payments_created": False,
        }))
    finally:
        if frappe.db:
            frappe.db.rollback()
        frappe.destroy()


if __name__ == "__main__":
    main()
