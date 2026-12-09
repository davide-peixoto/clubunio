"""Explain reviewed application scopes on the isolated, empty QA schema only."""
import hashlib
import json
import os
from pathlib import Path
import socket
import subprocess
import sys


DATABASE = 'clubunio_requirements_qa_20261130'
VALUES = [-900001, -900002, True, False, None, '2026-11-30', 'approved',
          'parent', 'profile', 'person', 'organisation', 'member', 'office',
          'canonical_representative_login', 'verified_parent_login']


def pg(sql):
    result = subprocess.run(['runuser', '-u', 'postgres', '--', 'psql', '-X', '-qAt',
                             '-v', 'ON_ERROR_STOP=1', '-d', DATABASE],
                            input=sql.encode(), capture_output=True, timeout=20)
    if result.returncode:
        raise RuntimeError('Isolated QA query failed: '+result.stderr.decode(errors='replace')[-1200:])
    return result.stdout.decode().strip()


def literal(value):
    assert any(type(value) is type(v) and value == v for v in VALUES)
    if value is None:
        return 'NULL'
    if isinstance(value, bool):
        return 'TRUE' if value else 'FALSE'
    if isinstance(value, int):
        return str(value)
    return "'"+value.replace("'", "''")+"'"


def main():
    assert os.geteuid() == 0 and socket.getfqdn() == 'vps.clubunio.com'
    assert len(sys.argv) == 2
    artifact = Path(sys.argv[1]).resolve(strict=True)
    assert str(artifact).startswith('/root/') and artifact.is_file()
    assert artifact.stat().st_uid == 0 and not artifact.stat().st_mode & 0o022
    content = artifact.read_bytes()
    data = json.loads(content.decode('utf-8-sig'))
    assert data['offline'] is True and data['pdo_created'] is False
    assert data['database_execution_attempts'] == 0 and data['driver'] == 'pgsql'
    assert data['native_qa_database'] == DATABASE and data['tenant_ids'] == [-900001]
    assert data['account_id'] == -900002 and data['query_count'] == len(data['queries']) == 36
    assert pg("SELECT current_database()||':'||current_user") == DATABASE+':postgres'
    assert pg('SELECT count(*) FROM clubunio.tenants') == '0'
    assert pg("SELECT count(*) FROM clubunio.migrations WHERE migration LIKE '2026_11_30_020%'") == '6'
    checked = []
    for query in data['queries']:
        source = query['sql']
        assert source.startswith('select ') and ';' not in source
        assert source.count('?') == len(query['bindings'])
        parts = source.split('?')
        sql = parts[0]+''.join(literal(v)+tail for v, tail in zip(query['bindings'], parts[1:]))
        sql = sql.replace('clubora.', 'clubunio.').replace('"clubora".', '"clubunio".')
        result = pg("BEGIN READ ONLY; SET LOCAL statement_timeout='10s'; "
                    "SET LOCAL search_path=pg_catalog,clubunio; EXPLAIN (FORMAT JSON, COSTS FALSE) "+sql+'; ROLLBACK;')
        assert isinstance(json.loads(result), list)
        checked.append(query['name'])
    evidence = {'database': DATABASE, 'scope_explains': len(checked), 'passed': True,
                'synthetic_constants_only': True, 'source_sha256': hashlib.sha256(content).hexdigest(),
                'scope_names': checked, 'dev_unchanged': True,
                'does_not_prove': ['row-level decisions', 'concurrent requests', 'device or browser flows']}
    destination = artifact.with_suffix('.checked.json')
    assert not destination.exists()
    destination.write_text(json.dumps(evidence, indent=2)+'\n')
    destination.chmod(0o600)
    print(json.dumps({k: v for k, v in evidence.items() if k != 'scope_names'}))


if __name__ == '__main__':
    main()
