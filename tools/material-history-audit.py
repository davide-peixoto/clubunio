"""Read-only material evidence inventory; private reports, no configuration or account secrets."""
import json
import os
from pathlib import Path
import socket
import subprocess
import sys

TABLES = [
    'team_materials', 'team_material_handovers', 'team_material_events',
    'material_receipts', 'material_returns', 'legacy_material_receipts',
    'inventory_lookups', 'inventory_cutovers', 'inventory_articles', 'inventory_dress_sets',
    'inventory_locations', 'inventory_balances', 'inventory_movements',
    'inventory_legacy_reviews', 'inventory_commands', 'inventory_season_closures',
]


def main():
    assert os.geteuid() == 0 and socket.getfqdn() == 'vps.clubunio.com'
    assert len(sys.argv) == 2 and sys.argv[1] in ['dev', 'stage', 'prod']
    target = sys.argv[1]
    home = Path('/root/clubunio-releases/material-history-20261203')
    os.umask(0o077)
    home.mkdir(parents=True, exist_ok=True, mode=0o700)
    database = 'clubunio_' + target

    def query(text):
        result = subprocess.run(['runuser', '-u', 'postgres', '--', 'psql', '-X', '-qAt',
                                 '-v', 'ON_ERROR_STOP=1', '-d', database],
                                input=("BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY; SET LOCAL statement_timeout='30s';\n"
                                       + text + ';\nROLLBACK;\n').encode(), capture_output=True, check=True)
        return json.loads(result.stdout)

    columns = query("SELECT coalesce(json_agg(x),'[]') FROM (SELECT table_name,column_name,data_type FROM information_schema.columns WHERE table_schema='clubunio' ORDER BY table_name,ordinal_position) x")
    by_table = {}
    for row in columns:
        by_table.setdefault(row['table_name'], []).append(row)
    parts = []
    for table in TABLES:
        if table not in by_table:
            continue
        names = [r['column_name'] for r in by_table[table]
                 if r['column_name'] not in ['source_row'] and not r['column_name'].endswith('_encrypted')
                 and r['data_type'] != 'bytea']
        assert all(name.replace('_', '').isalnum() for name in names)
        selected = ','.join('"' + name + '"' for name in names)
        parts.append("'" + table + "',(SELECT coalesce(json_agg(x),'[]') FROM (SELECT " + selected
                     + ' FROM clubunio.' + table + ' ORDER BY ' + ('id' if 'id' in names else 'tenant_id') + ') x)')
    for table, names in {
        'tenants': ['id', 'name', 'slug'],
        'members': ['id', 'tenant_id', 'legacy_id', 'first_name', 'last_name'],
        'team_seasons': ['id', 'tenant_id', 'legacy_id', 'team_id', 'season_id', 'label', 'active'],
        'seasons': ['id', 'tenant_id', 'legacy_id', 'name', 'starts_on', 'ends_on', 'active'],
    }.items():
        existing = {row['column_name'] for row in by_table[table]}
        selected = ','.join('"' + name + '"' for name in names if name in existing)
        parts.append("'" + table + "',(SELECT coalesce(json_agg(x),'[]') FROM (SELECT " + selected + ' FROM clubunio.' + table + ' ORDER BY id) x)')
    report = query("SELECT json_build_object('database',current_database(),'observed_at',current_timestamp,'tables',json_build_object(" + ','.join(parts) + '))')
    assert report['database'] == database
    path = home / ('audit-' + target + '.json')
    assert not path.exists(), 'Keep prior audit evidence; choose a new reviewed run before repeating'
    path.write_text(json.dumps(report, indent=2, ensure_ascii=False))
    path.chmod(0o600)
    print(json.dumps({'target': target, 'counts': {key: len(value) for key, value in report['tables'].items() if key in TABLES}, 'private_report': str(path)}))


if __name__ == '__main__':
    main()
