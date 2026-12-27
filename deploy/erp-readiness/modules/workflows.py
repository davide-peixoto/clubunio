"""Native workflows on a disposable Stage 264 restore with loopback only."""
import glob
import os
import secrets

import frappe
from clubunio_accounting import stage_policy as policy

if not __debug__ or os.listdir("/sys/class/net") != ["lo"]:
    raise RuntimeError("Requires assertions and a disposable container without external interfaces")
os.chdir("sites")
assert glob.glob("*.erp-stage.internal") == [policy.SITE]
frappe.init(site=policy.SITE, sites_path=".")
frappe.connect()
frappe.set_user("Administrator")
policy.verify_company()
company = policy.COMPANY
assert company == "FC Auenblick Stage"
today = frappe.utils.today()
tag = "CU-QA-" + secrets.token_hex(5)
stores, finished, wip = (x + " - FCA" for x in ("Stores", "Finished Goods", "Work In Progress"))
db = frappe.db
users = {}
audited = ("User", "Item", "Sales Order", "Purchase Order", "Quality Inspection", "Stock Entry",
           "Stock Ledger Entry", "Bin", "GL Entry", "BOM", "Work Order", "Project", "Task",
           "Asset", "Asset Movement", "Email Queue", "Payment Entry")


def counters():
    return {dt: db.count(dt) for dt in audited}


before = counters()
inserted = []


def no_commit():
    raise RuntimeError("Test transaction may not commit")


def create(kind, **fields):
    doc = frappe.get_doc(dict(doctype=kind, **fields))
    doc.insert()
    inserted.append((kind, doc.name))
    return doc


def submit(doc):
    doc.submit()
    doc.reload()
    assert doc.docstatus == 1 and doc.get("company", company) == company
    return doc


def role(key):
    frappe.set_user(users[key])
    frappe.local.cu264_roles = key.split("-")
    assert "System Manager" not in frappe.get_roles()
    assert set(frappe.get_roles()).intersection(policy.MANAGED) == policy.expected({"roles": key.split("-")})
    print("Testing", key, flush=True)


def deny_submit(kind):
    assert not frappe.has_permission(kind, "submit")


def run():
    db.before_commit.add(no_commit)
    for key in ("sales", "purchase", "stock", "quality", "manufacturing", "projects", "assets", "stock-manufacturing"):
        roles = policy.expected({"roles": key.split("-")})
        users[key] = create("User", email=f"clubunio-oidc-{tag}-{key}@example.invalid",
                            first_name="QA", send_welcome_email=0, enabled=1, user_type="System User",
                            roles=[dict(role=r) for r in roles]).name
    customer = create("Customer", customer_name=tag, customer_type="Company",
                      customer_group="ClubUnio Customers", territory="Switzerland").name
    supplier = create("Supplier", supplier_name=tag, supplier_type="Company",
                      supplier_group="ClubUnio Suppliers").name
    raw, product = [create("Item", item_code=tag + suffix, item_group=group,
                           stock_uom="Nos", is_stock_item=1, valuation_rate=10).name
                    for suffix, group in [("-raw", "Raw Material"), ("-fg", "Products")]]
    role("sales")
    deny_submit("Purchase Order")
    sales = submit(create("Sales Order", company=company, customer=customer,
                          delivery_date=today, items=[dict(item_code=product, qty=2, rate=35,
                                                          warehouse=finished, delivery_date=today)]))
    assert sales.base_grand_total == 70
    role("purchase")
    deny_submit("Sales Order")
    order = submit(create("Purchase Order", company=company, supplier=supplier,
                          schedule_date=today, items=[dict(item_code=raw, qty=10, rate=10,
                                                          warehouse=stores, schedule_date=today)]))
    assert order.base_grand_total == 100
    role("stock")
    deny_submit("Work Order")
    receipt = create("Stock Entry", company=company, stock_entry_type="Material Receipt",
                     items=[dict(item_code=raw, qty=10, basic_rate=10, t_warehouse=stores)])
    role("quality")
    deny_submit("Asset")
    parameter = create("Quality Inspection Parameter", parameter=tag)
    check = submit(create("Quality Inspection", inspection_type="Incoming", reference_type="Stock Entry",
                          reference_name=receipt.name, item_code=raw, inspected_by=frappe.session.user, sample_size=2, status="Accepted",
                          readings=[dict(specification=parameter.name, status="Accepted", numeric=0, value="OK", reading_value="OK")]))
    assert check.status == "Accepted" and check.readings[0].status == "Accepted"
    role("stock")
    receipt.reload()
    assert receipt.items[0].quality_inspection == check.name
    submit(receipt)
    assert db.get_value("Bin", {"warehouse": stores, "item_code": raw}, "actual_qty") == 10
    assert db.get_value("Stock Ledger Entry", {"voucher_no": receipt.name}, "stock_value_difference") == 100
    role("manufacturing")
    deny_submit("Stock Entry")
    bom = submit(create("BOM", company=company, item=product, quantity=1,
                        items=[dict(item_code=raw, qty=2, rate=10)]))
    wo = submit(create("Work Order", company=company, production_item=product, bom_no=bom.name,
                       qty=2, source_warehouse=stores, wip_warehouse=wip, fg_warehouse=finished))
    assert wo.required_items[0].item_code == raw and wo.required_items[0].required_qty == 4
    role("stock-manufacturing")
    from erpnext.manufacturing.doctype.work_order.work_order import make_stock_entry
    for purpose in ("Material Transfer for Manufacture", "Manufacture"):
        move = frappe.get_doc(make_stock_entry(wo.name, purpose, qty=2))
        move.insert()
        inserted.append((move.doctype, move.name))
        submit(move)
    wo.reload()
    assert wo.produced_qty == 2 and wo.status == "Completed"
    for code, warehouse, expected in ((raw, stores, 6), (raw, wip, 0), (product, finished, 2)):
        assert db.get_value("Bin", {"warehouse": warehouse, "item_code": code}, "actual_qty") == expected
    role("projects")
    deny_submit("Sales Order")
    project = create("Project", project_name=tag, company=company, status="Open")
    task = create("Task", subject=tag, project=project.name)
    task.status = "Completed"
    task.save()
    task.reload()
    assert task.status == "Completed" and task.project == project.name
    frappe.set_user("Administrator")
    category = create("Asset Category", asset_category_name=tag, enable_cwip_accounting=0,
                      accounts=[dict(company_name=company, fixed_asset_account="Capital Equipment - FCA",
                                     accumulated_depreciation_account="Accumulated Depreciation - FCA",
                                     depreciation_expense_account="Depreciation - FCA")])
    location = create("Location", location_name=tag).name
    other = create("Location", location_name=tag + "-other").name
    fixed = create("Item", item_code=tag + "-asset", item_group="Products", stock_uom="Nos",
                   is_stock_item=0, is_fixed_asset=1, asset_category=category.name).name
    role("assets")
    deny_submit("Quality Inspection")
    asset = submit(create("Asset", company=company, asset_name=tag, item_code=fixed, location=location,
                          asset_type="Existing Asset", purchase_date=today, available_for_use_date=today,
                          gross_purchase_amount=500, net_purchase_amount=500, asset_quantity=1,
                          calculate_depreciation=0))
    assert asset.gross_purchase_amount == 500
    submit(create("Asset Movement", purpose="Transfer", company=company, transaction_date=frappe.utils.now(),
                  assets=[dict(asset=asset.name, source_location=location, target_location=other)]))
    asset.reload()
    assert asset.location == other
    frappe.set_user("Administrator")
    ledger = frappe.get_all("GL Entry", filters={"voucher_type": "Stock Entry", "voucher_no": receipt.name},
                            fields=["debit", "credit", "company"])
    assert sum(row.debit for row in ledger) == sum(row.credit for row in ledger) == 100
    assert all(row.company == company for row in ledger)
    assert all(db.count(dt) == before[dt] for dt in ("Email Queue", "Payment Entry"))


try:
    run()
finally:
    db.rollback()
    frappe.set_user("Administrator")
    assert not any(db.exists(dt, name) for dt, name in inserted)
    assert counters() == before
    print("Rollback verified", len(inserted), "explicit documents and", len(audited), "table counts", flush=True)
    frappe.destroy()
print("PASS seven module roles, seven negative grants, combined manufacturing and stock, balanced receipt GL")
