"""Read-only fiscal aggregates for an individual ClubUnio DEV site."""

from decimal import Decimal, ROUND_HALF_UP

import frappe
from erpnext.accounts.utils import get_fiscal_year
from frappe.utils import getdate

from clubunio_accounting.sso import AccessDenied, deny, site_context


def cents(value):
    return int((Decimal(str(value or 0)) * 100).to_integral_value(rounding=ROUND_HALF_UP))


@frappe.whitelist(methods=["GET"])
def summary(company):
    try:
        site, site_uuid = site_context()
        if (frappe.session.user != "clubunio-connector@" + site
                or not frappe.get_request_header("Authorization", "").startswith("token ")):
            raise AccessDenied
        companies = frappe.get_all(
            "Company", fields=["name", "default_currency", "default_finance_book"], limit_page_length=2,
        )
        if len(companies) != 1 or companies[0].name != company or companies[0].default_currency != "CHF":
            raise AccessDenied
    except AccessDenied:
        return deny()

    today = getdate()
    params = {"company": company, "through": today, "book": companies[0].default_finance_book or ""}
    fiscal_year = get_fiscal_year(today, company=company, raise_on_missing=False)
    cash = cash_balance(params)
    result = budget = None
    if fiscal_year:
        _, params["start"], params["end"] = fiscal_year
        result = booked_result(params)
        budget = budget_comparison(params)
    return {
        "site_uuid": site_uuid, "company": company, "currency": "CHF", "as_of": today.isoformat(),
        "cash_cents": cash, "result_cents": result, "budget": budget,
    }


def cash_balance(params):
    value, accounts = frappe.db.sql(
        """
        SELECT SUM(gl.debit - gl.credit), COUNT(DISTINCT account.name)
        FROM `tabAccount` account
        LEFT JOIN `tabGL Entry` gl ON gl.account = account.name
            AND gl.company = %(company)s AND gl.is_cancelled = 0 AND gl.posting_date <= %(through)s
            AND COALESCE(gl.finance_book, '') IN ('', %(book)s)
        WHERE account.company = %(company)s AND account.is_group = 0
            AND account.root_type = 'Asset' AND account.account_type IN ('Bank', 'Cash')
        """, params,
    )[0]
    return cents(value) if accounts else None


def booked_result(params):
    value = frappe.db.sql(
        """
        SELECT SUM(gl.credit - gl.debit)
        FROM `tabGL Entry` gl
        JOIN `tabAccount` account ON account.name = gl.account AND account.company = gl.company
        WHERE gl.company = %(company)s AND gl.is_cancelled = 0
            AND gl.posting_date BETWEEN %(start)s AND %(through)s
            AND COALESCE(gl.finance_book, '') IN ('', %(book)s)
            AND gl.is_opening != 'Yes' AND gl.voucher_type != 'Period Closing Voucher'
            AND account.root_type IN ('Income', 'Expense')
        """, params,
    )[0][0]
    return cents(value)


def budget_comparison(params):
    scopes = frappe.db.sql(
        """
        SELECT budget.budget_against, budget.budget_start_date, budget.budget_end_date, budget.budget_amount,
            account.name AS expense_account, center.lft, center.rgt
        FROM `tabBudget` budget
        LEFT JOIN `tabAccount` account ON account.name = budget.account AND account.company = budget.company
            AND account.root_type = 'Expense' AND account.is_group = 0
        LEFT JOIN `tabCost Center` center ON center.name = budget.cost_center AND center.company = budget.company
        WHERE budget.company = %(company)s AND budget.docstatus = 1
            AND budget.budget_start_date <= %(end)s AND budget.budget_end_date >= %(start)s
        ORDER BY account.name, center.lft
        """, params, as_dict=True,
    )
    amount = yearly_budget(scopes, params["start"], params["end"])
    if amount is None:
        return None

    booked = frappe.db.sql(
        """
        SELECT SUM(gl.debit - gl.credit)
        FROM `tabGL Entry` gl
        JOIN `tabCost Center` entry_center ON entry_center.name = gl.cost_center AND entry_center.company = gl.company
        WHERE gl.company = %(company)s AND gl.is_cancelled = 0
            AND gl.posting_date BETWEEN %(start)s AND %(through)s
            AND COALESCE(gl.finance_book, '') IN ('', %(book)s)
            AND gl.is_opening != 'Yes' AND gl.voucher_type != 'Period Closing Voucher'
            AND EXISTS (
                SELECT 1 FROM `tabBudget` budget
                JOIN `tabCost Center` budget_center ON budget_center.name = budget.cost_center
                    AND budget_center.company = budget.company
                WHERE budget.company = gl.company AND budget.account = gl.account AND budget.docstatus = 1
                    AND budget.budget_against = 'Cost Center'
                    AND budget.budget_start_date = %(start)s AND budget.budget_end_date = %(end)s
                    AND entry_center.lft >= budget_center.lft AND entry_center.rgt <= budget_center.rgt
            )
        """, params,
    )[0][0]
    return {"amount_cents": amount, "booked_cents": cents(booked)}


def yearly_budget(scopes, start, end):
    amount = Decimal("0")
    previous_account, previous_end = None, 0
    for scope in scopes:
        if (scope.budget_against != "Cost Center" or scope.budget_start_date != start
                or scope.budget_end_date != end or not scope.expense_account or scope.lft is None or scope.rgt is None
                or scope.lft >= scope.rgt or scope.budget_amount is None or scope.budget_amount <= 0
                or (scope.expense_account == previous_account and scope.lft <= previous_end)):
            return None
        amount += Decimal(str(scope.budget_amount))
        previous_account, previous_end = scope.expense_account, scope.rgt
    return cents(amount) or None
