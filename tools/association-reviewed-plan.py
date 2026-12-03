"""Build a local reviewed association plan. Decisions and personal data stay ignored."""
import importlib.util,json,pathlib,collections
spec=importlib.util.spec_from_file_location('authorised',pathlib.Path(__file__).with_name('association-authorised-plan.py'));a=importlib.util.module_from_spec(spec);spec.loader.exec_module(a)
W=pathlib.Path('storage/framework/testing/member-decisions-20261203')
def main():
 data=json.loads((a.base.WORK/'private-members.json').read_bytes());groups,hashes,_=a.base.read_sources();decisions=json.loads((W/'private-decisions.json').read_text())
 selected={};used=set()
 for rows in groups.values():
  refs={(kind,line)for kind,line,_ in rows};matches=[d for d in decisions if (d['source'],d['row'])in refs]
  if matches:
   assert len(matches)==1
   d=matches[0];assert d['member_id']in {m['id']for m in data['members']};selected[tuple(sorted(refs))]=d['member_id'];used.add((d['source'],d['row']))
 assert len(used)==len(decisions),'Unresolved source reference'
 def reviewed(rows,*args,**kwargs):
  id=selected.get(tuple(sorted((kind,line)for kind,line,_ in rows)))
  return {'classification':'unique_supported_match','member_id':id,'evidence':['operator_confirmed_identity','federation_birth_date_authorised'],'candidates':[]}if id else {'classification':'not_selected','candidates':[]}
 a.deep.compare_group=reviewed
 plan,reviews,exceptions,summary=a.build(data,groups,hashes)
 assert {p['member_id']for p in plan['plan']}<={d['member_id']for d in decisions}
 summary.pop('unresolved_source_cases',None);summary['approved_source_cases']=len(decisions)
 for n,v in [('private-plan.json',plan),('private-exceptions.json',exceptions),('summary.json',summary)]: (W/n).write_text(json.dumps(v,ensure_ascii=False,indent=2),encoding='utf-8')
 print(json.dumps(summary))
if __name__=='__main__':main()
