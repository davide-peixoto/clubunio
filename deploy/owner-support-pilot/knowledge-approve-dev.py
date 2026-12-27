"""First DEV installation preceded owner approval. Compare every field with the approved package before activation."""
import json
from pathlib import Path
import runpy
import subprocess
import uuid

home = Path(__file__).resolve().parent
source = runpy.run_path(str(home/'knowledge-seed.py'))
if source['sql']('dev').count("'published','svs-") != 6:
    raise ValueError("Not approved")
query = """BEGIN;
DO $check$ BEGIN
IF current_database() <> 'clubunio_dev' OR NOT EXISTS
 (SELECT FROM clubunio.tenants WHERE id=4 AND slug='sv-sissach' AND name='SV Sissach')
 THEN RAISE EXCEPTION 'Wrong DB'; END IF;
"""
for page in json.loads((home/'guides/guides.json').read_text(encoding='utf8')):
    lang = page['locale']
    aid = uuid.uuid5(uuid.NAMESPACE_URL, f"clubunio/svs/article/{lang}/{page['key']}")
    title,body,category = [page[k].replace("'","''") for k in ('title','body','category')]
    query += f"""UPDATE clubunio.club_knowledge_articles AS a SET state='published',updated_at=now()
FROM clubunio.club_knowledge_categories c WHERE c.id=a.category_id AND c.name='{category}'
AND a.tenant_id=4 AND a.id='{aid}' AND a.revision=1 AND a.locale='{lang}' AND a.state='pending'
AND a.title='{title}' AND a.body='{body}' AND a.release_ref='svs-20261226-{source['DIGEST']}';
IF NOT FOUND THEN RAISE EXCEPTION 'Unexpected version'; END IF;
"""
query += 'END $check$; COMMIT;'
subprocess.run(['ssh','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','root@vps.clubunio.com',
                'runuser -u postgres -- psql -X -v ON_ERROR_STOP=1 -d clubunio_dev'],input=query.encode(),check=True)
