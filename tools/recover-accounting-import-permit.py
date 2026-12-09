"""Restore only the identical old import permit after proven pre-DDL rollback.

No new contract, runtime pin, token restoration or live data import is allowed.
"""
import argparse,fcntl,hashlib,importlib.util,json,os,shutil,uuid
from pathlib import Path

ROOT=Path('/root/clubunio-svs-production')
APP=Path('/home/runcloud/webapps/ClubUnioProd')
HOME=Path('/root/clubunio-releases/accounting-platform-prod-20261207')
def sha(path):return hashlib.sha256(path.read_bytes()).hexdigest()
def main():
 assert os.geteuid()==0;os.umask(0o077)
 p=argparse.ArgumentParser(description=__doc__);p.add_argument('--failed',type=Path,required=True);a=p.parse_args()
 failed=a.failed.resolve();assert failed.is_relative_to(ROOT/'release-checks') and not a.failed.is_symlink()
 assert json.loads((failed/'failed.json').read_text())['status']=='release_failed_import_disabled'
 assert json.loads((HOME/'rolled-back.json').read_text())['source_restored'] is True
 assert not (HOME/'installed.json').exists()
 with (ROOT/'cycle.lock').open('a') as lock:
  fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
  assert not (ROOT/'live-enabled.json').exists()
  previous=failed/'live-enabled.failed.json';permit=json.loads(previous.read_text())
  assert permit['release_sha256']==sha(ROOT/'release-files.json')
  release=json.loads((ROOT/'release-files.json').read_text())
  assert all(sha(ROOT/'code'/n)==h for n,h in release.items())
  runtime=json.loads((ROOT/'runtime-files.json').read_text())
  assert all(sha(APP/n)==h for n,h in runtime.items())
  baseline=json.loads((HOME/'before.json').read_text())
  for name,info in baseline.items():
   path=APP/name;assert not path.is_symlink()
   assert (sha(path) if path.is_file() else None)==(info['sha256'] if info else None),'Rollback source changed: '+name
  spec=importlib.util.spec_from_file_location('installed_reviewed_gate',ROOT/'release-gate/prod-release-svs-gate.py')
  gate=importlib.util.module_from_spec(spec);spec.loader.exec_module(gate)
  home=HOME/('permit-recovery-'+uuid.uuid4().hex);home.mkdir(mode=0o700)
  before=json.loads((failed/'schema-before.json').read_text())
  assert gate.schema('clubunio_prod',home)==before
  assert gate.contract(before)==json.loads((ROOT/'code'/gate.CONTRACT).read_text())
  plan=json.loads((HOME/'plan.json').read_text())
  assert plan['release_id']==failed.parent.name
  assert json.loads((failed/'proof.json').read_text())['source_commit']==plan['source_commit']
  assert not plan.get('importer_overrides'),'Recovery must use the unchanged frozen importer'
  assert runtime==plan['expected_runtime']
  plan.update(migration_sql=None,migration_live_sql=None,commands=[],importer_overrides={},expected_schema_sha256=gate.digest(before))
  snapshot=gate.private(plan['snapshot_dir']);gate.freshness(snapshot)
  proof=gate.rehearse(plan,snapshot,home,inspect=False)
  assert proof['status']=='passed' and proof['repeat_writes']==0 and proof['live_writes'] is False
  assert gate.schema('clubunio_prod',home)==before
  assert all(sha(APP/n)==h for n,h in runtime.items())
  for name,info in baseline.items():
   path=APP/name
   assert not path.is_symlink()
   assert (sha(path) if path.is_file() else None)==(info['sha256'] if info else None),'Source changed during recovery: '+name
  assert all(sha(ROOT/'code'/n)==h for n,h in release.items())
  assert permit['release_sha256']==sha(ROOT/'release-files.json') and not (ROOT/'live-enabled.json').exists()
  shutil.copy2(previous,ROOT/'live-enabled.json')
  assert sha(ROOT/'live-enabled.json')==sha(previous)
  result={'ok':True,'restored_identical_previous_permit':True,'schema_unchanged':True,'runtime_unchanged':True,'canonical_tokens_restored':False,'live_data_writes':False,'native_checks':proof['native_checks'],'repeat_writes':0,'private_proof':str(home/'proof.json')}
  (home/'proof.json').write_text(json.dumps(result,indent=2));(HOME/'permit-recovery.json').write_text(json.dumps(result,indent=2));print(json.dumps(result))
if __name__=='__main__':main()
