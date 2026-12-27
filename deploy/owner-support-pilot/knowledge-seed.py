"""Emit the reviewed six-language-version package as SQL for the selected owner release."""
import hashlib
import json
from pathlib import Path
import sys
import uuid

TARGETS = {'dev':(4,'sv-sissach'), 'stage':(3,'sv-sissach-refresh'), 'prod':(12,'sv-sissach')}
DIGEST = 'e39e7e9e48936e33b26d60b5cb3364c66084f52e219d3b157c980b3a3cad7557'
# Explicit owner review, 26.12.2026. Only the exact package identified by DIGEST.
APPROVED = {'dev','stage','prod'}


def sql(env, *, rehearsal=False):
    tenant, slug = TARGETS[env]
    raw = Path(__file__).with_name('guides').joinpath('guides.json').read_bytes().replace(b'\r\n',b'\n')
    if hashlib.sha256(raw).hexdigest() != DIGEST:
        raise ValueError('Text changed, review again')
    items = json.loads(raw)
    state = 'published' if env in APPROVED or rehearsal else 'pending'
    result = [f"""DO $check$ BEGIN
    IF NOT EXISTS (SELECT FROM clubunio.tenants WHERE id={tenant} AND slug='{slug}' AND name='SV Sissach')
    THEN RAISE EXCEPTION 'SVS tenant mismatch'; END IF;
END $check$;"""]
    categories = set()
    for item in items:
        lang = item['locale']
        title, body, name = [item[k].replace("'","''") for k in ('title','body','category')]
        cid = uuid.uuid5(uuid.NAMESPACE_URL, f'clubunio/svs/category/{lang}/{name}')
        aid = uuid.uuid5(uuid.NAMESPACE_URL, f"clubunio/svs/article/{lang}/{item['key']}")
        if cid not in categories:
            result.append(f"INSERT INTO clubunio.club_knowledge_categories(id,tenant_id,locale,name) VALUES ('{cid}',{tenant},'{lang}','{name}');")
            categories.add(cid)
        result.append(f"""INSERT INTO clubunio.club_knowledge_articles
(id,revision,tenant_id,locale,category_id,title,body,state,release_ref)
VALUES ('{aid}',1,{tenant},'{lang}','{cid}','{title}','{body}','{state}','svs-20261226-{DIGEST}');""")
    return '\n'.join(result)


if __name__ == '__main__':
    sys.stdout.buffer.write(sql(sys.argv[1]).encode('utf-8'))
