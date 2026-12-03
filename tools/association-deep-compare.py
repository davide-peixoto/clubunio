"""Read-only local matching with explicit evidence, never a production import.

Compound given names require a matching surname and exact DOB or corroborating
existing identifier/contact. Similarity alone produces review suggestions only.
Stdout is aggregate metadata; all row-level results stay in ignored local files.
"""
import collections, difflib, hashlib, importlib.util, json, pathlib, re, unicodedata

spec=importlib.util.spec_from_file_location('association_reconcile',pathlib.Path(__file__).with_name('association-reconcile.py'))
base=importlib.util.module_from_spec(spec);spec.loader.exec_module(base)
WORK=pathlib.Path('storage/framework/testing/association-deep-compare-20261203')

def tokens(value):
    value=str(value or '').casefold().translate(str.maketrans({'ß':'ss','æ':'ae','œ':'oe','ø':'o','ł':'l','đ':'d'}))
    value=''.join(c for c in unicodedata.normalize('NFKD',value) if not unicodedata.combining(c))
    return tuple(re.findall(r'[^\W_]+',value,flags=re.UNICODE))

def phone(value):
    v=base.digits(value)
    if v.startswith('00'):v=v[2:]
    if len(v)==10 and v.startswith('0'):v='41'+v[1:]
    return v if len(v)>=9 else ''

def build_index(members):
    index=collections.defaultdict(set);byid={m['id']:m for m in members}
    for m in members:
        for key,value in [('dob',base.date(m.get('birth_date'))),('surname',tokens(m.get('last_name'))),('email',base.norm(m.get('email'))),('person',base.identifier(m.get('sfv_person_id'))),('pass',base.identifier(m.get('pass_number'))),('js',base.identifier(m.get('js_number'))),('ahv_hash',m.get('ahv_hash'))]:
            if value:index[(key,value)].add(m['id'])
        for f in ['mobile','phone_private','phone_business']:
            if(v:=phone(m.get(f))):index[('phone',v)].add(m['id'])
    return index,byid

def given_relation(a,b):
    a,b=tokens(a),tokens(b)
    if not a or not b:return None
    if a==b:return 'normalized_name'
    # Whole given-name tokens, never arbitrary substring matching (Ann != Anna).
    if set(a)<set(b) or set(b)<set(a):return 'compound_given_name'
    if sorted(a)==sorted(b):return 'reordered_given_names'
    return None

def source_identity(rows):
    first=rows[0][2]
    return {'first':first.get('Vorname',''),'last':first.get('Name',''),'second':first.get('Zweitname',''),
        'dob':base.date(first.get('Geburtsdatum')),
        'person':{base.identifier(r.get('PersonID'))for _,_,r in rows}-{None},
        'pass':{base.identifier(r.get('Passnummer'))for _,_,r in rows}-{None},
        'js':{base.identifier(r.get('J+S-Nummer'))for _,_,r in rows}-{None},
        'ahv_hash':{hashlib.sha256(v.encode()).hexdigest()for _,_,r in rows if(v:=base.ahv(r.get('AHV-Nummer')))},
        'emails':{base.norm(r.get(k))for _,_,r in rows for k in ['E-Mail Privat','E-Mail Geschäftlich']}-{''},
        'phones':{phone(r.get(k))for _,_,r in rows for k in ['Tel. Mobil','Tel. Privat','Tel. G. direkt']}-{''}}

def source_conflicts(rows):
    pooled=source_identity(rows)
    conflicts=[key for key in ['person','pass','js','ahv_hash']if len(pooled[key])>1]
    if len({base.date(r.get('Geburtsdatum'))for _,_,r in rows}-{None})>1:conflicts.append('birth_date')
    return conflicts

def candidate(identity,m,authoritative_birth_date=False):
    s=identity
    if m.get('company'):return None
    evidence=[];conflicts=[]
    same_dob=bool(s['dob'] and base.date(m.get('birth_date'))==s['dob'])
    if same_dob:evidence.append('birth_date_exact')
    elif s['dob'] and base.date(m.get('birth_date')):conflicts.append('birth_date_differs')
    surname=tokens(s['last'])==tokens(m.get('last_name')) and bool(tokens(s['last']))
    relation=given_relation(s['first'],m.get('first_name'))
    full_reversed=sorted(tokens(s['first'])+tokens(s['last']))==sorted(tokens(m.get('first_name'))+tokens(m.get('last_name')))
    if surname:evidence.append('surname_normalized')
    if relation:evidence.append(relation)
    if full_reversed and not(surname and relation):evidence.append('full_name_tokens_reordered')
    for field,key,label in [('sfv_person_id','person','person_id_exact'),('pass_number','pass','pass_number_exact'),('js_number','js','js_number_exact')]:
        value=base.identifier(m.get(field))
        if value and value in s[key]:evidence.append(label)
        elif value and s[key]:conflicts.append(field+'_differs')
    if m.get('ahv_hash') and m['ahv_hash'] in s['ahv_hash']:evidence.append('ahv_hash_exact')
    elif m.get('ahv_hash') and s['ahv_hash']:conflicts.append('ahv_differs')
    if base.norm(m.get('email')) in s['emails']:evidence.append('own_email_exact')
    if any(phone(m.get(f)) in s['phones'] for f in ['mobile','phone_private','phone_business']):evidence.append('own_phone_exact')
    id_match=any(k in evidence for k in ['person_id_exact','pass_number_exact','js_number_exact','ahv_hash_exact'])
    contact=any(k in evidence for k in ['own_email_exact','own_phone_exact'])
    name_ok=bool(surname and relation)
    if not (same_dob or name_ok or id_match or contact):return None
    similarity=(difflib.SequenceMatcher(None,' '.join(tokens(s['first'])),' '.join(tokens(m.get('first_name')))).ratio()+difflib.SequenceMatcher(None,' '.join(tokens(s['last'])),' '.join(tokens(m.get('last_name')))).ratio())/2
    verified_date_correction=authoritative_birth_date and name_ok and (id_match or contact)
    strong=(same_dob and (name_ok or full_reversed)) or (id_match and(name_ok or same_dob)) or (name_ok and not m.get('birth_date') and contact) or verified_date_correction
    plausible=strong or (name_ok and(id_match or contact or same_dob)) or (name_ok and not conflicts) or(same_dob and similarity>=0.70) or(id_match and similarity>=0.60)
    if not plausible:return None
    score=50*same_dob+30*id_match+15*contact+20*name_ok+5*full_reversed+similarity
    blocking=[c for c in conflicts if not(c=='birth_date_differs' and verified_date_correction)]
    if verified_date_correction and str(m.get('birth_date')or'').strip() and base.date(m.get('birth_date'))!=s['dob']:evidence.append('federation_birth_date_authorised')
    return {'member_id':m['id'],'strong':strong and not blocking,'evidence':evidence,'conflicts':conflicts,'score':round(score,4),'similarity':round(similarity,4)}

def compare_group(rows,members,indexed=None,authoritative_birth_date=False):
    identity=source_identity(rows)
    index,byid=indexed or build_index(members);ids=set()
    for key,values in [('dob',[identity['dob']]),('surname',[tokens(identity['last'])]),('person',identity['person']),('pass',identity['pass']),('js',identity['js']),('ahv_hash',identity['ahv_hash']),('email',identity['emails']),('phone',identity['phones'])]:
        for v in values:
            if v:ids.update(index[(key,v)])
    candidates=sorted((c for id in ids if(c:=candidate(identity,byid[id],authoritative_birth_date))),key=lambda c:(-c['score'],c['member_id']))
    strong=[c for c in candidates if c['strong']]
    if len(strong)>1:
        corroborated=[c for c in strong if any(x in c['evidence']for x in ['person_id_exact','pass_number_exact','js_number_exact','ahv_hash_exact'])]
        if len(corroborated)==1:strong=corroborated
    if len(strong)==1:
        return {'classification':'unique_supported_match','member_id':strong[0]['member_id'],'evidence':strong[0]['evidence'],'candidates':candidates[:5]}
    if len(strong)>1:return {'classification':'duplicate_dossiers','candidates':candidates[:5]}
    if candidates:return {'classification':'review_suggestion','candidates':candidates[:5]}
    return {'classification':'no_candidate','candidates':[]}

def main():
    WORK.mkdir(parents=True,exist_ok=True)
    data=json.loads((base.WORK/'private-members.json').read_bytes());members=data['members'];groups,hashes,_=base.read_sources()
    index={(k,line):row for rows in groups.values()for k,line,row in rows}
    previous=json.loads((base.WORK/'private-review.json').read_bytes())
    indexed=build_index(members)
    results=[];counts=collections.Counter();evidence=collections.Counter()
    for no,review in enumerate(previous,1):
        rows=review.get('source')or[(k,line,index[(k,line)])for k,line in review['source_rows']]
        match=compare_group(rows,members,indexed);match.update(case_number=no,previous_reason=review['reason'],source=rows,source_date=base.date(rows[0][2].get('Geburtsdatum')))
        results.append(match);counts[match['classification']]+=1
        if match['classification']=='unique_supported_match':evidence.update(match['evidence'])
    # Check identifier ownership and reverse collisions across all source groups,
    # including already imported source rows; never resolve these by score alone.
    owners=collections.defaultdict(set)
    for m in members:
        for f in ['sfv_person_id','pass_number','js_number']:
            if(v:=base.identifier(m.get(f))):owners[(f,v)].add(m['id'])
        if m.get('ahv_hash'):owners[('ahv',m['ahv_hash'])].add(m['id'])
    for result in results:
        if result['classification']!='unique_supported_match':continue
        s=source_identity(result['source']);target=result['member_id'];duplicates=[]
        for f,key in [('sfv_person_id','person'),('pass_number','pass'),('js_number','js'),('ahv','ahv_hash')]:
            if any(owners[(f,v)]-{target}for v in s[key]):duplicates.append(f)
        result['identifier_ownership_conflicts']=duplicates
        if duplicates:result['classification']='matched_with_duplicate_identifiers'
    all_sources_by_target=collections.defaultdict(list)
    for rows in groups.values():
        match=compare_group(rows,members,indexed)
        if match['classification']=='unique_supported_match':all_sources_by_target[match['member_id']].extend(rows)
    for result in results:
        if result['classification']!='unique_supported_match':continue
        conflicts=source_conflicts(all_sources_by_target[result['member_id']])
        result['cross_source_conflicts']=conflicts
        if conflicts:result['classification']='matched_with_source_conflicts'
    counts=collections.Counter(r['classification']for r in results)
    evidence=collections.Counter(e for r in results if r['classification']=='unique_supported_match'for e in r['evidence'])
    report={'source_sha256':hashes,'target':'prod','read_only':True,'results':results}
    (WORK/'private-deep-results.json').write_text(json.dumps(report,ensure_ascii=False),encoding='utf-8')
    byid={m['id']:m for m in members};canonical=collections.defaultdict(list)
    for result in results:
        if result['classification']=='unique_supported_match':
            m=byid[result['member_id']];dob=base.date(result['source'][0][2].get('Geburtsdatum'))
            canonical[(base.norm(m['first_name']),base.norm(m['last_name']),dob)].extend(result['source'])
    proposal,blocked,_,fields=base.reconcile(members,canonical,data.get('countries'))
    (WORK/'private-fill-proposal.json').write_text(json.dumps({'read_only':True,'source_sha256':hashes,'proposal':proposal,'blocked':blocked},ensure_ascii=False),encoding='utf-8')
    summary={'reviewed_source_cases':len(results),'classification':dict(counts),'supported_evidence':dict(evidence),'proposed_member_updates':len(proposal),'proposed_missing_fields':fields,'additional_validation_blocks':len(blocked),'production_writes':0,'personal_data_output':False}
    (WORK/'summary.json').write_text(json.dumps(summary,indent=2),encoding='utf-8');print(json.dumps(summary))

if __name__=='__main__':main()
