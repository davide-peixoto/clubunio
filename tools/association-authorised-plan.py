"""Local explicit-authority plan: unique identities, fill blanks, federation DOB authoritative.

No writes or provider calls. Personal proposal files remain ignored locally.
"""
import collections,datetime,hashlib,importlib.util,json,pathlib,re

spec=importlib.util.spec_from_file_location('deep',pathlib.Path(__file__).with_name('association-deep-compare.py'));deep=importlib.util.module_from_spec(spec);spec.loader.exec_module(deep)
base=deep.base
WORK=pathlib.Path('storage/framework/testing/association-authorised-20261203')

def build(data,groups,hashes):
    members=data['members'];byid={m['id']:m for m in members};indexed=deep.build_index(members)
    pooled=collections.defaultdict(list);evidence=collections.defaultdict(set);reviews=[]
    for rows in groups.values():
        match=deep.compare_group(rows,members,indexed,authoritative_birth_date=True)
        if match['classification']!='unique_supported_match':reviews.append({'classification':match['classification'],'source':rows,'candidates':match['candidates']});continue
        pooled[match['member_id']].extend(rows);evidence[match['member_id']].update(match['evidence'])
    owners=collections.defaultdict(set)
    for m in members:
        for f in ['sfv_person_id','pass_number','js_number']:
            if(v:=base.identifier(m.get(f))):owners[(f,v)].add(m['id'])
        if m.get('ahv_hash'):owners[('ahv',m['ahv_hash'])].add(m['id'])
    countries=collections.defaultdict(set)
    for c in data.get('countries',[]):
        for f in ['name','code','iso3']:
            if c.get(f):countries[base.norm(c[f])].add(c['id'])
    plan=[];exceptions=[]
    for id,rows in sorted(pooled.items()):
        m=byid[id];mapped=collections.defaultdict(set)
        dates={base.date(r.get('Geburtsdatum'))for _,_,r in rows}-{None}
        if len(dates)!=1:
            reviews.append({'classification':'conflicting_federation_birth_dates','member_id':id,'source':rows});continue
        mapped['birth_date'].update(dates)
        for _,_,r in rows:
            for f,col in [('sfv_person_id','PersonID'),('pass_number','Passnummer'),('js_number','J+S-Nummer')]:
                raw=str(r.get(col)or'').strip()
                if raw:
                    if(v:=base.identifier(raw)):mapped[f].add(v)
                    else:exceptions.append({'member_id':id,'field':f,'reason':'invalid_source_identifier'})
            raw=str(r.get('AHV-Nummer')or'').strip()
            if raw:
                if(v:=base.ahv(raw)):mapped['ahv'].add(v)
                else:exceptions.append({'member_id':id,'field':'ahv','reason':'invalid_source_ahv'})
            for f,col in [('phone_private','Tel. Privat'),('phone_business','Tel. G. direkt'),('mobile','Tel. Mobil'),('street','Strasse'),('postal_code','PLZ'),('city','Ort')]:
                if(v:=str(r.get(col)or'').strip()):mapped[f].add(v)
            for col in ['E-Mail Privat']:
                if(v:=str(r.get(col)or'').strip()):mapped['email'].add(v)
            for f,col in [('country_id','Land'),('nationality_id','Nationalität')]:
                choices=countries[base.norm(r.get(col))]
                if len(choices)==1:mapped[f].update(choices)
        if not mapped.get('email'):
            mapped['email'].update(str(r.get('E-Mail Geschäftlich')or'').strip()for _,_,r in rows if str(r.get('E-Mail Geschäftlich')or'').strip())
        fill={};replace={}
        for f,values in mapped.items():
            if not values:continue
            old=base.date(m.get(f))if f=='birth_date' else m.get(f)
            if f=='ahv'and m.get('ahv_present'):continue
            if f not in ['birth_date','ahv']and str(old or'').strip():continue
            if f=='email'and len({base.norm(v)for v in values})==1:values={sorted(values)[0]}
            if len(values)!=1:
                exceptions.append({'member_id':id,'field':f,'reason':'conflicting_source_values'});continue
            value=next(iter(values))
            if f=='birth_date':
                if old!=value:
                    if str(m.get('birth_date')or'').strip():replace[f]=value
                    else:fill[f]=value
                continue
            if f=='ahv':
                if m.get('ahv_present'):continue
                lookup=hashlib.sha256(value.encode()).hexdigest()
            else:
                if str(old or'').strip():continue
                lookup=value
            if f in ['sfv_person_id','pass_number','js_number','ahv'] and owners[(f,lookup)]-{id}:
                exceptions.append({'member_id':id,'field':f,'reason':'identifier_owned_by_another_dossier'});continue
            if f=='email' and not re.fullmatch(r'[^\s@]+@[^\s@]+\.[^\s@]+',value):
                exceptions.append({'member_id':id,'field':f,'reason':'invalid_source_email'});continue
            if f in ['street','postal_code','city','country_id']:
                incompatible=any(m.get(k)and mapped.get(k)and base.norm(m[k])not in{base.norm(v)for v in mapped[k]}for k in ['street','postal_code','city','country_id'])
                if incompatible or(f=='street'and m.get('house_number')):continue
            fill[f]=value
        if fill or replace:plan.append({'member_id':id,'row_version':m['row_version'],'fill':fill,'replace':replace,'evidence':sorted(evidence[id]),'source_rows':[(k,line)for k,line,_ in rows]})
    proposed=collections.defaultdict(set)
    for item in plan:
        for f,v in item['fill'].items():
            if f in ['sfv_person_id','pass_number','js_number','ahv']:proposed[(f,hashlib.sha256(v.encode()).hexdigest()if f=='ahv'else v)].add(item['member_id'])
    for item in plan:
        for f,v in list(item['fill'].items()):
            if f in ['sfv_person_id','pass_number','js_number','ahv']and len(proposed[(f,hashlib.sha256(v.encode()).hexdigest()if f=='ahv'else v)])>1:
                del item['fill'][f];exceptions.append({'member_id':item['member_id'],'field':f,'reason':'identifier_proposed_for_multiple_dossiers'})
    plan=[p for p in plan if p['fill']or p['replace']]
    result={'target':'prod','tenant_id':12,'authority':{'birth_date':'federation_pass_or_id','email':'fill_empty_only'},'source_sha256':hashes,'plan':plan}
    summary={'matched_dossiers':len(pooled),'changed_dossiers':len(plan),'fill_fields':dict(collections.Counter(f for p in plan for f in p['fill'])),'replace_fields':dict(collections.Counter(f for p in plan for f in p['replace'])),'unresolved_source_cases':len(reviews),'field_exceptions':len(exceptions),'production_writes':0}
    return result,reviews,exceptions,summary

def main():
    WORK.mkdir(parents=True,exist_ok=True);data=json.loads((base.WORK/'private-members.json').read_bytes());groups,hashes,_=base.read_sources()
    plan,reviews,exceptions,summary=build(data,groups,hashes)
    for name,value in [('private-plan.json',plan),('private-review.json',reviews),('private-field-exceptions.json',exceptions),('summary.json',summary)]:
        (WORK/name).write_text(json.dumps(value,ensure_ascii=False,indent=2),encoding='utf-8')
    print(json.dumps(summary))

if __name__=='__main__':main()
