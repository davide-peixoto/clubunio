"""Restore an existing approved permit only after a pre-DDL owner failure with no state change.

Never constructs a permit, changes a contract, deploys code, or imports live data.
Any schema/runtime/native-business drift keeps the importer disabled.
"""
import hashlib,json,os,pathlib,runpy,shutil,sys,fcntl,uuid
assert os.geteuid()==0 and len(sys.argv)==3
failed=pathlib.Path(sys.argv[1]);planpath=pathlib.Path(sys.argv[2])
root=pathlib.Path('/root/clubunio-svs-production');app=pathlib.Path('/home/runcloud/webapps/ClubUnioProd')
assert failed.resolve().is_relative_to(root/'release-checks') and not failed.is_symlink()
assert not(root/'live-enabled.json').exists()
lock=(root/'cycle.lock').open('a');fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
p=json.loads(planpath.read_text());assert sha(root/'release-gate/prod-release-svs-gate.py')==p['gate_sha256']
assert json.loads((failed/'failed.json').read_text())=={'status':'release_failed_import_disabled'}
proof=json.loads((failed/'proof.json').read_text());assert proof['status']=='passed' and proof['repeat_writes']==0 and not proof['runtime_baseline_mismatches']
assert proof['release_id']==failed.parent.name and not(failed/'activated.json').exists()
prior=failed/'live-enabled.failed.json';enabled=json.loads(prior.read_text())
assert enabled['release_sha256']==sha(root/'release-files.json')
approved=pathlib.Path(enabled['release_proof']);assert approved.resolve().is_relative_to(root/'release-checks')
activation=json.loads((approved.parent/'activated.json').read_text());assert activation['status']=='activated'
assert activation['proof_sha256']==sha(approved)
assert activation['contract_sha256']==sha(root/'code/deploy/svs-target-schema-v2.json')
for name,value in json.loads((root/'release-files.json').read_text()).items():assert sha(root/'code'/name)==value
for name,value in json.loads((root/'runtime-files.json').read_text()).items():assert sha(app/name)==value
payload=json.loads(pathlib.Path(p['commands'][0][3]).read_text())
for name,value in payload['before'].items():assert(sha(app/name)if(app/name).exists()else None)==value,'Owner source changed'
gate=runpy.run_path(str(root/'release-gate/prod-release-svs-gate.py'))
shape=gate['schema']('clubunio_prod',failed)
assert shape==json.loads((failed/'schema-before.json').read_text()),'Live DDL changed'
assert gate['digest'](shape)==json.loads(approved.read_text())['schema_sha256'],'Schema is not the previous activated contract'
mapping=json.loads((root/'code/deploy/svs-import-mapping-v2.json').read_text())
old_tables={c['table_name'] for c in shape['columns']}
planned=json.loads((failed/'schema-candidate.json').read_text())
added={c['table_name'] for c in planned['columns']}-old_tables
assert added=={'assistant_bexio_transfers'},'Recovery restricted to this pre-DDL additive release'
copied=json.loads((failed/'native-before.json').read_text())
assert all(copied[t]==hashlib.md5(b'').hexdigest() for t in added),'Planned copy table was not empty'
current=gate['native_snapshot']('clubunio_prod',mapping,failed)
changed=[k for k in current if current[k]!={k:v for k,v in copied.items()if k not in added}.get(k)]
# Independent scheduled planning can update status while a release is stopped.
# Such changes are retained. Rehearse the complete current live state against
# the existing approved schema before restoring its exact existing permit.
recovery=failed/('recovery-copy-'+uuid.uuid4().hex);recovery.mkdir(mode=0o700)
probe=dict(p,migration_sql=None,migration_live_sql=None,expected_schema_sha256=gate['digest'](shape),commands=[])
snapshot=pathlib.Path(p['snapshot_dir']);gate['freshness'](snapshot)
checked=gate['rehearse'](probe,snapshot,recovery)
assert checked['status']=='passed' and checked['repeat_writes']==0 and checked['merge']['conflicts']==0
assert gate['schema']('clubunio_prod',failed)==shape
for name,value in json.loads((root/'runtime-files.json').read_text()).items():assert sha(app/name)==value
# This is the exact already-approved file retained by the wrapper, not a new permit.
temporary=root/'live-enabled.recovery.tmp';assert not temporary.exists()
shutil.copy2(prior,temporary);assert sha(temporary)==sha(prior);os.replace(temporary,root/'live-enabled.json')
gate['baseline'](failed,verify_runtime=True)
result={'recovered_previous_approved_permit':True,'schema_and_runtime_unchanged':True,'current_native_business_state_preserved':True,'independent_changed_tables':changed,'recovery_native_checks':checked['native_checks'],'new_permit_created':False,'live_delta_writes':0,'previous_release':json.loads(approved.read_text())['release_id']}
(failed/'unchanged-recovery.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
