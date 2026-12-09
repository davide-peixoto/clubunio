"""Native CRM operations. Invoked only by the root-owned local bridge."""
import html
import json
import re

USER='website-crm@clubunio.com'

def ingest(data,copy):
    import frappe
    assert set(data)<=set(['request_id','submitted_at','locale','kind','club','name','email','members','plan','interests','message'])
    assert re.fullmatch('[a-f0-9]{64}',data['request_id'])
    assert data['locale']in ['de','en'] and data['kind']in ['demo','quote','both']
    assert data.get('plan','')in ['',None,'start','verein','club','large']
    for field,limit in [('club',120),('name',120),('email',140),('message',1200)]:
        assert isinstance(data.get(field,''),str)and len(data.get(field,''))<=limit
    assert data['club'].strip()and data['name'].strip()
    frappe.utils.validate_email_address(data['email'],throw=True)
    members=data.get('members');assert members in [None,'']or (str(members).isdigit()and 1<=int(members)<=1000000)
    assert isinstance(data.get('interests',[]),list)and len(data.get('interests',[]))<=7
    assert all(isinstance(x,str)and len(x)<=120 for x in data.get('interests',[]))
    frappe.set_user(USER)
    old=frappe.db.get_value('CRM Note',{'custom_clubunio_request_id':data['request_id']},['parent','parenttype'],as_dict=True)
    if old:
        assert old.parenttype=='Lead';frappe.get_doc('Lead',old.parent).check_permission('read')
        return {'lead':old.parent,'duplicate':True}
    email=data['email'].strip().lower()
    matches=frappe.get_all('Lead',filters={'email_id':email},pluck='name',limit=2)
    assert len(matches)<=1,'Ambiguous existing lead; manual review required'
    if matches:
        lead=frappe.get_doc('Lead',matches[0]);lead.check_permission('write')
    else:
        lead=frappe.new_doc('Lead');lead.update({'first_name':data['name'],'company_name':data['club'],
            'email_id':email,'utm_source':'ClubUnio Website','lead_owner':'info@clubunio.com','language':data['locale']})
    labels=copy[data['locale']]
    lines=[labels['intro']]
    for field in ['submitted_at','kind','club','name','email','members','plan','interests','message']:
        value=data.get(field,'')
        if field=='kind':value=labels['kinds'][value]
        if isinstance(value,list):value=', '.join(value)
        if value not in [None,'']:lines.append(labels[field]+': '+str(value))
    note='<p>'+html.escape('\n'.join(lines)).replace('\n','<br>')+'</p>'
    lead.append('notes',{'note':note,'added_by':USER,'added_on':frappe.utils.now_datetime(),
        'custom_clubunio_request_id':data['request_id']})
    if lead.is_new():lead.insert()
    else:lead.save()
    frappe.db.commit()
    return {'lead':lead.name,'duplicate':False}
