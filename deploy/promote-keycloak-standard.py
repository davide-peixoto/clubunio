"""Promote the verified DEV login themes to the six stable clients only."""
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys
import time
import urllib.request

GATE = '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
HOME = Path(__file__).resolve().parent
THEMES = Path('/opt/keycloak/themes').resolve()
DISCOVERY = 'http://127.0.0.1:8180/realms/clubunio/.well-known/openid-configuration'


def require(condition, message):
    if not condition:
        raise RuntimeError(message)


def db(query):
    return subprocess.check_output(
        ['runuser', '-u', 'postgres', '--', 'psql', '-XqAt', '-v', 'ON_ERROR_STOP=1', '-d', 'keycloak'],
        input=query, text=True).strip()


def assignments():
    return db("""SELECT c.client_id, a.value FROM client_attributes a
        JOIN client c ON c.id=a.client_id JOIN realm r ON r.id=c.realm_id
        WHERE r.name='clubunio' AND a.name='login_theme' ORDER BY 1;""")


def service(action):
    subprocess.run(['systemctl', action, 'keycloak'], check=True)


def ready():
    for _ in range(75):
        try:
            with urllib.request.urlopen(DISCOVERY, timeout=3) as response:
                if json.load(response)['issuer'] == 'https://auth.clubunio.com/realms/clubunio':
                    return
        except (OSError, ValueError, KeyError):
            pass
        time.sleep(1)
    raise RuntimeError('OIDC discovery unavailable')


def change_sql(reverse, trial=False):
    # Names are fixed here. The payload cannot select additional clients.
    rows = []
    for env in ('stage', 'prod'):
        for kind in ('platform', 'verein', 'sv-sissach'):
            brand = 'sv-sissach' if kind == 'sv-sissach' else 'clubunio'
            old, new = brand + '-glass', brand + '-standard'
            if reverse:
                old, new = new, old
            rows.append(f"('clubunio-{kind}-{env}', '{old}', '{new}')")
    table = 'pg_temp.theme_copy' if trial else 'public.client_attributes'
    return f"""
    DO $switch$
    DECLARE updated integer;
    BEGIN
        UPDATE {table} AS a SET value = t.new_theme
        FROM client c JOIN realm r ON r.id=c.realm_id
        JOIN (VALUES {','.join(rows)}) t(client_name, old_theme, new_theme)
          ON c.client_id=t.client_name
        WHERE r.name='clubunio' AND a.client_id=c.id
          AND a.name='login_theme' AND a.value=t.old_theme;
        GET DIAGNOSTICS updated = ROW_COUNT;
        IF updated <> 6 THEN RAISE EXCEPTION 'Unexpected stable theme assignments'; END IF;
    END $switch$;
    """


def main():
    os.umask(0o077)
    mode, manifest_hash = sys.argv[1:]
    require(mode in ('probe', 'promote', 'restore'), 'Invalid mode')
    if mode != 'probe':
        command = ['/usr/bin/python3', str(Path(__file__).resolve()), mode, manifest_hash]
        subprocess.run(['/usr/bin/python3', GATE, 'authorize', '--ticket',
                        os.environ['CLUBUNIO_SVS_RELEASE_TICKET'], '--command-json',
                        json.dumps(command)], check=True, capture_output=True)
    manifest = (HOME / 'themes.json').read_bytes()
    require(hashlib.sha256(manifest).hexdigest() == manifest_hash, 'Manifest changed')
    for name, expected in json.loads(manifest).items():
        path = (THEMES / name).resolve()
        require(path.is_relative_to(THEMES) and hashlib.sha256(path.read_bytes()).hexdigest() == expected,
                'Theme changed after DEV verification')
    ready()
    before = assignments()
    reverse = mode == 'restore'
    select = """SELECT c.client_id, a.value FROM pg_temp.theme_copy a
        JOIN client c ON c.id=a.client_id JOIN realm r ON r.id=c.realm_id
        WHERE r.name='clubunio' ORDER BY 1;"""
    trial = db("""CREATE TEMP TABLE theme_copy AS SELECT client_id,name,value
                   FROM public.client_attributes WHERE name='login_theme';"""
               + change_sql(reverse, True) + select + change_sql(not reverse, True) + select)
    expected, restored = trial.splitlines()[:len(before.splitlines())], trial.splitlines()[len(before.splitlines()):]
    require(restored == before.splitlines(), 'Copy rollback failed')
    require(sum(a != b for a, b in zip(expected, restored)) == 6, 'Copy scope mismatch')
    if mode == 'probe':
        print('Six changes and exact rollback verified on copy')
        return
    backup = HOME / ('before-' + str(time.time_ns()))
    backup.mkdir()
    (backup / 'themes.txt').write_text(before)
    changed = False
    try:
        service('stop')
        require(assignments() == before, 'Client settings changed')
        db(change_sql(reverse))
        changed = True
        service('start')
        ready()
        require(assignments().splitlines() == expected, 'Unexpected client settings')
    except BaseException:
        try:
            if changed:
                service('stop')
                db(change_sql(not reverse))
        finally:
            service('start')
        ready()
        raise
    (HOME / 'verified.txt').write_text(assignments())


if __name__ == '__main__':
    main()
