#!/usr/bin/env python3
"""Prepare a reviewable static website package from the exact live baseline."""
import hashlib
import html
import json
from pathlib import Path
import re
import sys
import uuid

HOME=Path(__file__).resolve().parent
WEB=Path('/home/runcloud/webapps/unio')
files=HOME/'files';files.mkdir(exist_ok=True)
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
baseline={};output={}

def add(name,content):
    source=WEB/name;baseline[name]=sha(source)if source.exists()else None
    dest=files/name;dest.parent.mkdir(parents=True,exist_ok=True);dest.write_bytes(content);output[name]=sha(dest)

old=(WEB/'inquiry.php').read_text()
required=re.search(r'const CAPTCHA_REQUIRED = (true|false);',old).group(1)
sitekey=re.search(r"const CAPTCHA_SITE_KEY = '([a-zA-Z0-9_-]*)';",old).group(1)
handler=(HOME/'clubunio-static-inquiry.php').read_text().replace('const CAPTCHA_REQUIRED = false;',f'const CAPTCHA_REQUIRED = {required};')
handler=handler.replace("const CAPTCHA_SITE_KEY = '';",f"const CAPTCHA_SITE_KEY = '{sitekey}';")
add('inquiry.php',handler.encode());add('website-crm.php',(HOME/'WebsiteCrmOutbox.php').read_bytes())
add('js/clubunio-website-crm.js',(HOME/'clubunio-website-crm.js').read_bytes())
for name in ['index.html','de/index.html','en/index.html']:
    text=(WEB/name).read_text();assert '/inquiry.php'in text
    text=text.replace('maxlength="254"','maxlength="140"')
    assert 'clubunio-website-crm.js'not in text
    text=text.replace('</head>','<script defer src="/js/clubunio-website-crm.js?v=1"></script>\n</head>')
    add(name,text.encode())
privacy=json.loads((HOME/'privacy-copy.json').read_text())
for language in ['de','en']:
    name=language+'/privacy/index.html';text=(WEB/name).read_text()
    old,new=privacy[language]['old'],privacy[language]['new']
    assert html.escape(old)in text or old in text
    text=text.replace(html.escape(old),html.escape(new))if html.escape(old)in text else text.replace(old,html.escape(new))
    add(name,text.encode())
(HOME/'website-manifest.json').write_text(json.dumps({'baseline':baseline,'files':output,'captcha_unchanged':True},indent=2))
plan=json.loads(Path('/root/clubunio-releases/erpnext-login-label-20261203/plan.json').read_text())
plan.update(release_id=uuid.uuid4().hex,source_commit=sys.argv[1])
names=['activate.py','configure.py','intake.py','copy.json','worker.py','backup.py','copy-proof.json','website-manifest.json','WebsiteCrmOutbox.php','clubunio-static-inquiry.php','test-copy.py','test-native.py']
plan['artifacts']={str(HOME/n):sha(HOME/n)for n in names}
plan['artifacts'].update({str(files/n):digest for n,digest in output.items()})
plan['commands']=[['/usr/bin/python3',str(HOME/'activate.py')]]
(HOME/'plan.json').write_text(json.dumps(plan,indent=2));print(json.dumps({'release_id':plan['release_id'],'website_files':len(output)}))
