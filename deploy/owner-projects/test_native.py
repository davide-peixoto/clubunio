def acceptance(payload):
    import frappe,json
    frappe.set_user('Administrator')
    namespace={}
    exec(payload['engine']+'\n'+payload['configure'],namespace)
    source=payload['source']
    def call(**p):return namespace['execute'](frappe,p,True)
    before=namespace['protected'](frappe)
    project=namespace['setup'](frappe,True)
    assert call(**source)['changed']==len(source['tasks'])
    frappe.db.commit()
    assert call(**source)['changed']==0
    proof=namespace['verify'](frappe,source,before,True)
    key=next(k for k,t in source['tasks'].items() if t['status']=='review')
    def current():return call(op='list')['tasks'][key]
    old=current()
    change=dict(op='edit',id=key,rev=old['rev'],actor='Portal #7',
        values=dict(owner='QA',title='Manual',priority='P2',status='working',hours=3.5,
            sprint='QA Sprint',points=5,release='v1',due='2030-01-01',comment='QA only',stage='test',
            technical='accepted',business='submitted'))
    call(**change)
    for bad in [change,dict(change,id='XX-404'),dict(change,rev=current()['rev'],values={'company':'other'}),
                dict(change,rev=current()['rev'],values={'github':'https://example.org/'})]:
        try:call(**bad)
        except ValueError:pass
        else:raise AssertionError('Expected rejection')
    modified=json.loads(json.dumps(source))
    modified['tasks'][key].update(title='Incoming',action='Next action')
    assert call(**modified)['conflicts']==1
    item=current()
    assert item['owner']=='QA' and item['title']=='Manual' and item['action']=='Next action'
    assert item['status']=='working' and item['pending']=={'title':'Incoming'}
    assert item['technical']=='accepted' and item['business']=='submitted'
    call(op='edit',id=key,rev=item['rev'],actor='Portal #7',resolve={'title':'chat'},values={})
    assert current()['title']=='Incoming' and not current()['pending']
    assert any('delta' in e for e in call(op='history',id=key)['events'])
    assert any('text' in e for e in call(op='history',id=key)['events'])
    new=call(op='create',values=dict(source['tasks'][key],title='Only QA',depends=[key]),actor='Portal #7')
    assert call(op='list')['tasks'][new['id']]['depends']==[key]
    assert call(**modified)['changed']==0
    doc=frappe.get_doc('Task',old['name'])
    doc.status='Pending Review'
    doc.save()
    assert current()['status']=='accept'
    try:frappe.delete_doc('Task',old['name'])
    except Exception:pass
    else:raise AssertionError('Protected task deleted')
    assert namespace['protected'](frappe)==before
    proof.update(merge=True,history=True,guard=True,optimistic_lock=True,dependencies=True,repeat=True)
    return proof
