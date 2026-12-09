"""Sealed, root-only two-member merge; app-role DML and exact ledger pointer redirects.

No baseline changes, provider calls, cascade deletes or schema changes. Personal
plans and snapshots are encrypted root-private and never printed.
"""
import base64,hashlib,importlib.util,json,os,pathlib,re,shutil,socket,subprocess,sys,uuid
R=pathlib.Path('/root/clubunio-svs-production')
A=pathlib.Path('/home/runcloud/webapps/ClubUnioProd')
PHP='/RunCloud/Packages/php83rc/bin/php'
PAIRS={3909:4816,4771:4794}
IDS=sorted([*PAIRS,*PAIRS.values()])

def main():
    assert os.geteuid()==0 and socket.getfqdn()=='vps.clubunio.com'
    mode,folder=sys.argv[1:];assert mode in ['prepare','rehearse','apply']
    h=pathlib.Path(folder);assert h.is_relative_to(pathlib.Path('/root/clubunio-releases')) and not h.is_symlink()
    os.umask(0o077)
    runhome=h/(mode+'-'+uuid.uuid4().hex);runhome.mkdir(mode=0o700)
    def run(args,data=None,env=None):
        p=subprocess.run(args,input=data,capture_output=True,env=env)
        if p.returncode:
            (runhome/'error-private.log').write_bytes(p.stdout+p.stderr)
            raise RuntimeError('Member merge rejected; private diagnostic retained')
        return p.stdout
    def sql(db,q):
        assert db=='clubunio_prod' or db=='postgres' or re.fullmatch('clubunio_(?:svs_rehearsal|stage_svs_candidate)_[a-f0-9]{8}',db)
        return run(['runuser','-u','postgres','--','psql','-X','-qAt','-v','ON_ERROR_STOP=1','-d',db],q.encode()).decode().strip()
    def rows(db,q):return json.loads(sql(db,"select coalesce(json_agg(x),'[]')from("+q+")x"))
    def quoted(v):return "convert_from(decode('"+base64.b64encode(str(v).encode()).decode()+"','base64'),'UTF8')"
    def crypt(raw,path,decrypt=False):
        args=['openssl','enc','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:/root/clubunio-backups/master.key']
        if decrypt:return run(args+['-d','-in',str(path)])
        run(args+['-salt','-out',str(path)],raw)
        assert hashlib.sha256(raw).digest()==hashlib.sha256(crypt(None,path,True)).digest()
    def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
    def assert_sql(condition):return 'IF NOT ('+condition+") THEN RAISE EXCEPTION 'Merge precondition failed'; END IF;\n"
    idlist=','.join(map(str,IDS));oldlist=','.join(map(str,PAIRS))
    refs=rows('clubunio_prod',"select distinct c.relname as tab,a.attname as col from pg_constraint k join pg_class c on c.oid=k.conrelid join pg_attribute a on a.attrelid=c.oid and a.attnum=any(k.conkey) where k.contype='f' and k.confrelid='clubunio.members'::regclass and a.attname<>'tenant_id' order by 1,2")
    predicates={'members':'id in('+idlist+')'}
    for r in refs:
        assert re.fullmatch('[a-z_]+',r['tab']) and re.fullmatch('[a-z_]+',r['col'])
        part=r['col']+' in('+idlist+')';predicates[r['tab']]='('+predicates[r['tab']]+') OR '+part if r['tab']in predicates else part
    for tab,discriminator,values in [('object_changes','object_type',"'member','members'"),('notifications','object_type',"'member','members'"),('document_uploads','kind',"'member'"),('mobile_inbox','kind',"'member','members'"),('mobile_push_outbox','kind',"'member','members'")]:
        cols=rows('clubunio_prod',"select column_name from information_schema.columns where table_schema='clubunio' and table_name='"+tab+"'")
        if discriminator in [r['column_name']for r in cols]:predicates[tab]=discriminator+' in('+values+') AND object_id in('+idlist+')'
    # Pending provider work must not be silently rebound with stale encrypted payloads.
    assert rows('clubunio_prod',"select count(*) as n from clubunio.sync_work_items where tenant_id=12 and operation='member_contact' and object_id in("+oldlist+")")[0]['n']==0
    def fingerprint(db,tab,predicate):
        return sql(db,"select encode(sha256(convert_to(coalesce(jsonb_agg(to_jsonb(t) order by to_jsonb(t))::text,'[]'),'UTF8')),'hex')from clubunio."+tab+' t where '+predicate)
    if mode=='prepare':
        data={'pairs':PAIRS,'fingerprints':{t:fingerprint('clubunio_prod',t,'tenant_id=12 AND ('+p+')')for t,p in predicates.items()},'refs':refs,'predicates':predicates}
        crypt(json.dumps(data).encode(),h/'merge-plan.enc')
        print(json.dumps({'prepared':True,'pairs':2,'referencing_columns':len(refs),'protected_tables':len(predicates)}));return
    package=json.loads((h/'package.json').read_text())
    assert all(sha(h/n)==v for n,v in package['files'].items())
    if mode=='apply':
        ticket=os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET');assert ticket
        run(['/usr/bin/python3',str(R/'release-gate/prod-release-svs-gate.py'),'authorize','--ticket',ticket,'--command-json',json.dumps(['/usr/bin/python3',str(pathlib.Path(__file__).resolve()),mode,str(h)])])
    plan=json.loads(crypt(None,h/'merge-plan.enc',True));assert plan['pairs']=={str(k):v for k,v in PAIRS.items()} and plan['refs']==refs and plan['predicates']==predicates
    spec=importlib.util.spec_from_file_location('gate',R/'release-gate/prod-release-svs-gate.py');gate=importlib.util.module_from_spec(spec);spec.loader.exec_module(gate)
    assert sha(R/'release-gate/prod-release-svs-gate.py')==package['gate_sha256']
    assert json.loads((R/'runtime-files.json').read_text())==package['expected_runtime']
    assert all(sha(A/n)==v for n,v in package['expected_runtime'].items())
    # Native source package is additive and exact; a different concurrent deploy stops.
    source=json.loads((h/'source.json').read_text())
    assert all((sha(A/n)if(A/n).exists()else None)==v for n,v in source['before'].items())
    def signer(snapshots,bindings,redirects):
        raw=base64.b64encode(json.dumps({'snapshots':snapshots,'bindings':bindings,'redirects':redirects}).encode()).decode()
        text=r'''<?php require ROOT.'/vendor/autoload.php';$app=require ROOT.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();require ALIAS;
        $t=App\ClubUnio\Models\Tenant::findOrFail(12);$a=App\ClubUnio\Models\Account::findOrFail(106);
        abort_unless($a->active&&!$a->api_only&&$a->hasUnrestrictedBackofficeAccess($t),403);
        app(App\ClubUnio\Services\ModulePermissionService::class)->authorize($a,$t,'members','update');
        $d=json_decode(base64_decode(DATA),true,512,JSON_THROW_ON_ERROR);$o=[];
        foreach($d['snapshots']as$id=>$s){$aliases=[];foreach($d['bindings'][$id]as$b)$aliases[]=App\ClubUnio\Services\MemberMergeAliases::seal($b);
        $o[$id]=['cipher'=>Illuminate\Support\Facades\Crypt::encryptString(json_encode($s,JSON_THROW_ON_ERROR)),'aliases'=>$aliases];}
        $key=hash_hmac('sha256','svs-import-baseline-v1',app('encrypter')->getKey(),true);
        $hash=function($v)use($key){ksort($v);return hash_hmac('sha256',json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION),$key);};
        $redirects=[];foreach($d['redirects']as$r){abort_unless(hash_equals($r['state']['identity_hash'],$hash($r['before_identity'])),409);$r['new_hash']=$hash($r['after_identity']);$redirects[]=$r;}
        echo json_encode(['members'=>$o,'redirects'=>$redirects],JSON_THROW_ON_ERROR);'''
        text=text.replace('ROOT',json.dumps(str(A))).replace('ALIAS',json.dumps(str(h/'MemberMergeAliases.php'))).replace('DATA',json.dumps(raw))
        return json.loads(run([PHP],text.encode()))
    def native_qa(db):
        prefix='<?php $mergeQaRoot='+json.dumps(str(A))+';$mergeQaDatabase='+json.dumps(db)+';'
        if db!='clubunio_prod':
            config_php=b"<?php require '/root/clubunio-svs-production/code/tools/svs-lab-autoload.php';$a=require '/root/clubunio-svs-production/code/bootstrap/app.php';$a->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();echo json_encode(config('database.connections.clubunio'));"
            connection=json.loads(run([PHP],config_php));assert connection['username']=='userunio'
            prefix+='$mergeQaConnection=json_decode(base64_decode('+json.dumps(base64.b64encode(json.dumps(connection).encode()).decode())+'),true);'
            prefix+='$mergeQaSource=json_decode(base64_decode('+json.dumps(base64.b64encode(json.dumps([source['files']['app/ClubUnio/Services/MemberMergeAliases.php'],source['files']['app/ClubUnio/Services/BexioInvoiceImportService.php']]).encode()).decode())+'),true);'
        prefix+='?>\n'
        raw=run((['runuser','-u','clubunio-prod','--',PHP]if db=='clubunio_prod'else[PHP]),prefix.encode()+(h/'member-merge-native-qa.php').read_bytes())
        qa=json.loads(raw);assert qa['passed']and qa['outbound']==0;return qa
    def snapshot(db):
        return {t:rows(db,'select * from clubunio.'+t+' t where tenant_id=12 AND ('+p+') order by to_jsonb(t)')for t,p in predicates.items()}
    def merge(db):
        before=snapshot(db);members={r['id']:r for r in before['members']}
        assert all(i in members for i in IDS)
        ledger_before=rows(db,"select * from migration_control.svs_state where entity='members' and (target_pk->>'id')::bigint in("+idlist+") order by identity_hash")
        assert len(ledger_before)==4 and sorted(int(r['target_pk']['id']) for r in ledger_before)==IDS
        snapshots={};bindings={}
        for old,new in PAIRS.items():
            a,b=members[old],members[new];assert a['tenant_id']==b['tenant_id']==12 and all(a[f]==b[f]for f in ['first_name','last_name','birth_date'])
            snapshots[old]={'dependents':{t:[r for r in rr if any(r.get(ref['col'])==old for ref in refs if ref['tab']==t) or (t in ['object_changes','notifications','document_uploads','mobile_inbox','mobile_push_outbox'] and r.get('object_id')==old)] for t,rr in before.items() if t!='members'},'member':a,'migration':[r for r in before.get('representative_billing_migrations',[])if r['member_id']==old],'import_identities':[r for r in ledger_before if int(r['target_pk']['id'])==old]}
            imported=[r for r in before['bexio_invoice_imports']if r['member_id']==old]
            pairs={(r['connection_hash'],str(r['contact_id']).lstrip('0'),str(r['contact_number']).lstrip('0'))for r in imported}
            hashes={r['connection_hash']for r in imported};assert hashes
            for connection in hashes:
                for num in [a['legacy_id'],a['member_number']]:
                    if a['bexio_contact_id'] and num:pairs.add((connection,str(a['bexio_contact_id']),str(num)))
            bindings[old]=[{'tenant_id':12,'source_id':old,'target_id':new,'connection_hash':ch,'contact_id':contact,'contact_number':number}for ch,contact,number in sorted(pairs)]
        mapping=json.loads((R/'code/deploy/svs-import-mapping-v2.json').read_text());redirects=[]
        for table,contract in mapping.items():
            member_cols=[r['col']for r in refs if r['tab']==table]
            if not set(member_cols)&set(contract['identity']+contract['pk']):continue
            for row in before.get(table,[]):
                after_row=dict(row)
                for col in member_cols:
                    if after_row.get(col)in PAIRS:after_row[col]=PAIRS[after_row[col]]
                identity={k:row[k]for k in contract['identity']};new_identity={k:after_row[k]for k in contract['identity']}
                pk={k:row[k]for k in contract['pk']};new_pk={k:after_row[k]for k in contract['pk']}
                if identity==new_identity and pk==new_pk:continue
                states=rows(db,"select * from migration_control.svs_state where entity="+quoted(table)+" and target_pk="+quoted(json.dumps(pk))+'::jsonb')
                if not states:continue
                assert len(states)==1
                redirects.append({'state':states[0],'before_identity':identity,'after_identity':new_identity,'new_pk':new_pk})
        sealed=signer(snapshots,bindings,redirects);signed=sealed['members'];redirects=sealed['redirects']
        role='clubunio_prod_app'if db=='clubunio_prod'else'userunio'
        commands=['BEGIN;',"SET LOCAL lock_timeout='5s'; SET LOCAL statement_timeout='60s';",'SELECT pg_advisory_xact_lock(2026112201);','SELECT id FROM clubunio.tenants WHERE id=12 FOR UPDATE;']
        commands+=['LOCK TABLE '+','.join('clubunio.'+t for t in sorted(predicates))+',migration_control.svs_state IN SHARE ROW EXCLUSIVE MODE;','SELECT id FROM clubunio.accounts WHERE id=106 FOR SHARE;','SELECT account_id FROM clubunio.tenant_accounts WHERE tenant_id=12 AND account_id=106 FOR SHARE;','SET LOCAL ROLE '+role+';']
        body=assert_sql("current_database()="+quoted(db))+assert_sql('current_user='+quoted(role))
        body+=assert_sql("NOT EXISTS(select 1 from clubunio.sync_work_items where tenant_id=12 and state='running' and lease_until>now() and operation in('invoice_import','member_contact'))")
        body+=assert_sql("NOT EXISTS(select 1 from clubunio.bexio_invoice_import_runs where tenant_id=12 and state='running' and created_at>now()-interval '2 minutes')")
        body+=assert_sql("EXISTS(select 1 from clubunio.accounts a join clubunio.tenant_accounts t on t.account_id=a.id where a.id=106 and a.active and not a.api_only and t.tenant_id=12 and t.role in('admin','office'))")
        for t,p in predicates.items():
            q="(select encode(sha256(convert_to(coalesce(jsonb_agg(to_jsonb(t) order by to_jsonb(t))::text,'[]'),'UTF8')),'hex') from clubunio."+t+' t where tenant_id=12 AND ('+p+'))'
            body+=assert_sql(q+'='+quoted(plan['fingerprints'][t]))
        target_fills={}
        # Prevent duplicate family/event business identities; the actual pairs have none.
        for old,new in PAIRS.items():
            for t,key in [('family_members','family_id'),('team_participations','event_id')]:
                body+=assert_sql('NOT EXISTS(select 1 from clubunio.'+t+' a join clubunio.'+t+' b on a.'+key+'=b.'+key+' and a.tenant_id=b.tenant_id where a.member_id='+str(old)+' and b.member_id='+str(new)+')')
            # Detach source-only billing selection before moving its canonical representative.
            body+="UPDATE clubunio.members SET billing_recipient_mode='self',billing_representative_id=NULL WHERE tenant_id=12 AND id="+str(old)+';\n'
            body+="EXECUTE 'RESET ROLE';\n"
            body+='DELETE FROM clubunio.representative_billing_migrations WHERE tenant_id=12 AND member_id='+str(old)+';\n'
            body+="EXECUTE 'SET LOCAL ROLE "+role+"';\n"
            body+=assert_sql('current_user='+quoted(role))
            # Keep original player rows and legacy keys; overlapping active assignment becomes history.
            body+='UPDATE clubunio.team_players a SET active=false WHERE a.tenant_id=12 AND a.member_id='+str(old)+' AND a.active AND EXISTS(select 1 from clubunio.team_players b where b.tenant_id=12 AND b.member_id='+str(new)+' AND b.team_season_id=a.team_season_id AND b.active);\n'
            for r in refs:
                if r['tab']=='representative_billing_migrations':continue
                body+='UPDATE clubunio.'+r['tab']+' SET '+r['col']+'='+str(new)+' WHERE tenant_id=12 AND '+r['col']+'='+str(old)+';\n'
            for t,p in predicates.items():
                if t in ['object_changes','notifications','document_uploads','mobile_inbox','mobile_push_outbox']:
                    body+='UPDATE clubunio.'+t+' SET object_id='+str(new)+' WHERE tenant_id=12 AND object_id='+str(old)+' AND ('+p+');\n'
            body+='DELETE FROM clubunio.members WHERE tenant_id=12 AND id='+str(old)+';\n'
            fills={f:members[old][f]for f in ['email','street','house_number','postal_code','city','country_id','nationality_id','gender_id','phone_private','phone_business','mobile','website','pass_number','sfv_person_id','js_number','ahv_encrypted','legacy_photo','legacy_photo2']if members[old].get(f)not in[None,'']and members[new].get(f)in[None,'']}
            target_fills[new]=fills
            for f,v in fills.items():
                typ='bigint'if f.endswith('_id')and f!='sfv_person_id'else'text'
                body+='UPDATE clubunio.members SET '+f+'='+quoted(v)+'::'+typ+' WHERE tenant_id=12 AND id='+str(new)+';\n'
            after={'operation':'member_merge_20261203','source_id':old,'target_id':new,'bexio_aliases':signed[str(old)]['aliases'],'filled_fields':list(fills),'historical_snapshot_encrypted':True}
            body+='INSERT INTO clubunio.object_changes(tenant_id,actor_id,object_type,object_id,before_value,after_value)VALUES(12,106,\'members\','+str(new)+','+quoted(json.dumps({'merge_snapshot_encrypted':signed[str(old)]['cipher']}))+'::jsonb,'+quoted(json.dumps(after))+'::jsonb);\n'
            for r in refs:body+=assert_sql('NOT EXISTS(select 1 from clubunio.'+r['tab']+' where tenant_id=12 AND '+r['col']+'='+str(old)+')')
        commands+=['DO $merge$ BEGIN\n'+body+'END $merge$;','RESET ROLE;']
        # Explicit identity redirects only. All field baseline bytes and mapping versions stay exact.
        for old,new in PAIRS.items():commands+=['UPDATE migration_control.svs_state SET target_pk=jsonb_set(target_pk,\'{id}\',to_jsonb('+str(new)+'::bigint)) WHERE entity=\'members\' AND (target_pk->>\'id\')::bigint='+str(old)+';']
        for r in redirects:
            state=r['state'];table=state['entity'];oldhash=state['identity_hash']
            guard="EXISTS(select 1 from migration_control.svs_state t where t.entity="+quoted(table)+" and t.identity_hash="+quoted(oldhash)+" and to_jsonb(t)="+quoted(json.dumps(state))+'::jsonb)'
            commands+=['DO $guard$ BEGIN '+assert_sql(guard)+' END $guard$;']
            commands+=['UPDATE migration_control.svs_state SET identity_hash='+quoted(r['new_hash'])+',target_pk='+quoted(json.dumps(r['new_pk']))+'::jsonb WHERE entity='+quoted(table)+' AND identity_hash='+quoted(oldhash)+';']
        commands+=['COMMIT;']
        sql(db,'\n'.join(commands))
        ledger_after=rows(db,"select * from migration_control.svs_state where entity='members' and (target_pk->>'id')::bigint in("+idlist+") order by identity_hash")
        for old,new in zip(ledger_before,ledger_after):
            pk=dict(old['target_pk']);pk['id']=PAIRS.get(int(pk['id']),int(pk['id']));assert new==dict(old,target_pk=pk)
        for r in redirects:
            state=r['state'];got=rows(db,"select * from migration_control.svs_state where entity="+quoted(state['entity'])+" and identity_hash="+quoted(r['new_hash']))
            assert len(got)==1 and got[0]==dict(state,identity_hash=r['new_hash'],target_pk=r['new_pk'])
        after=snapshot(db)
        after_members={r['id']:r for r in after['members']}
        assert set(after_members)==set(PAIRS.values())
        for target,fills in target_fills.items():
            assert after_members[target]==dict(members[target],**fills),'Unexpected target dossier change'
        # Every dependent row keeps its ID and contents, except member reference and one roster history flag.
        moved={};inactive=0
        for t,oldrows in before.items():
            if t in ['members','object_changes','representative_billing_migrations']:continue
            actual=after[t];expected_rows=[]
            for old in oldrows:
                desired=dict(old)
                for ref in [r for r in refs if r['tab']==t]:
                    if desired.get(ref['col'])in PAIRS:desired[ref['col']]=PAIRS[desired[ref['col']]];moved[t]=moved.get(t,0)+1
                if t in ['notifications','document_uploads','mobile_inbox','mobile_push_outbox']and desired.get('object_id')in PAIRS:desired['object_id']=PAIRS[desired['object_id']]
                if t=='team_players'and old['member_id']in PAIRS and old['active']:
                    if any(x['member_id']==PAIRS[old['member_id']]and x['team_season_id']==old['team_season_id']and x['active']for x in oldrows):desired['active']=False;inactive+=1
                expected_rows.append(desired)
            assert sorted(json.dumps(r,sort_keys=True)for r in actual)==sorted(json.dumps(r,sort_keys=True)for r in expected_rows),'Unexpected dependent data change: '+t
        return {'merged_members':2,'moved_rows':moved,'overlapping_player_rows_retained_inactive':inactive,'ledger_member_redirects':2,'ledger_dependent_identity_redirects':len(redirects),'field_baselines_preserved':True,'filled_target_fields':{str(k):list(v)for k,v in target_fills.items()},'outbound':0}
    def verify(db):
        assert rows(db,'select count(*) as n from clubunio.members where tenant_id=12 and id in('+oldlist+')')[0]['n']==0
        assert rows(db,"select count(*) as n from clubunio.object_changes where tenant_id=12 and object_type='members' and after_value->>'operation'='member_merge_20261203' and object_id in("+','.join(map(str,PAIRS.values()))+')')[0]['n']==2
        assert rows(db,"select count(*) as n from migration_control.svs_state where entity='members' and (target_pk->>'id')::bigint in("+','.join(map(str,PAIRS.values()))+')')[0]['n']==4
        for r in refs:assert rows(db,'select count(*) as n from clubunio.'+r['tab']+' where tenant_id=12 and '+r['col']+' in('+oldlist+')')[0]['n']==0
    def untouched(db):
        tables=rows(db,"select tablename from pg_tables where schemaname='clubunio' order by tablename")
        queries=[]
        for t in tables:
            n=t['tablename'];assert re.fullmatch('[a-z_]+',n)
            pred='NOT (tenant_id=12 AND ('+predicates[n]+'))'if n in predicates else'true'
            queries.append("select '"+n+"' as tab,md5(coalesce(jsonb_agg(to_jsonb(t) order by to_jsonb(t))::text,'[]'))as hash from clubunio."+n+' t where '+pred)
        return {r['tab']:r['hash'] for r in rows(db,' UNION ALL '.join(queries))}
    target='clubunio_svs_rehearsal_'+uuid.uuid4().hex[:8];candidate='clubunio_stage_svs_candidate_'+uuid.uuid4().hex[:8];created=[]
    dump=run(['runuser','-u','postgres','--','pg_dump','-Fc','--no-owner','--lock-wait-timeout=10s','clubunio_prod']);crypt(dump,runhome/'before.dump.enc')
    try:
        for db in [target,candidate]:run(['runuser','-u','postgres','--','createdb','-O','userunio',db]);created.append(db);sql(db,'REVOKE ALL ON DATABASE '+db+' FROM PUBLIC')
        run(['runuser','-u','postgres','--','pg_restore','--exit-on-error','--role=userunio','--no-owner','--no-privileges','-d',target],dump)
        schema=gate.schema(target,runhome);before=untouched(target);result=merge(target);verify(target);result['copy_native_qa']=native_qa(target);after_untouched=untouched(target);diff=[t for t in before if before[t]!=after_untouched.get(t)];(runhome/'unrelated-diff.json').write_text(json.dumps(diff));assert not diff
        lab=runhome/'code';shutil.copytree(R/'code',lab,symlinks=True)
        env=os.environ.copy();env.pop('CLUBUNIO_SVS_PRODUCTION_PERMIT',None);env['CLUBUNIO_SVS_SNAPSHOT_DIR']=package['snapshot_dir'];snapshot_sha=gate.freshness(pathlib.Path(package['snapshot_dir']))
        def delta(name,args,label):
            out=run([PHP,str(lab/'tools'/name),*args],env=env);(runhome/(label+'.json')).write_bytes(out);return json.loads(out)
        delta('build-svs-import-candidate.php',[candidate,package['snapshot_dir'],snapshot_sha],'build')
        mapping=json.loads((lab/'deploy/svs-import-mapping-v2.json').read_text());native=gate.native_snapshot(target,mapping,runhome)
        d=delta('run-svs-delta-import.php',['--apply',candidate,target,snapshot_sha],'delta');repeat=delta('run-svs-delta-import.php',['--apply',candidate,target,snapshot_sha],'repeat')
        assert d['conflicts']==0 and repeat['conflicts']==repeat['inserted']==repeat['updated']==0
        gate.preserved(native,gate.native_snapshot(target,mapping,runhome));verify(target);assert gate.schema(target,runhome)==schema
        result.update(copy_verified=True,copy_delta_conflicts=0,copy_repeat_writes=0,unrelated_rows_preserved=True)
    finally:
        for db in reversed(created):run(['runuser','-u','postgres','--','dropdb',db])
    (runhome/'copy-proof.json').write_text(json.dumps(result,indent=2))
    if mode=='apply':
        backup=runhome/'source-before';backup.mkdir();installed=[]
        for n,v in source['files'].items():
            dest=A/n;assert (sha(dest)if dest.exists()else None)==source['before'][n]
            if dest.exists():p=backup/n;p.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(dest,p)
            raw=base64.b64decode(v);lint=runhome/'lint.php';lint.write_bytes(raw);run([PHP,'-l',str(lint)])
            temp=dest.with_name('.'+dest.name+'.merge-next')
            if dest.exists():shutil.copy2(dest,temp);st=dest.stat();os.chown(temp,st.st_uid,st.st_gid)
            temp.write_bytes(raw)
            if not dest.exists():temp.chmod(0o640);run(['setfacl','-m','u:clubunio-prod:r--,g:users-rc:---',str(temp)])
            os.replace(temp,dest);installed.append(n)
        run(['systemctl','reload','php83rc-fpm'])
        try:
            live=merge('clubunio_prod');verify('clubunio_prod');live['native_qa']=native_qa('clubunio_prod')
            run(['systemctl','reload','php83rc-fpm'])
            result.update(live=live,live_verified=True,encrypted_backup_verified=True)
        except BaseException:
            # Keep alias reader installed if DML committed; it is required for preserved identities.
            raise
    (h/('complete-'+mode+'.json')).write_text(json.dumps(result,indent=2));print(json.dumps(result))

if __name__=='__main__':main()
