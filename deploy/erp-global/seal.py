import json,uuid,hashlib,sys,re,os
from pathlib import Path
os.umask(0o077)
root=Path.cwd()
assert __debug__ and root.parent==Path('/root/clubunio-releases') and root.name.startswith('erp-global-prod-')
assert re.fullmatch('[a-f0-9]{40}',sys.argv[1])
old=root.parent/'erp-owner-link-prod-20261227-1'/'plan.json'
assert hashlib.sha256(old.read_bytes()).hexdigest()=='a49b31fb72054693a912cfe25f0d29338a4ad6bec32ab79fedf5beaa6cb5a8cc'
plan=json.loads(old.read_text())
plan.update(release_id=uuid.uuid4().hex,source_commit=sys.argv[1],migration_sql=str(root/'copy.sql'),migration_live_sql=str(root/'live.sql'))
(root/'copy.sql').write_text((root/'live.sql').read_text().replace('clubunio_prod','__CLUBUNIO_REHEARSAL_DATABASE__'))
plan['commands']=[['/usr/bin/python3',str(root/name),*args] for name,args in [('install.py',[]),('banner.py',['prod']),('owner.py',['install'])]]
plan['artifacts']={str(p):hashlib.sha256(p.read_bytes()).hexdigest() for p in root.iterdir() if p.is_file() and p.name!='plan.json'}
(root/'plan.json').write_text(json.dumps(plan,indent=2))
print(plan['release_id'])
