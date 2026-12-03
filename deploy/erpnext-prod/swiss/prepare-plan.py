#!/usr/bin/env python3
"""Seal already tested private artifacts; does not deploy or change databases."""
import hashlib
import json
from pathlib import Path
import subprocess
import sys
import uuid

home=Path(__file__).resolve().parent
before={p['name'].lower():p['version']for p in json.loads((home/'packages-before.json').read_text())}
after={p['name'].lower():p['version']for p in json.loads((home/'packages-after.json').read_text())}
assert all(after.get(k)==v for k,v in before.items()),'Existing Python dependency changed'
added={k:v for k,v in after.items()if k not in before}
assert added=={'chqr':'1.2.5','pypdf4':'1.27.0','segno':'1.6.6','swiss_accounting_software':'0.0.6'}
(home/'dependencies.json').write_text(json.dumps({'existing_packages_unchanged':len(before),'added':added},indent=2))
proof=json.loads((home/'copy-proof.json').read_text());assert proof['repeat_migration']=='pass'
plan=json.loads(Path('/root/clubunio-releases/erpnext-sso-20261203/plan.json').read_text())
plan['release_id']=uuid.uuid4().hex;plan['source_commit']=sys.argv[1]
plan['artifacts']={}
for name in ['activate.py','validate.py','test-copy.py','check-sso.py','check-http.py','verify-restore.py','copy-proof.json','dependencies.json',
             'Dockerfile','patch.py','upstream.json','de.json','ui-strings.json','UPSTREAM-LICENSE']:
    p=home/name;plan['artifacts'][str(p)]=hashlib.sha256(p.read_bytes()).hexdigest()
plan['commands']=[['/usr/bin/python3',str(home/'activate.py')]]
(home/'plan.json').write_text(json.dumps(plan,indent=2));print(json.dumps({'release_id':plan['release_id'],'dependencies':added}))
