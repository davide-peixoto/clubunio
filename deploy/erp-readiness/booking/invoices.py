from erpnext.accounts.report.balance_sheet.balance_sheet import execute as bs
from erpnext.accounts.report.profit_and_loss_statement.profit_and_loss_statement import execute as pl
from erpnext.accounts.doctype.sales_invoice.sales_invoice import make_sales_return
from erpnext.accounts.doctype.purchase_invoice.purchase_invoice import make_debit_note

def one(dt,**filters):
    return frappe.get_all(dt,filters=filters,pluck="name",order_by="name asc",limit=1)[0]

assert frappe.db.count("Company")==1
company=one("Company")
c=frappe.get_doc("Company",company)
assert c.default_currency=="CHF"
tag="QA-BOOK-"+c.abbr
day=frappe.utils.today()
assert day.startswith("2026-")

def reports():
    def filters():
        return frappe._dict(company=company,filter_based_on="Fiscal Year",from_fiscal_year="2026",to_fiscal_year="2026",periodicity="Yearly",accumulated_values=1)
    b=bs(filters())[1]
    p=pl(filters())[1]
    def total(rows,key):
        return round(next((r["total"] for r in rows if key in str(r.get("account"))),0),2)
    return (total(b,"Total Asset"),total(b,"Total Liability"),total(b,"Provisional Profit"),total(p,"Profit for the year"),total(b,"Total (Credit)"))

def doc(dt, **data):
    return frappe.get_doc(dict(doctype=dt,**data)).insert()

def invoice(sales,rate):
    typ="Sales Invoice" if sales else "Purchase Invoice"
    fields=dict(customer=customer.name,debit_to=c.default_receivable_account) if sales else dict(supplier=supplier.name,credit_to=c.default_payable_account,bill_no=tag,bill_date=day)
    item=dict(item_code=service.name,qty=1,rate=rate,cost_center=one("Cost Center",is_group=0))
    if sales: item["income_account"]=one("Account",root_type="Income",is_group=0,disabled=0)
    else: item["expense_account"]=one("Account",root_type="Expense",is_group=0,disabled=0)
    return doc(typ,company=company,posting_date=day,due_date=day,items=[item],**fields).submit()

def check_gl(d,amount):
    assert d.docstatus==1 and d.grand_total==amount
    dr,cr=frappe.db.sql("SELECT sum(debit),sum(credit) FROM `tabGL Entry` WHERE voucher_type=%s AND voucher_no=%s AND company=%s AND is_cancelled=0",(d.doctype,d.name,company))[0]
    assert dr==cr and abs(dr)==abs(amount),(dr,cr,amount)

def check_bs(x,y):
    delta=tuple(round(a-b,2) for a,b in zip(reports(),before))
    assert delta==(x,y,x-y,x-y,x),delta
    print("PASS balance and P&L",delta)

assert c.stock_received_but_not_billed, "Missing stock clearing account"
clearing=frappe.get_doc("Account",c.stock_received_but_not_billed)
assert clearing.account_type=="Stock Received But Not Billed" and clearing.company==company
assert not clearing.is_group and not clearing.disabled and clearing.account_currency=="CHF"
if c.abbr=="SVSP":
    assert clearing.account_number=="2001" and clearing.parent_account.startswith("200 - ")
before=reports()
try:
    customer=doc("Customer",customer_name=tag,customer_type="Company",customer_group=one("Customer Group",is_group=0),territory=one("Territory",is_group=0))
    supplier=doc("Supplier",supplier_name=tag,supplier_group=one("Supplier Group",is_group=0))
    service=doc("Item",item_code=tag,item_name=tag,item_group=one("Item Group",is_group=0),stock_uom="Nos",is_stock_item=0)
    a=invoice(True,125)
    b=invoice(False,45)
    check_gl(a,125)
    check_gl(b,45)
    check_bs(125,45)
    import time
    foreign="QA-BOOK-"+{"SVSP":"FCA","FCA":"SVSP"}[c.abbr]
    for _ in range(12):
        for typ in ("Sales Invoice","Purchase Invoice"):
            assert frappe.db.exists(typ+" Item",{"item_code":tag,"docstatus":1})
            assert not frappe.db.exists(typ+" Item",{"item_code":foreign})
        time.sleep(1)
    print("PASS own and absent other invoice items",tag,int(time.time()))
    ra=make_sales_return(a.name).insert().submit()
    rb=make_debit_note(b.name).insert().submit()
    check_gl(ra,-125)
    check_gl(rb,-45)
    check_bs(0,0)
    for d in (ra,rb,a,b):
        d.reload().cancel()
        assert d.docstatus==2
    check_bs(0,0)
finally:
    frappe.db.rollback()
    assert not frappe.db.exists("Item",tag)
    assert not frappe.db.exists("Account",{"account_name":"QA Stock Received But Not Billed"})
    assert reports()==before
    print("PASS rollback")
