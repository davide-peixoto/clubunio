"""Import the normalised non-VAT Stage annual export in one ERPNext transaction."""
from decimal import Decimal
from datetime import date
import json, hashlib


def check(ok, message):
    if not ok:
        raise ValueError(message)


def money(cents):
    check(type(cents) is int, "integer cents required")
    return float(Decimal(cents)/100)


def cents(value):
    return int((Decimal(str(value))*100).to_integral_exact())


def preview(job, source):
    d=job["data"]
    check(job["tenant"]==source["tenant"] and job["request"]==source["request"],"binding")
    check(d["mode"]=="annual" and d["vat"]=="no" and source["currency"]=="CHF","unsupported profile")
    refs=set()
    gross={}
    for doc in source["invoices"]:
        check(doc["id"] not in refs and doc["kind"] in ("Sales Invoice","Purchase Invoice"),"duplicate or type")
        refs.add(doc["id"])
        check(date.fromisoformat(d["fiscal_year_start"])<=date.fromisoformat(doc["date"])<=date.fromisoformat(d["cutoff"]),"period")
        check(doc["lines"] and all(type(row["cents"]) is int and row["cents"]>0 and row["description"].strip() for row in doc["lines"]),"positions")
        total=sum(row["cents"] for row in doc["lines"])
        check(total==doc["total"],"line difference")
        check(doc["party"] in source["parties"],"unknown party")
        gross[doc["id"]]=total
    for row in source["allocations"]:
        check(row["id"] not in refs and row["kind"] in ("payment","credit"),"allocation")
        refs.add(row["id"])
        check(row["invoice"] in gross and type(row["cents"]) is int and 0<row["cents"]<=gross[row["invoice"]],"overpayment")
        doc=next(v for v in source["invoices"] if v["id"]==row["invoice"])
        check(date.fromisoformat(doc["date"])<=date.fromisoformat(row["date"])<=date.fromisoformat(d["cutoff"]),"payment period")
        gross[row["invoice"]]-=row["cents"]
    check(gross==source["outstanding"],"open item difference")
    return hashlib.sha256(json.dumps(source,sort_keys=True).encode()).hexdigest()


def migrate(frappe,job,source,connection):
    fingerprint=preview(job,source)
    db=frappe.db
    company=job["name"]
    check(frappe.conf.clubunio_stage_tenant==job["tenant"] and frappe.conf.clubunio_finance_site_uuid==job["request"]
          and frappe.conf.mute_emails and frappe.conf.pause_scheduler and frappe.get_all("Company",pluck="name")==[company],"isolation")
    ref="custom_clubunio_reference"
    prefix="stage:"+job["request"]+":"
    marker="annual-"+job["request"]
    previous=db.get_default(marker)
    check(not previous or previous==fingerprint,"source changed")
    ids={}
    def party_doc(doctype,ident,fields):
        key=prefix+ident
        names=frappe.get_all(doctype,filters={ref:key},pluck="name")
        if previous:
            check(len(names)==1,"missing or duplicate record")
            return frappe.get_doc(doctype,names[0])
        check(not names,"unexpected existing reference")
        obj=frappe.get_doc(dict(doctype=doctype,**fields))
        obj.set(ref,key)
        return obj.insert(ignore_permissions=True)

    for key,party in source["parties"].items():
        check(party["type"] in ("Customer","Supplier"),"party")
        if party["type"]=="Customer":
            fields=dict(customer_name=party["name"],customer_group=connection["customer_group"],
                        territory=connection["territory"],customer_type="Individual")
        else:
            fields=dict(supplier_name=party["name"],supplier_group=connection["supplier_group"],supplier_type="Company")
        ids[key]=party_doc(party["type"],key,fields).name
    invoices={}
    for row in source["invoices"]:
        sales=row["kind"]=="Sales Invoice"
        check(source["parties"][row["party"]]["type"]==("Customer" if sales else "Supplier"),"party type")
        fields=dict(company=company,currency="CHF",posting_date=row["date"],set_posting_time=1,due_date=row["date"],items=[])
        if sales:
            fields.update(customer=ids[row["party"]])
        else:
            fields.update(supplier=ids[row["party"]],bill_no=row["id"],bill_date=row["date"])
        for line in row["lines"]:
            account=db.get_value("Account",dict(company=company,account_number=line["account"],is_group=0,
                root_type="Income" if sales else "Expense"),"name")
            check(account,"account missing")
            fields["items"].append(dict(item_code=connection["item_code" if sales else "expense_item_code"],
                description=line["description"],qty=1,rate=money(line["cents"]),
                **{("income_account" if sales else "expense_account"):account}))
        doc=party_doc(row["kind"],row["id"],fields)
        check(cents(doc.grand_total)==row["total"] and len(doc.items)==len(row["lines"]),"invoice total")
        for item,expected in zip(doc.items,fields["items"]):
            check(item.description==expected["description"] and cents(item.amount)==cents(expected["rate"]),"position mismatch")
            field="income_account" if sales else "expense_account"
            check(item.get(field)==expected[field],"wrong account")
        if not previous:
            doc.submit()
        check(doc.docstatus==1,"inactive invoice")
        invoices[row["id"]]=doc
    for row in source["allocations"]:
        invoice=invoices[row["invoice"]]
        sales=invoice.doctype=="Sales Invoice"
        amount=money(row["cents"])
        if row["kind"]=="credit":
            from erpnext.controllers.sales_and_purchase_return import make_return_doc
            if not previous:
                credit=make_return_doc(invoice.doctype,invoice.name)
                credit.set(ref,prefix+row["id"])
                credit.set_posting_time=1
                credit.posting_date=row["date"]
                credit.update_outstanding_for_self=0
                credit.items=credit.items[:1]
                credit.items[0].qty=-1
                credit.items[0].rate=amount
                credit.items[0].price_list_rate=amount
                credit.items[0].discount_percentage=0
                credit.items[0].discount_amount=0
                credit.items[0].description=row["description"]
                credit.insert(ignore_permissions=True)
                credit.submit()
            check(db.exists(invoice.doctype,{ref:prefix+row["id"],"docstatus":1,"return_against":invoice.name,"grand_total":-amount}),"credit mismatch")
        else:
            from erpnext.accounts.doctype.payment_entry.payment_entry import get_payment_entry
            payment_ref=prefix+row["id"]
            if not previous:
                cash=db.get_value("Account",dict(company=company,is_group=0,account_type="Cash"),"name")
                check(cash,"cash account missing")
                payment=get_payment_entry(invoice.doctype,invoice.name,party_amount=amount,bank_account=cash,bank_amount=amount)
                payment.reference_no=payment_ref
                payment.reference_date=payment.posting_date=row["date"]
                payment.references[0].allocated_amount=amount
                payment.insert(ignore_permissions=True)
                payment.submit()
            check(db.sql("""select 1 from `tabPayment Entry` p join `tabPayment Entry Reference` r on r.parent=p.name
                where p.docstatus=1 and p.company=%s and p.reference_no=%s and r.reference_name=%s and r.allocated_amount=%s""",
                (company,payment_ref,invoice.name,amount)),"payment mismatch")
    for key,doc in invoices.items():
        check(cents(db.get_value(doc.doctype,doc.name,"outstanding_amount"))==source["outstanding"][key],"ERP open item mismatch")
    balances=db.sql("""select account,sum(debit-credit) balance from `tabGL Entry` where company=%s
        and is_cancelled=0 and posting_date between %s and %s group by account""",
        (company,job["data"]["fiscal_year_start"],job["data"]["cutoff"]))
    check(balances and sum(cents(value) for _,value in balances)==0,"unbalanced journal")
    by_account={}
    for account,value in balances:
        code,kind=db.get_value("Account",account,["account_number","account_type"])
        key=code or kind
        check(key and key not in by_account,"ambiguous account")
        by_account[key]=cents(value)
    check(by_account==source["balances"],"GL balance mismatch "+str(by_account))
    if not previous:
        db.set_default(marker,fingerprint)
    return dict(parties=len(ids),invoices=len(invoices),lines=sum(len(x.items) for x in invoices.values()),
        allocations=len(source["allocations"]),balances=by_account,replay=bool(previous))
