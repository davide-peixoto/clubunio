"""Run inside the isolated ERP copy. No external mail or production fixtures."""
def acceptance(p):
    import frappe,hashlib,json
    def facts():
        return {t:hashlib.sha256(json.dumps(sorted(json.dumps(dict(r),sort_keys=True,default=str)for r in frappe.db.sql('SELECT * FROM `tab'+t+'`',as_dict=True))).encode()).hexdigest()
            for t in ['Company','Account','Customer','Supplier','Lead','Quotation','Opportunity','Sales Invoice','Payment Entry','Bank Transaction']}
    before=facts();exec(p['configure'],globals());result=configure(p['copy']);assert facts()==before
    assert configure(p['copy'])==result
    exec(p['intake'],globals())
    data={'request_id':'a'*64,'submitted_at':'2026-12-03T12:00:00Z','locale':'de','kind':'both','club':'CRM QA Club',
        'name':'Synthetic QA Contact','email':'crm-qa@example.invalid','members':'123','plan':'club',
        'interests':['SFV'],'message':'<script>alert(1)</script> Freitext bleibt erhalten'}
    one=ingest(data,p['copy']);two=ingest(data,p['copy']);assert one['lead']==two['lead']and two['duplicate']
    lead=frappe.get_doc('Lead',one['lead']);assert len(lead.notes)==1 and '&lt;script&gt;'in lead.notes[0].note
    assert lead.company_name==data['club']and lead.email_id==data['email']and lead.lead_owner=='info@clubunio.com'
    data.update(request_id='b'*64,locale='en',club='Second club',message='New request, same contact')
    three=ingest(data,p['copy']);assert three['lead']==one['lead']and not three['duplicate']
    lead.reload();assert len(lead.notes)==2 and lead.company_name=='CRM QA Club'and 'New request, same contact'in lead.notes[1].note
    frappe.set_user('Administrator');lead.status='Do Not Contact';lead.save();frappe.db.commit()
    data.update(request_id='c'*64);ingest(data,p['copy']);lead.reload();assert lead.status=='Do Not Contact'and len(lead.notes)==3
    assert frappe.db.count('Payment Entry')==0 and frappe.db.count('Sales Invoice')==0
    result.update(idempotent_setup=True,idempotent_delivery=True,followup_preserves_lead=True,do_not_contact_preserved=True,
        de_en_notes=True,html_escaped=True,company_count=frappe.db.count('Company'),synthetic_leads=1,synthetic_notes=3)
    return result
