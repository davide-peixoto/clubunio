"""Root-only data promotion: mandatory gate ticket, fresh-copy application and delta preservation."""
import base64,hashlib,importlib.util,json,os,pathlib,re,shutil,socket,subprocess,sys,time,uuid
ROOT=pathlib.Path('/root/clubunio-svs-production')
APP=pathlib.Path('/home/runcloud/webapps/ClubUnioProd')
PHP='/RunCloud/Packages/php83rc/bin/php'
GATE=ROOT/'release-gate/prod-release-svs-gate.py'

def main():
    assert os.geteuid()==0 and socket.getfqdn()=='vps.clubunio.com' and len(sys.argv)==3
    mode,package_name=sys.argv[1:];assert mode in ['rehearse','apply'];os.umask(0o077)
    package_path=pathlib.Path(package_name);home=package_path.parent
    assert home.is_relative_to(pathlib.Path('/root/clubunio-releases')) and not package_path.is_symlink()
    package=json.loads(package_path.read_text())
    for name,pin in package['files'].items():assert hashlib.sha256((home/name).read_bytes()).hexdigest()==pin
    if mode=='apply':
        ticket=os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET');assert ticket,'Tested gate ticket required'
        subprocess.run(['/usr/bin/python3',str(GATE),'authorize','--ticket',ticket,'--command-json',json.dumps(['/usr/bin/python3',str(pathlib.Path(__file__).resolve()),*sys.argv[1:]])],check=True,capture_output=True)
    runhome=home/(mode+'-'+uuid.uuid4().hex);runhome.mkdir(mode=0o700)
    def run(args,data=None,env=None):
        r=subprocess.run(args,input=data,capture_output=True,env=env)
        if r.returncode:
            (runhome/'private-error.log').write_bytes(r.stdout+r.stderr);raise RuntimeError('Authorised data promotion rejected; private diagnostic retained')
        return r.stdout
    def sql(db,text):
        assert db in ['postgres','clubunio_prod']or re.fullmatch(r'clubunio_(?:svs_rehearsal|stage_svs_candidate)_[a-f0-9]{8}',db)
        return run(['runuser','-u','postgres','--','psql','-X','-qAt','-v','ON_ERROR_STOP=1','-d',db],text.encode()).decode().strip()
    key='/root/clubunio-backups/master.key'
    def decrypt(path):return run(['openssl','enc','-d','-aes-256-cbc','-pbkdf2','-iter','200000','-pass','file:'+key,'-in',str(path)])
    def encrypt(path,data):
        run(['openssl','enc','-aes-256-cbc','-salt','-pbkdf2','-iter','200000','-pass','file:'+key,'-out',str(path)],data)
        assert hashlib.sha256(decrypt(path)).digest()==hashlib.sha256(data).digest()
    raw=decrypt(home/'data-plan.json.enc');plan=json.loads(raw)
    assert plan['target']=='prod'and plan['tenant_id']==12
    ids=sorted(r['member_id']for r in plan['plan']);assert len(ids)==len(set(ids))and all(isinstance(i,int)and i>0 for i in ids)
    read_connection=b"<?php require '/root/clubunio-svs-production/code/tools/svs-lab-autoload.php';$app=require '/root/clubunio-svs-production/code/bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();echo json_encode(config('database.connections.clubunio'),JSON_THROW_ON_ERROR);"
    copy_connection=json.loads(run([PHP],read_connection));assert copy_connection['username']=='userunio'
    def apply(db,verify=False):
        prefix="<?php $associationTarget="+json.dumps(db)+";$associationVerifyOnly="+('true'if verify else'false')+";$associationPlan=json_decode(base64_decode('"+base64.b64encode(raw).decode()+"'),true,512,JSON_THROW_ON_ERROR);?>\n"
        if db!='clubunio_prod':prefix+="<?php $associationCopyConnection=json_decode(base64_decode('"+base64.b64encode(json.dumps(copy_connection).encode()).decode()+"'),true,512,JSON_THROW_ON_ERROR);?>\n"
        result=run((['runuser','-u','clubunio-prod','--',PHP]if db=='clubunio_prod'else[PHP]),prefix.encode()+(home/'association-authorised-import-20261203.php').read_bytes())
        return json.loads(result)
    spec=importlib.util.spec_from_file_location('gate',GATE);gate=importlib.util.module_from_spec(spec);spec.loader.exec_module(gate)
    assert hashlib.sha256(GATE.read_bytes()).hexdigest()==package['gate_sha256']
    expected=json.loads((ROOT/'runtime-files.json').read_text());assert expected==package['expected_runtime']
    assert all(hashlib.sha256((APP/k).read_bytes()).hexdigest()==v for k,v in expected.items())
    target='clubunio_svs_rehearsal_'+uuid.uuid4().hex[:8];source='clubunio_stage_svs_candidate_'+uuid.uuid4().hex[:8];created=[]
    live_schema=gate.schema('clubunio_prod',runhome)
    dump=run(['runuser','-u','postgres','--','pg_dump','-Fc','--no-owner','--lock-wait-timeout=10s','clubunio_prod'])
    encrypt(runhome/'prod-before.dump.enc',dump)
    def fingerprints(db,exclude=()):
        tables=json.loads(sql(db,"select coalesce(json_agg(tablename order by tablename),'[]')from pg_tables where schemaname='clubunio'"))
        result={}
        for t in tables:
            if t in exclude:continue
            assert re.fullmatch('[a-z_]+',t)
            result[t]=sql(db,'select md5(coalesce(string_agg(to_jsonb(t)::text,\'\' order by to_jsonb(t)::text),\'\'))from clubunio."'+t+'" t')
        return result
    try:
        for db in [target,source]:
            assert sql('postgres',"select count(*)from pg_database where datname='"+db+"'")=='0'
            run(['runuser','-u','postgres','--','createdb','-O','userunio',db]);created.append(db);sql(db,'REVOKE ALL ON DATABASE '+db+' FROM PUBLIC')
        run(['runuser','-u','postgres','--','pg_restore','--exit-on-error','--role=userunio','--no-owner','--no-privileges','-d',target],dump)
        assert gate.schema(target,runhome)==live_schema
        before=fingerprints(target,exclude=['members','object_changes'])
        nonselected='select md5(coalesce(string_agg(to_jsonb(t)::text,\'\' order by to_jsonb(t)::text),\'\'))from clubunio.members t where tenant_id<>12 or id not in('+','.join(map(str,ids))+')'
        unaffected=sql(target,nonselected)
        first=apply(target);assert first['changed_members']==len(ids)and first['outbound_work']==0
        repeat=apply(target,verify=True);assert repeat['changed_members']==0 and repeat['already_applied']==len(ids)
        assert first['filled_fields']==package['expected_fill']and first['replaced_fields']==package['expected_replace']
        assert fingerprints(target,exclude=['members','object_changes'])==before and sql(target,nonselected)==unaffected
        lab=runhome/'code';shutil.copytree(ROOT/'code',lab,symlinks=True)
        env=os.environ.copy();env['CLUBUNIO_SVS_SNAPSHOT_DIR']=package['snapshot_dir'];env.pop('CLUBUNIO_SVS_PRODUCTION_PERMIT',None)
        snapshot_sha=gate.freshness(pathlib.Path(package['snapshot_dir']))
        def delta(name,args,label):
            rawresult=run([PHP,str(lab/'tools'/name),*args],env=env);(runhome/(label+'.json')).write_bytes(rawresult);return json.loads(rawresult)
        delta('build-svs-import-candidate.php',[source,package['snapshot_dir'],snapshot_sha],'build')
        mapping=json.loads((lab/'deploy/svs-import-mapping-v2.json').read_text());after_data=gate.native_snapshot(target,mapping,runhome)
        merged=delta('run-svs-delta-import.php',['--apply',source,target,snapshot_sha],'merge-after-data')
        repeated=delta('run-svs-delta-import.php',['--apply',source,target,snapshot_sha],'repeat-after-data')
        assert merged['conflicts']==0 and repeated['conflicts']==repeated['inserted']==repeated['updated']==0
        gate.preserved(after_data,gate.native_snapshot(target,mapping,runhome))
        desired=apply(target,verify=True);assert desired['changed_members']==0 and desired['already_applied']==len(ids)
        assert gate.schema(target,runhome)==live_schema
        proof={'copy_changed_members':first['changed_members'],'filled_fields':first['filled_fields'],'replaced_fields':first['replaced_fields'],'repeat_data_writes':0,'delta_after_data':{k:merged[k]for k in ['inserted','updated','conflicts']},'repeat_delta_writes':0,'other_tables_preserved':len(before),'unselected_members_preserved':True,'schema_unchanged':True}
    finally:
        for db in reversed(created):run(['runuser','-u','postgres','--','dropdb',db])
    (runhome/'rehearsed.json').write_text(json.dumps(proof,indent=2))
    if mode=='apply':
        assert gate.schema('clubunio_prod',runhome)==live_schema
        current=sql('clubunio_prod','select json_agg(t order by id)from clubunio.members t where tenant_id=12 and id in('+','.join(map(str,ids))+')').encode()
        encrypt(runhome/'members-before.json.enc',current)
        result=apply('clubunio_prod');assert result['changed_members']==len(ids)
        verify=apply('clubunio_prod',verify=True);assert verify['changed_members']==0 and verify['already_applied']==len(ids)
        assert gate.schema('clubunio_prod',runhome)==live_schema
        proof.update(target='prod',applied=result,live_repeat_writes=0,encrypted_before_image_verified=True)
    proof['private_evidence']=str(runhome);(home/('complete-'+mode+'.json')).write_text(json.dumps(proof,indent=2));print(json.dumps(proof))

if __name__=='__main__':main()
