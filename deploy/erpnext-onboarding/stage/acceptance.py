"""Create and reconcile a private, explicitly synthetic Stage data set."""
import json,os,sys
from pathlib import Path
import frappe
from frappe.sessions import clear_sessions
from annual import check,migrate
from provision import SECRET_ROOT,SITES,atomic_json,ensure_pool
from contract import technical_site


def fixture(job):
    check(job["tenant"]==264 and job["name"]=="FC Auenblick Stage","acceptance club only")
    return dict(tenant=job["tenant"],request=job["request"],currency="CHF",
        parties={"M1":{"type":"Customer","name":"Testmitglied Auenblick"},
                 "L1":{"type":"Supplier","name":"Test Sportbedarf"}},
        invoices=[
            dict(id="RE-TEST-01",kind="Sales Invoice",party="M1",date="2026-03-01",total=15000,
                 lines=[dict(description="Mitgliedschaft",account="3300",cents=12000),
                        dict(description="Anlass",account="3600",cents=3000)]),
            dict(id="KR-TEST-01",kind="Purchase Invoice",party="L1",date="2026-04-01",total=7000,
                 lines=[dict(description="Hallenmiete",account="6320",cents=5000),
                        dict(description="Bälle",account="6330",cents=2000)])],
        allocations=[
            dict(id="GS-1",kind="credit",invoice="RE-TEST-01",date="2026-03-04",cents=1000,description="Beitragsreduktion"),
            dict(id="E-1",kind="payment",invoice="RE-TEST-01",date="2026-03-10",cents=14000),
            dict(id="A-1",kind="payment",invoice="KR-TEST-01",date="2026-04-10",cents=7000)],
        outstanding={"RE-TEST-01":0,"KR-TEST-01":0},
        balances={"3300":-11000,"3600":-3000,"6320":5000,"6330":2000,"Cash":7000,"Payable":0,"Receivable":0})


def run(action):
    ensure_pool()
    job=json.loads((SECRET_ROOT/"job.json").read_text())
    site=technical_site(dict(site_uuid=job["request"]))
    os.chdir(SITES)
    frappe.init(site)
    frappe.connect()
    frappe.set_user("Administrator")
    db=frappe.db
    try:
        check(job["tenant"]==264 and frappe.conf.clubunio_stage_tenant==264 and frappe.conf.clubunio_finance_pool=="clubunio-erp-stage-264","wrong site")
        check(frappe.conf.clubunio_finance_site_uuid==job["request"] and frappe.conf.mute_emails and frappe.conf.pause_scheduler,"binding")
        connection=json.loads((SECRET_ROOT/"sites"/(site+".json")).read_text())["result"]["connection"]
        user="acceptance-264@example.invalid"
        if action=="annual":
            result=migrate(frappe,job,fixture(job),connection)
            db.commit()
            print(json.dumps(result))
        elif action in ("grant","revoke","check"):
            if action=="grant":
                if not db.exists("User",user):
                    frappe.get_doc(dict(doctype="User",email=user,first_name="Stage",last_name="Acceptance",
                        send_welcome_email=0,user_type="System User",roles=[dict(role="ClubUnio Finance Office")])).insert(ignore_permissions=True)
                else:
                    doc=frappe.get_doc("User",user)
                    doc.enabled=1
                    doc.set("roles",[dict(role="ClubUnio Finance Office")])
                    doc.save(ignore_permissions=True)
            if action=="revoke":
                clear_sessions(user=user,keep_current=False,force=True)
                db.set_value("User",user,"enabled",0)
                db.delete("Has Role",dict(parenttype="User",parent=user))
                frappe.clear_cache(user=user)
            db.commit()
            print(json.dumps(dict(enabled=db.get_value("User",user,"enabled"),sessions=db.count("Sessions",dict(user=user)),
                roles=frappe.get_all("Has Role",filters=dict(parent=user,parenttype="User"),pluck="role"))))
        elif action=="invoice":
            doc=db.get_value("Sales Invoice",dict(company=job["name"],is_return=0,docstatus=1),"name")
            check(doc,"missing invoice")
            html=frappe.get_print("Sales Invoice",doc,print_format="Standard",as_pdf=False)
            check("Mitgliedschaft" in html and "Anlass" in html,"missing invoice lines")
            check(not db.count("Email Queue",dict(status="Sent")),"unexpected mail")
            (SECRET_ROOT/"acceptance.html").write_text(html)
            print("invoice preview OK")
        else:
            raise ValueError("unknown action")
    finally:
        db.rollback()
        frappe.destroy()


if __name__=="__main__":
    run(sys.argv[1])
