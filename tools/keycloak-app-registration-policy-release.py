"""Copy-first correction: registration in the App only; preserve passkeys and password recovery."""
import importlib.util
import json
import os
from pathlib import Path
import subprocess
import sys
import uuid

HOME = Path('/root/clubunio-releases/app-registration-correction-20261205')
BASE = HOME / 'keycloak-login-settings-release.py'


def load():
    spec = importlib.util.spec_from_file_location('identity_base', BASE)
    base = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(base)
    base.HOME = HOME
    return base


def candidate(before):
    return dict(before, settings=dict(before['settings'], registration=False, reset_password=True))


def validate(before, after):
    if after != candidate(before):
        raise RuntimeError('Identity configuration differs from exact App-only registration proposal')
    if not all(after['settings'][f] is True for f in ['verify_email','passkeys','reset_password']):
        raise RuntimeError('Verification, passkeys and recovery must remain enabled')
    if any(after['settings'][f] != 'required' for f in ['user_verification','discoverable']):
        raise RuntimeError('Passkey verification requirements must remain unchanged')


def main():
    assert os.geteuid() == 0
    os.umask(0o077)
    action = sys.argv[1]
    base = load()
    def snapshot(db):
        value = base.snapshot(db)
        value['settings']['reset_password'] = base.read(db,"select reset_password_allowed from realm where name='clubunio'") == 't'
        return value
    if action == 'rehearse':
        dump = HOME / 'keycloak-before.dump'
        assert not dump.exists(), 'New copy evidence required'
        with dump.open('xb') as f:
            subprocess.run(['runuser','-u','postgres','--','pg_dump','-Fc','--no-owner','keycloak'],stdout=f,check=True)
        name = 'clubunio_identity_qa_' + uuid.uuid4().hex[:8]
        base.run(['runuser','-u','postgres','--','createdb','-O','keycloak',name])
        try:
            base.sql(name,'REVOKE ALL ON DATABASE '+name+' FROM PUBLIC')
            with dump.open('rb') as f:
                subprocess.run(['runuser','-u','postgres','--','pg_restore','--exit-on-error','--role=keycloak','--no-owner','--no-privileges','-d',name],stdin=f,check=True,capture_output=True)
            before = snapshot(name)
            # Recovery was already enabled; only revoke the mistaken self-registration setting.
            assert before['settings']['reset_password'] is True
            guard = "DO $$ BEGIN IF current_database()<>'"+name+"' THEN RAISE EXCEPTION 'wrong copy'; END IF; END $$;"
            change = "UPDATE realm SET registration_allowed=false WHERE name='clubunio' AND registration_allowed;"
            base.sql(name,'BEGIN;'+guard+change+'COMMIT;')
            after = snapshot(name); validate(before,after)
            base.sql(name,'BEGIN;'+guard+change+'COMMIT;')
            assert snapshot(name) == after
            base.write('identity-before.json',before)
            base.write('identity-candidate.json',after)
            base.write('identity-copy-proof.json',{'passed':True,'protected_checks':len(after['protected']),'settings':after['settings'],'repeat_changes':0,'live_writes':False,'copy_server_started':False})
        finally:
            base.run(['runuser','-u','postgres','--','dropdb',name])
    elif action in ['apply-reviewed-ui','verify']:
        if action == 'apply-reviewed-ui':
            base.run(['/usr/bin/python3',str(base.GATE),'authorize','--ticket',os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
                      '--command-json',json.dumps(['/usr/bin/python3',*sys.argv])])
        before = json.loads((HOME/'identity-before.json').read_text())
        current = snapshot('keycloak'); validate(before,current)
        base.write('identity-applied.json',{'passed':True,'settings':current['settings'],'protected_checks':len(current['protected']),
                   'writer':'authenticated_administrator_ui','live_sql_writes':False,'accounts_or_roles_changed':False})
    else:
        raise ValueError('Unknown action')
    print(json.dumps({'passed':True,'action':action}))


if __name__ == '__main__':
    main()
