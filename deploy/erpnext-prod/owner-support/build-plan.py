#!/usr/bin/env python3
"""Build private release plan from the currently approved protected runtime."""
import hashlib,json,os,re,sys,uuid
from pathlib import Path

home=Path(__file__).resolve().parent
commit=sys.argv[1];assert re.fullmatch('[a-f0-9]{40}',commit)
root=Path('/root/clubunio-svs-production')
files=['apply.py','configure.py','translations.json','test-copy.py','test-native.py','native-app-qa.php','rehearse.py','payload.json','migration-live.sql','migration-copy.sql','copy-proof.json','app-copy-proof.json','build-plan.py']
plan={'version':2,'release_id':uuid.uuid4().hex,'source_commit':commit,
 'gate_sha256':hashlib.sha256((root/'release-gate/prod-release-svs-gate.py').read_bytes()).hexdigest(),
 'target':'clubunio_prod',
 'artifacts':{str(home/n):hashlib.sha256((home/n).read_bytes()).hexdigest()for n in files},
 'migration_sql':str(home/'migration-copy.sql'),'migration_live_sql':str(home/'migration-live.sql'),
 'expected_runtime':json.loads((root/'native-release-state.json').read_text())['runtime'],
 'commands':[['/usr/bin/python3',str(home/'apply.py')]]}
os.umask(0o077);(home/'plan.json').write_text(json.dumps(plan,indent=2))
print(json.dumps({'release_id':plan['release_id'],'artifacts':len(files)}))
