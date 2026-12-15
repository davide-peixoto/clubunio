"""Post and reconcile a SHA-pinned ClubUnio opening plan on an isolated DEV site."""

import argparse
from collections import Counter
from datetime import date
from decimal import Decimal
import hashlib
import hmac
import json
import os
from pathlib import Path
import re
import sys

from contract import POOL, SITE_SUFFIX, unique_object
from swiss_reference import normalize


MAX_CENTS = 9_999_999_999_999
PLAN_LIMIT = 12_000_000
REF = re.compile(r"clubunio-bexio-[0-9a-f]{64}")
UUID4 = re.compile(r"[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}")
KINDS = {
    "receivable": ("Sales Invoice", "Customer", "debit_to", 1),
    "payable": ("Purchase Invoice", "Supplier", "credit_to", -1),
}
PROTECTED_DOCTYPES = ("Sales Invoice", "Purchase Invoice", "Journal Entry", "Payment Entry")


class InvalidPlan(ValueError):
    pass


def require(condition, code):
    if not condition:
        raise InvalidPlan(code)


def identifier(value):
    return (
        isinstance(value, str) and 0 < len(value) <= 140 and value.strip() == value
        and not any(ord(char) < 32 or ord(char) == 127 or char in "<>" for char in value)
    )


def day(value):
    if not isinstance(value, str):
        raise InvalidPlan("invalid_date")
    try:
        parsed = date.fromisoformat(value)
    except ValueError as exc:
        raise InvalidPlan("invalid_date") from exc
    require(parsed.isoformat() == value, "noncanonical_date")
    return parsed


def cents(value):
    require(type(value) is int and 0 < abs(value) <= MAX_CENTS, "invalid_cents")
    return value


def native_cents(value):
    amount = Decimal(str(value or 0)) * 100
    require(amount.is_finite() and amount == amount.to_integral_value(), "non_cent_erp_amount")
    return int(amount)


def amount(value):
    return str(Decimal(value).scaleb(-2).quantize(Decimal("0.00")))


def require_ref(value):
    require(isinstance(value, str) and REF.fullmatch(value), "invalid_document_reference")


def signed_line(row, party=False):
    require(isinstance(row, dict) and set(row) == ({"account", "signed_cents", "party"} if party else {"account", "signed_cents"}), "invalid_booking_line")
    require(identifier(row["account"]) and (not party or identifier(row["party"])), "invalid_line_identity")
    cents(row["signed_cents"])


def qr_reference(item):
    reference = item.get("payment_reference")
    candidate = reference.replace(" ", "").upper() if reference else ""
    if re.fullmatch(r"(?:[0-9]{27}|RF[0-9]{2}[0-9A-Z]{1,21})", candidate):
        try:
            return normalize(candidate)
        except ValueError as exc:
            raise InvalidPlan("invalid_qr_reference") from exc
    return None


def load_plan(raw, sha, site, company, tenant_id):
    require(isinstance(sha, str) and re.fullmatch("[0-9a-f]{64}", sha), "invalid_plan_pin")
    require(len(raw) <= PLAN_LIMIT and hmac.compare_digest(hashlib.sha256(raw).hexdigest(), sha), "plan_hash_mismatch")
    try:
        plan = json.loads(raw.decode("utf-8-sig"), object_pairs_hook=unique_object)
    except (UnicodeError, ValueError) as exc:
        raise InvalidPlan("invalid_plan_json") from exc
    require(isinstance(plan, dict) and type(plan.get("version")) is int and plan["version"] == 1
            and plan.get("mode") == "offline_opening_plan" and plan.get("matched") is True
            and type(plan.get("difference_count")) is int and plan["difference_count"] == 0
            and plan.get("differences") == [] and type(plan.get("tenant_id")) is int
            and plan["tenant_id"] > 0 and plan["tenant_id"] == tenant_id
            and identifier(plan.get("source_company")), "plan_not_confirmed")
    require(isinstance(site, str) and UUID4.fullmatch(site) and plan.get("target_site") == site
            and identifier(company) and plan.get("target_company") == company
            and plan.get("currency") == "CHF", "plan_target_mismatch")
    cutoff = day(plan.get("cutoff"))
    clearing = plan.get("clearing_account")
    require(identifier(clearing) and type(plan.get("clearing_final_cents")) is int
            and plan["clearing_final_cents"] == 0, "invalid_clearing_account")
    journal = plan.get("opening_journal")
    require(isinstance(journal, dict) and journal.get("posting_date") == cutoff.isoformat()
            and isinstance(journal.get("lines"), list) and len(journal["lines"]) <= 10_000, "invalid_opening_journal")
    require_ref(journal.get("reference"))
    for row in journal["lines"]:
        signed_line(row)
    accounts = {row["account"]: row["signed_cents"] for row in journal["lines"]}
    require(len(accounts) == len(journal["lines"]) and sum(accounts.values()) == 0, "opening_journal_unbalanced")

    recipes = plan.get("open_item_recipes")
    require(isinstance(recipes, list) and len(recipes) <= 10_000, "invalid_open_item_recipes")
    refs, sources, qr_references = {journal["reference"]}, set(), set()
    balance = accounts.get(clearing, 0)
    for item in recipes:
        require(isinstance(item, dict) and isinstance(item.get("kind"), str) and item["kind"] in KINDS
                and all(identifier(item.get(key)) for key in ("source_id", "source_party", "target_party", "document_number"))
                and (item.get("payment_reference") is None or identifier(item["payment_reference"])), "invalid_open_item_identity")
        require_ref(item.get("reference"))
        original, outstanding = cents(item.get("original_total_cents")), cents(item.get("outstanding_cents"))
        require((outstanding > 0) == (original > 0) and abs(outstanding) <= abs(original), "inconsistent_open_item")
        document_type = item.get("document_type", "invoice")
        supported_types = ["invoice"] if outstanding > 0 else ["credit_note"]
        if outstanding < 0:
            supported_types.append("unapplied_cash")
        require(document_type in supported_types, "unsupported_open_item_document_type")
        source_key = item["kind"], document_type == "unapplied_cash", item["source_id"]
        require(item["reference"] not in refs and source_key not in sources, "duplicate_open_item")
        refs.add(item["reference"])
        sources.add(source_key)
        qr = qr_reference(item) if item["kind"] == "receivable" and document_type != "unapplied_cash" else None
        if qr:
            require(qr not in qr_references, "duplicate_qr_reference")
            qr_references.add(qr)
        document_date = day(item.get("document_date"))
        require(document_date <= cutoff and "due_date" in item, "invalid_open_item_dates")
        if item["due_date"] is not None or document_type != "unapplied_cash":
            require(day(item["due_date"]) >= document_date, "invalid_open_item_dates")
        require(isinstance(item.get("journal_lines"), list) and len(item["journal_lines"]) == 2, "invalid_open_item_booking")
        control, offset = item["journal_lines"]
        signed_line(control, party=True)
        signed_line(offset)
        signed = KINDS[item["kind"]][3] * outstanding
        require(control["party"] == item["target_party"] and control["account"] != clearing
                and control["account"] not in accounts and control["signed_cents"] == signed
                and offset == {"account": clearing, "signed_cents": -signed}, "open_item_booking_changed")
        balance += offset["signed_cents"]
    require(balance == 0, "nonzero_clearing_balance")
    require(bool(journal["lines"] or recipes), "empty_opening_plan")
    return plan


def expected_bookings(plan):
    journal = plan["opening_journal"]
    result = {}
    if journal["lines"]:
        result["Journal Entry", journal["reference"]] = journal["lines"]
    for item in plan["open_item_recipes"]:
        doctype = "Journal Entry" if item.get("document_type") == "unapplied_cash" else KINDS[item["kind"]][0]
        result[doctype, item["reference"]] = item["journal_lines"]
    return result


def metadata(plan, sha, item=None):
    data = {"plan_sha256": sha, "source_company": plan["source_company"], "tenant_id": plan["tenant_id"]}
    if item:
        data.update({key: item[key] for key in (
            "source_id", "source_party", "document_number", "document_date", "due_date",
            "payment_reference", "original_total_cents", "outstanding_cents",
        )})
        data["document_type"] = item.get("document_type", "invoice")
    return json.dumps(data, ensure_ascii=True, separators=(",", ":"), sort_keys=True)


def validate_frappe_target(frappe, plan):
    company = frappe.get_all("Company", fields=["name", "default_currency", "cost_center"], limit_page_length=2)
    require(len(company) == 1 and company[0].name == plan["target_company"] and company[0].default_currency == "CHF"
            and bool(company[0].cost_center), "unexpected_erp_company")
    company = company[0]
    advance_party = {
        item["reference"]: KINDS[item["kind"]][1]
        for item in plan["open_item_recipes"] if item.get("document_type") == "unapplied_cash"
    }
    for (doctype, name), lines in expected_bookings(plan).items():
        for line in lines:
            party = line.get("party")
            account = frappe.get_cached_value("Account", line["account"],
                                              ["company", "account_type", "account_currency", "report_type", "is_group", "disabled"], as_dict=True)
            require(account and account.company == company.name and not account.is_group and not account.disabled
                    and account.account_currency == "CHF" and account.report_type == "Balance Sheet", "unexpected_erp_account")
            if party:
                party_type = advance_party.get(name, "Supplier" if doctype == "Purchase Invoice" else "Customer")
                expected_type = "Payable" if party_type == "Supplier" else "Receivable"
                require(account.account_type == expected_type and frappe.db.exists(party_type, party)
                        and not frappe.db.get_value(party_type, party, "disabled"), "unexpected_erp_party")
            else:
                require(account.account_type not in ("Receivable", "Payable")
                        and (line["account"] != plan["clearing_account"] or account.account_type == "Temporary"), "unexpected_erp_clearing")
    return company


def matched_advance_invoice(plan, advance):
    reference = qr_reference(advance)
    require(advance["kind"] == "receivable" and advance.get("document_type") == "unapplied_cash"
            and advance["outstanding_cents"] < 0 and reference, "advance_reference_unconfirmed")
    candidates = [item for item in plan["open_item_recipes"]
                  if item["kind"] == "receivable" and item.get("document_type") == "invoice"
                  and qr_reference(item) == reference]
    require(len(candidates) == 1, "advance_invoice_ambiguous")
    invoice = candidates[0]
    require(invoice["target_party"] == advance["target_party"]
            and invoice["source_party"] == advance["source_party"]
            and invoice["journal_lines"][0]["account"] == advance["journal_lines"][0]["account"]
            and invoice["outstanding_cents"] >= -advance["outstanding_cents"], "advance_invoice_incompatible")
    return invoice


def native_reconcile(frappe, plan, sha, *, historical=False):
    expected = expected_bookings(plan)
    company = plan["target_company"]
    cutoff = plan["cutoff"]
    filters = {"company": company}
    if historical:
        filters["voucher_no"] = ["in", [name for _, name in expected]]
    ledger = frappe.get_all("GL Entry", filters=filters, fields=[
        "voucher_type", "voucher_no", "account", "party", "posting_date", "is_cancelled", "debit", "credit",
    ])
    actual = Counter()
    for row in ledger:
        require(not row.is_cancelled and str(row.posting_date) == cutoff, "unexpected_erp_ledger_date_or_cancellation")
        actual[row.voucher_type, row.voucher_no, row.account, row.party or None] += native_cents(row.debit) - native_cents(row.credit)
    wanted = Counter({
        (doctype, name, line["account"], line.get("party")): line["signed_cents"]
        for (doctype, name), lines in expected.items() for line in lines
    })
    require(dict(actual) == dict(wanted), "erp_ledger_does_not_match_plan")

    if not historical:
        for doctype in PROTECTED_DOCTYPES:
            ids = [row.name for row in frappe.get_all(doctype, filters={"company": company}, fields=["name"])]
            require(set(ids) == {name for kind, name in expected if kind == doctype}, "unexpected_erp_documents")
    journal = plan["opening_journal"]
    if journal["lines"]:
        result = frappe.get_doc("Journal Entry", journal["reference"])
        require(result.docstatus == 1 and result.is_opening == "Yes" and result.user_remark == metadata(plan, sha), "opening_journal_changed")
    settled_advances, settlement_cents = {}, Counter()
    for item in plan["open_item_recipes"]:
        if item.get("document_type") == "unapplied_cash":
            target = reconcile_unapplied_cash(frappe, plan, sha, item, historical=historical)
            if target:
                settled_advances[item["reference"]] = target
                settlement_cents[target] -= item["outstanding_cents"]
    for item in plan["open_item_recipes"]:
        if item.get("document_type") == "unapplied_cash":
            continue
        doctype, party_type, account_field, _sign = KINDS[item["kind"]]
        result = frappe.get_doc(doctype, item["reference"])
        expected_remaining = item["outstanding_cents"] - settlement_cents[item["reference"]]
        require((settlement_cents[item["reference"]] == 0 or expected_remaining >= 0)
                and result.docstatus == 1 and result.is_opening == "Yes" and result.currency == "CHF"
                and bool(result.is_return) == (item["outstanding_cents"] < 0)
                and result.get(party_type.lower()) == item["target_party"]
                and result.get(account_field) == item["journal_lines"][0]["account"]
                and result.get("custom_clubunio_reference") == item["reference"]
                and str(result.due_date) == item["due_date"] and result.remarks == metadata(plan, sha, item)
                and native_cents(result.grand_total) == item["outstanding_cents"]
                and native_cents(result.outstanding_amount) == expected_remaining, "open_item_changed")
        if item["kind"] == "payable":
            require(result.bill_no == item["document_number"] and str(result.bill_date) == item["document_date"],
                    "supplier_invoice_reference_changed")
        else:
            qr = qr_reference(item)
            if qr:
                require(result.get("esr_reference_code") == qr, "swiss_invoice_reference_changed")
                if qr.isdigit():
                    require(result.get("custom_clubunio_qrr") == qr, "swiss_invoice_reference_changed")
            if item["due_date"] < cutoff:
                receivable = frappe.get_all("Payment Ledger Entry", filters={
                    "company": company, "voucher_type": doctype, "voucher_no": result.name,
                    "account": item["journal_lines"][0]["account"], "party": item["target_party"], "delinked": 0,
                }, fields=["posting_date", "due_date", "amount_in_account_currency"])
                require(len(receivable) == 1 and str(receivable[0].posting_date) == cutoff
                        and str(receivable[0].due_date) == item["due_date"]
                        and native_cents(receivable[0].amount_in_account_currency) == item["outstanding_cents"],
                        "opening_receivable_maturity_changed")
    require(sum(value for (_doctype, _name, account, _party), value in actual.items()
                if account == plan["clearing_account"]) == 0, "erp_clearing_not_zero")
    return settled_advances


def reconcile_unapplied_cash(frappe, plan, sha, item, *, historical=False):
    result = frappe.get_doc("Journal Entry", item["reference"])
    control = item["journal_lines"][0]
    party_type = KINDS[item["kind"]][1]
    party_rows = [row for row in result.accounts if row.party]
    require(result.docstatus == 1 and result.is_opening == "Yes" and result.voucher_type == "Opening Entry"
            and result.user_remark == metadata(plan, sha, item) and len(result.accounts) == 2
            and len(party_rows) == 1, "unapplied_cash_changed")
    row = party_rows[0]
    require(row.party_type == party_type and row.party == item["target_party"] and row.account == control["account"]
            and row.account_currency == "CHF" and row.is_advance == "Yes", "unapplied_cash_changed")
    target_type, target_id = "Journal Entry", result.name
    if row.reference_type or row.reference_name:
        require(historical, "unapplied_cash_changed")
        invoice = matched_advance_invoice(plan, item)
        target_type, target_id = "Sales Invoice", invoice["reference"]
        require(row.reference_type == target_type and row.reference_name == target_id
                and native_cents(row.debit_in_account_currency) == 0
                and native_cents(row.credit_in_account_currency) == -item["outstanding_cents"]
                and row.exchange_rate == 1, "unapplied_cash_settlement_changed")
    ledger = frappe.get_all("Payment Ledger Entry", filters={
        "company": plan["target_company"], "voucher_type": "Journal Entry", "voucher_no": result.name,
        "account": control["account"], "party_type": party_type, "party": item["target_party"], "delinked": 0,
    }, fields=["posting_date", "amount_in_account_currency", "against_voucher_type", "against_voucher_no", "voucher_detail_no"])
    require(len(ledger) == 1 and str(ledger[0].posting_date) == plan["cutoff"]
            and ledger[0].against_voucher_type == target_type and ledger[0].against_voucher_no == target_id
            and (target_type == "Journal Entry" or (ledger[0].voucher_detail_no or "") == (row.reference_detail_no or ""))
            and native_cents(ledger[0].amount_in_account_currency) == item["outstanding_cents"],
            "unapplied_cash_ledger_changed")
    return target_id if target_type == "Sales Invoice" else None


def journal_payload(plan, sha, cost_center, item=None):
    lines = item["journal_lines"] if item else plan["opening_journal"]["lines"]
    party_type = KINDS[item["kind"]][1] if item else None
    return {
        "doctype": "Journal Entry", "voucher_type": "Opening Entry", "is_opening": "Yes",
        "company": plan["target_company"], "posting_date": plan["cutoff"], "user_remark": metadata(plan, sha, item),
        "accounts": [{
            "account": line["account"], "cost_center": cost_center, "account_currency": "CHF", "exchange_rate": 1,
            "debit_in_account_currency": amount(max(0, line["signed_cents"])),
            "credit_in_account_currency": amount(max(0, -line["signed_cents"])),
            **({"party_type": party_type, "party": line["party"], "is_advance": "Yes"} if "party" in line else {}),
        } for line in lines],
    }


def invoice_payload(frappe, plan, item, sha, cost_center):
    doctype, party_type, account_field, _sign = KINDS[item["kind"]]
    tool = frappe.new_doc("Opening Invoice Creation Tool")
    tool.company = plan["target_company"]
    tool.cost_center = cost_center
    tool.invoice_type = doctype.split()[0]
    row = frappe._dict(
        party=item["target_party"], party_type=party_type, currency="CHF",
        qty=-1 if item["outstanding_cents"] < 0 else 1,
        temporary_opening_account=plan["clearing_account"], posting_date=plan["cutoff"],
        due_date=item["due_date"], invoice_number=item["reference"],
        supplier_invoice_date=item["document_date"] if item["kind"] == "payable" else None,
        item_name="Opening Invoice Item",
        outstanding_amount=amount(item["outstanding_cents"]),
    )
    payload = tool.get_invoice_dict(row)
    payload.update({
        "currency": "CHF", account_field: item["journal_lines"][0]["account"],
        "is_return": int(item["outstanding_cents"] < 0),
        "remarks": metadata(plan, sha, item), "custom_clubunio_reference": item["reference"],
    })
    if item["kind"] == "payable":
        payload.update({"bill_no": item["document_number"], "bill_date": item["document_date"]})
    else:
        reference = qr_reference(item)
        if reference:
            payload["esr_reference_code"] = reference
            if reference.isdigit():
                payload["custom_clubunio_qrr"] = reference
    return payload


def keep_overdue_receivable_maturity(entry, plan, item):
    if item["kind"] != "receivable" or item["due_date"] >= plan["cutoff"]:
        return

    from erpnext.accounts.party import validate_due_date

    def validate_opening_due_date():
        require(entry.doctype == "Sales Invoice" and entry.is_opening == "Yes"
                and entry.custom_clubunio_reference == item["reference"]
                and str(entry.posting_date) == plan["cutoff"]
                and str(entry.due_date) == item["due_date"], "unexpected_overdue_opening_invoice")
        # Validate against the original invoice date and keep the confirmed
        # opening posting date for the new general ledger and payment ledger.
        validate_due_date(posting_date=item["document_date"], due_date=entry.due_date,
                          template_name=entry.payment_terms_template, doctype=entry.doctype)

    entry.validate_due_date = validate_opening_due_date


def execute(frappe, plan, sha, apply):
    company = validate_frappe_target(frappe, plan)
    # Lock and then check the current state in the same transaction as the postings.
    frappe.db.get_value("Company", company.name, "name", for_update=True)
    journal = plan["opening_journal"]
    expected = expected_bookings(plan)
    existing = {key for key in expected if frappe.db.exists(*key)}
    if existing:
        require(existing == set(expected), "partial_previous_opening_import")
        native_reconcile(frappe, plan, sha)
        return {"mode": "verified_replay", "new_documents": 0, "reconciled": True}
    for doctype in (*PROTECTED_DOCTYPES, "GL Entry"):
        require(not frappe.db.exists(doctype, {"company": company.name}), "target_is_not_empty")
    if not apply:
        return {"mode": "preview", "new_documents": len(expected), "reconciled": False}

    if journal["lines"]:
        entry = frappe.get_doc(journal_payload(plan, sha, company.cost_center))
        entry.insert(set_name=journal["reference"])
        entry.submit()
    for item in plan["open_item_recipes"]:
        if item.get("document_type") == "unapplied_cash":
            entry = frappe.get_doc(journal_payload(plan, sha, company.cost_center, item))
        else:
            entry = frappe.get_doc(invoice_payload(frappe, plan, item, sha, company.cost_center))
            entry.flags.ignore_mandatory = True  # Same as the native Opening Invoice Creation Tool.
            entry.flags.dont_auto_add_taxes = True
            keep_overdue_receivable_maturity(entry, plan, item)
        entry.insert(set_name=item["reference"])
        entry.submit()
    native_reconcile(frappe, plan, sha)
    return {"mode": "applied", "new_documents": len(expected), "reconciled": True}


def ensure_site(frappe, site):
    from provision import SECRET_ROOT

    config = frappe.conf
    expected = f"club-{site.replace('-', '')}.{SITE_SUFFIX}"
    require(UUID4.fullmatch(site) and frappe.local.site == expected
            and config.get("clubunio_finance_pool") == POOL and config.get("clubunio_finance_site_uuid") == site
            and config.get("db_host") == "db" and config.get("mute_emails") is True
            and config.get("pause_scheduler") is True, "not_an_isolated_dev_site")
    state_path = SECRET_ROOT / "sites" / f"{expected}.json"
    result = json.loads(state_path.read_text(encoding="utf-8")).get("result", {})
    require(result.get("site") == expected and result.get("site_uuid") == site
            and result.get("state") == "awaiting_review", "missing_dev_provisioning_proof")
    return result["company"]


def main():
    import contextlib
    import fcntl

    import frappe
    from provision import SECRET_ROOT, SITES, ensure_pool

    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--site-id", required=True)
    parser.add_argument("--tenant", required=True, type=int)
    parser.add_argument("--plan", type=Path, required=True)
    parser.add_argument("--sha256", required=True)
    parser.add_argument("--apply", action="store_true", help="Commit postings in the isolated DEV site after reconciling")
    args = parser.parse_args()
    os.umask(0o077)
    ensure_pool()
    require(UUID4.fullmatch(args.site_id), "invalid_site_id")
    os.chdir(SITES)
    frappe.init(f"club-{args.site_id.replace('-', '')}.{SITE_SUFFIX}")
    try:
        company = ensure_site(frappe, args.site_id)
        with args.plan.open("rb") as plan_file:
            plan = load_plan(plan_file.read(PLAN_LIMIT + 1), args.sha256, args.site_id, company, args.tenant)
        with (SECRET_ROOT / "pool.lock").open("a") as lock:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            frappe.connect()
            frappe.set_user("Administrator")
            with (SECRET_ROOT / "bexio-native.log").open("a", encoding="utf-8") as log:
                with contextlib.redirect_stdout(log), contextlib.redirect_stderr(log):
                    try:
                        result = execute(frappe, plan, args.sha256, args.apply)
                        if result["mode"] == "applied":
                            frappe.db.commit()
                        else:
                            frappe.db.rollback()
                    except BaseException:
                        import traceback

                        frappe.db.rollback()
                        traceback.print_exc()
                        raise
            print(json.dumps(result))
    finally:
        frappe.destroy()


if __name__ == "__main__":
    try:
        main()
    except InvalidPlan as error:
        sys.exit(str(error))
    except Exception:
        sys.exit("Bexio opening import failed. Inspect the private operator log.")
