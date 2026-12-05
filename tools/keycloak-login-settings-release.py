"""Root-only identity settings rehearsal and ticket-bound, verified UI application.

The authenticated administrator UI is the writer; no credential is extracted.
No live identity SQL writes, user provisioning, grants or message dispatch.
"""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import time
import uuid

HOME = Path('/root/clubunio-releases/stage-registration-prod-biometric-20261205')
GATE = Path('/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py')
PASSKEY = 'webAuthnPolicyPasskeysEnabled'
PROTECTED = ['client', 'client_attributes', 'client_auth_flow_bindings',
             'authentication_flow', 'authentication_execution', 'authenticator_config',
             'authenticator_config_entry', 'required_action_provider',
             'required_action_config', 'keycloak_role', 'user_role_mapping',
             'user_group_membership', 'group_role_mapping', 'credential', 'user_entity']


def require(ok, message):
    if not ok:
        raise RuntimeError(message)


def run(args, data=None):
    p = subprocess.run(args, input=data, capture_output=True)
    if p.returncode:
        (HOME / 'error-private.log').write_bytes(p.stdout + p.stderr)
        raise RuntimeError('Identity settings command failed; private diagnostic retained')
    return p.stdout


def sql(database, query):
    require(database == 'keycloak' or re.fullmatch('clubunio_identity_qa_[a-f0-9]{8}', database), 'Database outside identity scope')
    return run(['runuser', '-u', 'postgres', '--', 'psql', '-X', '-qAt', '-v', 'ON_ERROR_STOP=1', '-d', database], query.encode()).decode().strip()


def read(database, query):
    return sql(database, 'BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY; ' + query + '; ROLLBACK;')


def write(name, value):
    path = HOME / name
    path.write_text(json.dumps(value, indent=2) + '\n')
    path.chmod(0o600)


def snapshot(database):
    shape = json.loads(read(database, "select json_build_object('registration',registration_allowed,'verify_email',verify_email,'passkeys',coalesce((select value='true' from realm_attribute where realm_id=r.id and name='" + PASSKEY + "'),false),'user_verification',(select value from realm_attribute where realm_id=r.id and name='webAuthnPolicyUserVerificationRequirementPasswordless'),'discoverable',(select value from realm_attribute where realm_id=r.id and name='webAuthnPolicyResidentKeyPasswordless')) from realm r where name='clubunio'"))
    protected = {}
    tables = json.loads(read(database, "select json_agg(table_name) from information_schema.tables where table_schema='public' and table_type='BASE TABLE'"))
    for table in PROTECTED:
        if table in tables:
            protected[table] = read(database, "select md5(coalesce(string_agg(to_jsonb(t)::text,'' order by to_jsonb(t)::text),'')) from public.\"" + table + '\" t')
    protected['realm'] = read(database, "select md5(coalesce(string_agg((case when name='clubunio' then to_jsonb(r)-'registration_allowed'-'verify_email' else to_jsonb(r) end)::text,'' order by id),'')) from realm r")
    protected['realm_attribute'] = read(database, "select md5(coalesce(string_agg(to_jsonb(a)::text,'' order by to_jsonb(a)::text),'')) from realm_attribute a where not (a.realm_id=(select id from realm where name='clubunio') and a.name='" + PASSKEY + "')")
    return {'settings': shape, 'protected': protected}


def validate(before, after):
    require(before['protected'] == after['protected'], 'Unplanned identity/account/security configuration change')
    require(after['settings'] == dict(before['settings'], registration=True, verify_email=True, passkeys=True), 'Identity settings differ from exact reviewed proposal')
    require(after['settings']['user_verification'] == 'required' and after['settings']['discoverable'] == 'required', 'Passkey user verification/discoverability must remain required')


def rehearse():
    require(not (HOME / 'keycloak-before.dump').exists(), 'Keep previous backup; no rehearsal reuse')
    with (HOME / 'keycloak-before.dump').open('xb') as f:
        result = subprocess.run(['runuser', '-u', 'postgres', '--', 'pg_dump', '-Fc', '--no-owner', 'keycloak'], stdout=f, stderr=subprocess.PIPE)
        require(result.returncode == 0, 'Identity backup failed')
    name = 'clubunio_identity_qa_' + uuid.uuid4().hex[:8]
    run(['runuser', '-u', 'postgres', '--', 'createdb', '-O', 'keycloak', name])
    try:
        sql(name, 'REVOKE ALL ON DATABASE ' + name + ' FROM PUBLIC')
        with (HOME / 'keycloak-before.dump').open('rb') as f:
            result = subprocess.run(['runuser', '-u', 'postgres', '--', 'pg_restore', '--exit-on-error', '--role=keycloak', '--no-owner', '--no-privileges', '-d', name], stdin=f, capture_output=True)
        require(result.returncode == 0, 'Identity copy restore failed')
        before = snapshot(name)
        require(before == snapshot('keycloak'), 'Identity configuration changed during copy preparation')
        write('identity-before.json', before)
        # Exact candidate semantics, only this freshly created copy. No IdP server
        # starts on the copy, hence it cannot issue tokens or SMTP messages.
        change = "UPDATE realm SET registration_allowed=true,verify_email=true WHERE name='clubunio'; INSERT INTO realm_attribute(realm_id,name,value) SELECT id,'" + PASSKEY + "','true' FROM realm WHERE name='clubunio' ON CONFLICT(realm_id,name) DO UPDATE SET value=EXCLUDED.value WHERE realm_attribute.value IS DISTINCT FROM EXCLUDED.value;"
        guard = "DO $$ BEGIN IF current_database()<>'" + name + "' THEN RAISE EXCEPTION 'wrong isolated copy'; END IF; END $$;"
        sql(name, 'BEGIN; ' + guard + change + ' COMMIT;')
        after = snapshot(name)
        validate(before, after)
        sql(name, 'BEGIN; ' + guard + change + ' COMMIT;')
        require(snapshot(name) == after, 'Identity settings repeat did not converge')
        write('identity-copy-proof.json', {'passed': True, 'protected_checks': len(before['protected']), 'settings': after['settings'], 'repeat_changes': 0, 'live_writes': False, 'copy_server_started': False, 'backup_sha256': hashlib.sha256((HOME / 'keycloak-before.dump').read_bytes()).hexdigest()})
    finally:
        run(['runuser', '-u', 'postgres', '--', 'dropdb', name])


def apply_wait_ui():
    # Called only by the active release gate. The operator supplies fresh action-
    # time confirmation before the browser saves the exact three switches.
    import sys
    run(['/usr/bin/python3', str(GATE), 'authorize', '--ticket', os.environ['CLUBUNIO_SVS_RELEASE_TICKET'], '--command-json', json.dumps(['/usr/bin/python3', *sys.argv])])
    require(json.loads((HOME / 'identity-copy-proof.json').read_text())['passed'], 'Identity copy proof missing')
    before = json.loads((HOME / 'identity-before.json').read_text())
    require(snapshot('keycloak') == before, 'Identity starting configuration changed; review again')
    require(not (HOME / 'ui-ready.json').exists(), 'No UI deployment reuse')
    write('ui-ready.json', {'phase': 'await_exact_reviewed_ui_save', 'deadline': int(time.time()) + 600})
    deadline = time.monotonic() + 600
    while time.monotonic() < deadline:
        current = snapshot('keycloak')
        if all(current['settings'][key] for key in ['registration', 'verify_email', 'passkeys']):
            validate(before, current)
            write('identity-applied.json', {'passed': True, 'settings': current['settings'], 'protected_checks': len(current['protected']), 'writer': 'authenticated_administrator_ui', 'live_sql_writes': False, 'accounts_or_roles_changed': False})
            return
        time.sleep(2)
    raise RuntimeError('Reviewed UI application timed out; inspect before retry')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('action', choices=['rehearse', 'apply-wait-ui', 'verify'])
    args = parser.parse_args()
    require(os.geteuid() == 0, 'Root-only release helper')
    os.umask(0o077)
    if args.action == 'rehearse':
        rehearse()
    elif args.action == 'apply-wait-ui':
        apply_wait_ui()
    else:
        validate(json.loads((HOME / 'identity-before.json').read_text()), snapshot('keycloak'))
    print(json.dumps({'status': 'passed', 'action': args.action}))
