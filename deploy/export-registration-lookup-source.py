"""Export only public lookup identities from an existing ClubUnio snapshot."""
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys

assert os.geteuid() == 0
directory = Path(sys.argv[1])
assert directory.is_absolute() and directory.is_relative_to('/root') and not directory.exists()
os.umask(0o077)
directory.mkdir(mode=0o700)
catalogs = {}
for table in ['countries', 'genders', 'billing_recipients']:
    columns = 'id,code,iso3' if table == 'countries' else 'id,code'
    sql = f"BEGIN READ ONLY; SELECT json_agg(r) FROM (SELECT {columns} FROM clubunio.{table} WHERE tenant_id=1 ORDER BY id) r; ROLLBACK;"
    result = subprocess.run(['runuser', '-u', 'postgres', '--', 'psql', '-X', '-Atq', '-v', 'ON_ERROR_STOP=1',
                             '-d', 'clubunio_stage_refresh_20261110'], input=sql, text=True, capture_output=True, check=True)
    catalogs[table] = json.loads(result.stdout)
assert len(catalogs['countries']) == 250 and len(catalogs['genders']) == 3
source = {'database': 'clubunio_stage_refresh_20261110', 'tenant_id': 1, 'catalogs': catalogs}
data = (json.dumps(source, ensure_ascii=False, indent=2) + '\n').encode()
(directory/'source.json').write_bytes(data)
print(json.dumps({'source_sha256': hashlib.sha256(data).hexdigest(), 'catalog_counts': {key: len(value) for key, value in catalogs.items()}}))
