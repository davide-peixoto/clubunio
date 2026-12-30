"""Native REST permissions and immutable publishing, exclusively on an ERP clone."""
def acceptance(p):
    import frappe,json,hashlib
    tables=['Company','Customer','Issue','Comment','Sales Invoice','Payment Entry','Bank Transaction']
    columns={t:frappe.db.get_table_columns(t)for t in tables}
    names={t:[r[0]for r in frappe.db.sql('SELECT name FROM `tab'+t+'`')]for t in tables}
    def facts():
        return {t:hashlib.sha256(json.dumps(sorted(json.dumps(dict(r),sort_keys=True,default=str)for r in frappe.db.sql(
            'SELECT '+','.join('`'+c+'`'for c in columns[t])+' FROM `tab'+t+'` WHERE name IN %s',(tuple(names[t])or ('__no_rows__',),),as_dict=True))).encode()).hexdigest()for t in tables}
    before=facts();exec(p['configure'],globals());credentials=configure(p['copy'],p.get('supplied'));assert facts()==before
    for t in tables:
        if t!='Comment':assert frappe.db.count(t)==len(names[t]),t
    for row in frappe.db.sql('SELECT reference_doctype FROM `tabComment` WHERE name NOT IN %s',(tuple(names['Comment'])or ('__no_rows__',),),as_dict=True):
        assert row.reference_doctype in ['Role','User','DocType','Custom Field','Custom DocPerm','Translation','Client Script'],row.reference_doctype
    again=configure(p['copy'],credentials);assert again['api_key']==credentials['api_key']and again['api_secret']==credentials['api_secret']
    frappe.destroy()
    from frappe.app import application
    from werkzeug.test import Client
    from werkzeug.wrappers import Response
    http=Client(application,Response);headers={'Authorization':'token '+credentials['api_key']+':'+credentials['api_secret']}
    def request(method,path,data=None):
        r=http.open(path,method=method,json=data,headers=headers,base_url='http://'+p['site'])
        assert r.status_code<300, 'Native REST failed: '+str(r.status_code)+' '+str((r.get_json()or{}).get('exc_type'))
        return r.get_json()['data']
    customer=request('POST','/api/resource/Customer',{'customer_name':'Synthetic Owner Support QA','customer_type':'Company',
        'customer_group':'Commercial','territory':'Switzerland','custom_clubunio_owner_reference':'clubunio:owner:qa:tenant:999'})
    issue=request('POST','/api/resource/Issue',{'subject':'Synthetic owner API test','customer':customer['name'],
        'description':'Approved synthetic summary','custom_clubunio_owner_reference':'clubunio:owner:qa:ticket:999','custom_clubunio_tenant_reference':'clubunio:owner:qa:tenant:999'})
    comment=request('POST','/api/resource/Comment',{'comment_type':'Comment','reference_doctype':'Issue','reference_name':issue['name'],
        'content':'Escaped &lt;synthetic&gt; summary','custom_clubunio_owner_reference':'clubunio:owner:qa:post:999'})
    assert comment['reference_name']==issue['name']and customer['custom_clubunio_owner_reference'].endswith('tenant:999')
    # The integration can never publish replies or create financial documents.
    blocked=http.post('/api/resource/ClubUnio%20Support%20Reply',json={'issue':issue['name'],'body':'Unauthorized','visible_to_club':1},headers=headers,base_url='http://'+p['site'])
    assert blocked.status_code==403,'Reply create status '+str(blocked.status_code)+' '+str((blocked.get_json()or{}).get('exc_type'))
    for doctype in ['Sales Invoice','Payment Entry','Quotation']:
        from urllib.parse import quote
        r=http.post('/api/resource/'+quote(doctype),json={},headers=headers,base_url='http://'+p['site']);assert r.status_code==403
    frappe.init(site=p['site']);frappe.connect();frappe.set_user('Administrator')
    public=frappe.get_doc({'doctype':'ClubUnio Support Reply','issue':issue['name'],'body':'Public synthetic reply','visible_to_club':1}).insert();public.submit()
    internal=frappe.get_doc({'doctype':'ClubUnio Support Reply','issue':issue['name'],'body':'Private synthetic reply','visible_to_club':0}).insert();internal.submit()
    draft=frappe.get_doc({'doctype':'ClubUnio Support Reply','issue':issue['name'],'body':'Draft synthetic reply','visible_to_club':1}).insert()
    frappe.db.commit();public.body='Must not be edited after publication'
    try:public.save();raise AssertionError('Submitted reply was editable')
    except frappe.UpdateAfterSubmitError:pass
    frappe.db.rollback();frappe.destroy()
    from urllib.parse import urlencode
    query=urlencode({'filters':json.dumps([['issue','=',issue['name']],['docstatus','=',1],['visible_to_club','=',1]]),'fields':json.dumps(['name','body','docstatus','visible_to_club'])})
    rows=request('GET','/api/resource/ClubUnio%20Support%20Reply?'+query)
    assert len(rows)==1 and rows[0]['body']=='Public synthetic reply'
    return {'native_rest_customer_issue_comment':True,'financial_api_denied':True,'integration_cannot_publish':True,
        'published_replies_immutable':True,'public_reply_filter':True,'setup_idempotent':True,'existing_business_rows_unchanged':True}
