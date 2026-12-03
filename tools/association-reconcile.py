"""Local-only federation reconciliation. Console contains aggregates, never personal values.

No fuzzy/name-only matches, no overwrites, no source status/role/guardian assumptions.
The private plan is deliberately not an executable SQL file.
"""
import collections, csv, datetime, hashlib, json, pathlib, re, unicodedata

WORK = pathlib.Path('storage/framework/testing/association-sync-20261202')
SOURCE = pathlib.Path(r'C:/Users/Administrator/.codex/visualizations/2026/12/01/01a23215-e9b6-73d0-95ef-b3a1a5470968/outputs/migration-review-20261202')
FILES = {'players':'20261202_spieler.csv','directory':'20261202_mitgliederverzeichnis.csv'}

def norm(value):
    return ' '.join(unicodedata.normalize('NFKC', str(value or '')).casefold().split())

def digits(value):
    return re.sub(r'[^0-9]', '', str(value or ''))

def date(value):
    if not value: return None
    for fmt in ('%Y-%m-%d','%d.%m.%Y','%d.%m.%Y %H:%M:%S','%d/%m/%Y'):
        try:
            d=datetime.datetime.strptime(str(value).strip()[:19],fmt).date()
            if datetime.date(1900,1,1)<=d<=datetime.date.today(): return d.isoformat()
        except ValueError: pass
    return None

def ahv(value):
    value=digits(value)
    if len(value)!=13 or not value.startswith('756'): return None
    return value if (sum(int(n)*(1 if i%2==0 else 3) for i,n in enumerate(value[:12]))+int(value[-1]))%10==0 else None

def identifier(value):
    v=str(value or '').strip()
    return v if re.fullmatch(r'[0-9]{1,30}',v) else None

def read_sources():
    groups=collections.defaultdict(list); hashes={}; totals={}
    for kind,name in FILES.items():
        p=SOURCE/name; hashes[name]=hashlib.sha256(p.read_bytes()).hexdigest()
        with p.open(encoding='cp1252',newline='') as f:
            rows=list(csv.reader(f,delimiter=';')); headers=rows.pop(0)
        totals[kind]=len(rows)
        for line,values in enumerate(rows,2):
            assert len(values)==len(headers)
            r=dict(zip(headers,values)); key=(norm(r['Vorname']),norm(r['Name']),date(r['Geburtsdatum']))
            groups[key].append((kind,line,r))
    return groups,hashes,totals

def reconcile(members,groups,countries=None):
    country_lookup=collections.defaultdict(set)
    for c in countries or []:
        for k in ['name','code','iso3']:
            if c.get(k):country_lookup[norm(c[k])].add(c['id'])
    byname=collections.defaultdict(list)
    for m in members:
        if not m.get('company'): byname[(norm(m['first_name']),norm(m['last_name']))].append(m)
    plan=[]; review=[]; stats=collections.Counter(); changes=collections.Counter(); matched_ids=set()
    for key,rows in groups.items():
        first,last,dob=key
        if not first or not last or not dob:
            stats['source_identity_incomplete']+=1; continue
        candidates=[]
        for m in byname[(first,last)]:
            md=date(m['birth_date'])
            if md==dob: candidates.append((m,'name_and_birth_date'))
            elif md is None:
                passes={identifier(r.get('Passnummer')) for _,_,r in rows}-{None}
                emails={norm(r.get('E-Mail Privat')) for _,_,r in rows}-{''}
                mobiles={digits(r.get('Tel. Mobil')) for _,_,r in rows}-{''}
                if (identifier(m.get('pass_number')) in passes or norm(m.get('email')) in emails or (len(digits(m.get('mobile')))>=9 and digits(m.get('mobile')) in mobiles)):
                    candidates.append((m,'name_and_independent_contact_or_pass'))
        if len(candidates)>1:
            passes={identifier(r.get('Passnummer')) for _,_,r in rows}-{None}
            people={identifier(r.get('PersonID')) for _,_,r in rows}-{None}
            js_numbers={identifier(r.get('J+S-Nummer')) for _,_,r in rows}-{None}
            ahv_hashes={hashlib.sha256(v.encode()).hexdigest() for _,_,r in rows if (v:=ahv(r.get('AHV-Nummer')))}
            corroborated=[(m,method) for m,method in candidates if identifier(m.get('pass_number')) in passes or identifier(m.get('sfv_person_id')) in people or identifier(m.get('js_number')) in js_numbers or m.get('ahv_hash') in ahv_hashes]
            if len(corroborated)==1:
                candidates=corroborated;stats['duplicate_resolved_by_existing_identifier']+=1
        if len(candidates)!=1:
            reason='ambiguous' if candidates else 'no_strong_match';stats[reason]+=1
            review.append({'source':rows,'reason':reason,'candidate_ids':[m['id'] for m,_ in candidates]});continue
        m,method=candidates[0]
        if m['id'] in matched_ids:
            stats['multiple_source_identities_for_member']+=1
            review.append({'source':rows,'reason':'multiple_source_identities_for_member','member_id':m['id']});continue
        mapped=collections.defaultdict(set); issues=[]
        for _,_,r in rows:
            for field,col in [('country_id','Land'),('nationality_id','Nationalität')]:
                choices=country_lookup.get(norm(r.get(col,'')),set())
                if len(choices)==1:mapped[field].add(next(iter(choices)))
            for field,col in [('sfv_person_id','PersonID'),('pass_number','Passnummer'),('js_number','J+S-Nummer')]:
                raw=r.get(col,'').strip()
                if raw:
                    value=identifier(raw)
                    if value: mapped[field].add(value)
                    else: issues.append(field+'_invalid')
            raw=r.get('AHV-Nummer','').strip()
            if raw:
                value=ahv(raw)
                if value:mapped['ahv'].add(value)
                else:issues.append('ahv_invalid')
            mapped['birth_date'].add(dob)
            for field,col in [('email','E-Mail Privat'),('mobile','Tel. Mobil'),('phone_private','Tel. Privat'),('phone_business','Tel. G. direkt'),('street','Strasse'),('postal_code','PLZ'),('city','Ort')]:
                v=r.get(col,'').strip()
                if v:mapped[field].add(v)
        patch={}; conflicts=[]
        for field,values in mapped.items():
            if len(values)!=1: conflicts.append(field+'_source_conflict');continue
            value=next(iter(values))
            if field=='ahv':
                if m.get('ahv_present'):
                    if m.get('ahv_hash')!=hashlib.sha256(value.encode()).hexdigest():conflicts.append('ahv_existing_conflict')
                else:patch[field]=value
            elif str(m.get(field) or '').strip():
                if field in ['sfv_person_id','pass_number','js_number'] and str(m[field]).strip()!=value:conflicts.append(field+'_existing_conflict')
            else:
                if field=='email' and not re.fullmatch(r'[^\s@]+@[^\s@]+\.[^\s@]+',value):issues.append('email_invalid');continue
                if field in ['street','postal_code','city']:
                    # A complete source street may already include a number; never duplicate it.
                    if field=='street' and m.get('house_number'):issues.append('street_existing_house_number');continue
                    # Do not combine a source address with a contradictory existing city/postcode/street.
                    incompatible=any(m.get(f) and mapped.get(f) and norm(m[f]) not in {norm(v) for v in mapped[f]} for f in ['street','postal_code','city'])
                    if incompatible:issues.append('address_inconsistent');continue
                patch[field]=value
        # Identity conflicts require human review before ANY data is applied.
        if conflicts:
            stats['identity_conflict']+=1;review.append({'member_id':m['id'],'source':rows,'reason':conflicts});continue
        matched_ids.add(m['id']);stats[method]+=1
        for issue in set(issues):stats[issue]+=1
        if patch:
            plan.append({'member_id':m['id'],'row_version':m['row_version'],'method':method,'source_rows':[(k,l) for k,l,_ in rows],'fill':patch})
            changes.update(patch.keys())
        else:stats['matched_without_changes']+=1
    # A target shared by more than one source identity is never automatically updated.
    duplicate_targets={r.get('member_id') for r in review if r.get('reason')=='multiple_source_identities_for_member'}
    plan=[r for r in plan if r['member_id'] not in duplicate_targets]
    # Identifiers may not be assigned to multiple target dossiers.
    owners=collections.defaultdict(set)
    for m in members:
        for f in ['sfv_person_id','pass_number','js_number']:
            if m.get(f):owners[(f,str(m[f]).strip())].add(m['id'])
        if m.get('ahv_hash'):owners[('ahv',m['ahv_hash'])].add(m['id'])
    for p in plan:
        for f,v in p['fill'].items():
            if f in ['sfv_person_id','pass_number','js_number','ahv']:owners[(f,hashlib.sha256(v.encode()).hexdigest() if f=='ahv' else v)].add(p['member_id'])
    safe=[]
    for p in plan:
        duplicates=[f for f,v in p['fill'].items() if f in ['sfv_person_id','pass_number','js_number','ahv'] and len(owners[(f,hashlib.sha256(v.encode()).hexdigest() if f=='ahv' else v)])>1]
        if duplicates:review.append({**p,'reason':'identifier_already_assigned','fields':duplicates});stats['identifier_already_assigned']+=1
        else:safe.append(p)
    changes=collections.Counter(f for p in safe for f in p['fill'])
    return safe,review,dict(stats),dict(changes)

def main():
    data=json.loads((WORK/'private-members.json').read_bytes());assert data['target']=='prod' and data['tenant_id']==12
    groups,hashes,totals=read_sources();plan,review,stats,changes=reconcile(data['members'],groups,data.get('countries'))
    result={'target':'prod','tenant_id':12,'source_sha256':hashes,'plan':plan}
    (WORK/'private-plan.json').write_text(json.dumps(result,ensure_ascii=False),encoding='utf-8')
    (WORK/'private-review.json').write_text(json.dumps(review,ensure_ascii=False),encoding='utf-8')
    summary={'source_rows':totals,'source_identities':len(groups),'members_with_missing_fields_to_fill':len(plan),'fields':changes,'results':stats,'review_groups':len(review),'personal_data_output':False}
    (WORK/'summary.json').write_text(json.dumps(summary,indent=2),encoding='utf-8');print(json.dumps(summary))

if __name__=='__main__':main()
