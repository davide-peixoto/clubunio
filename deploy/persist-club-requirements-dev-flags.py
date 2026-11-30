"""Persist only the sealed non-secret DEV feature flags; keep all other environment bytes."""
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import re
import socket
import sys


ENV = {
    'automatic_planning.enabled': 'CLUBUNIO_AUTOMATIC_PLANNING_ENABLED',
    'automatic_planning.tenant_ids': 'CLUBUNIO_AUTOMATIC_PLANNING_TENANT_IDS',
    'clubunio-chat-groups.enabled': 'CLUBUNIO_CHAT_GROUPS_ENABLED',
    'clubunio-chat-groups.tenant_ids': 'CLUBUNIO_CHAT_GROUPS_TENANT_IDS',
    'clubunio-event-eligibility.enabled': 'CLUBUNIO_EVENT_ELIGIBILITY_ENABLED',
    'clubunio-event-eligibility.tenant_ids': 'CLUBUNIO_EVENT_ELIGIBILITY_TENANTS',
    'clubunio-representatives.enabled': 'CLUBUNIO_REPRESENTATIVES_ENABLED',
    'clubunio-representatives.tenant_ids': 'CLUBUNIO_REPRESENTATIVES_TENANT_IDS',
    'clubunio-role-mfa.enabled': 'CLUBUNIO_ROLE_MFA_ENABLED',
    'clubunio-team-material.enabled': 'CLUBUNIO_TEAM_MATERIAL_ENABLED',
    'clubunio-team-material.tenant_ids': 'CLUBUNIO_TEAM_MATERIAL_TENANTS',
}


def main():
    assert os.geteuid() == 0 and socket.getfqdn() == 'svs-pi-server' and len(sys.argv) == 3
    os.umask(0o077)
    spec = importlib.util.spec_from_file_location('requirements_installer', Path(__file__).with_name('deploy-club-requirements.py'))
    deploy = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(deploy)
    deploy.identity()
    proof_file = Path(sys.argv[1])
    deploy.private_file(proof_file)
    assert proof_file.name == 'complete.json' and proof_file.is_relative_to(deploy.HOME)
    assert hashlib.sha256(proof_file.read_bytes()).hexdigest() == sys.argv[2]
    complete = deploy.read_json(proof_file.read_bytes())
    home = proof_file.parent
    assert home.name == complete['manifest_sha256']
    preflight = next(p for p in home.glob('preflight-*/evidence.json')
                     if hashlib.sha256(p.read_bytes()).hexdigest() == complete['preflight_sha256'])
    before = deploy.read_json(preflight.read_bytes())['baseline']
    flags_file = home/'flags.json'
    deploy.private_file(flags_file)
    flags_bytes = flags_file.read_bytes()
    assert hashlib.sha256(flags_bytes).hexdigest() == complete['flags_sha256']
    flags = deploy.read_json(flags_bytes)
    deploy.validate_flags(flags)
    assert set(flags) == set(ENV)
    assert all(deploy.sha(deploy.RELEASE/p) == value for p, value in complete['source_hashes'].items())
    path = deploy.RELEASE/'.env'
    original = path.read_bytes()
    assert hashlib.sha256(original).hexdigest() == before['.env']
    assert not (home/'environment-flags.json').exists()
    updated, stripped_before = original, original
    for setting, key in ENV.items():
        pattern = re.compile(rb'(?m)^[ \t]*(?:export[ \t]+)?'+key.encode()+rb'[ \t]*=[^\r\n]*(?:\r?\n|$)')
        assert len(pattern.findall(original)) <= 1
        value = flags[setting]
        encoded = ('true' if value else 'false') if type(value) is bool else ','.join(str(i) for i in value)
        line = (key+'='+encoded+'\n').encode()
        stripped_before = pattern.sub(b'', stripped_before)
        if pattern.search(updated):
            updated = pattern.sub(lambda match: line, updated)
        else:
            updated = updated.rstrip(b'\r\n')+b'\n'+line
    stripped_after = updated
    for key in ENV.values():
        stripped_after = re.sub(rb'(?m)^[ \t]*(?:export[ \t]+)?'+key.encode()+rb'[ \t]*=[^\r\n]*(?:\r?\n|$)', b'', stripped_after)
    assert stripped_before.rstrip(b'\r\n') == stripped_after.rstrip(b'\r\n')
    key = deploy.encryption_key()
    command = ['openssl', 'enc', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-pass', 'file:'+str(key)]
    encrypted = deploy.run(command+['-salt'], data=original)
    assert deploy.run(command+['-d'], data=encrypted) == original
    (home/'environment-before.enc').write_bytes(encrypted)
    temp = home/'environment-candidate'
    assert not temp.exists()
    temp.write_bytes(updated)
    try:
        assert path.read_bytes() == original
        deploy.install(temp, path, deploy.metadata(path))
        assert path.read_bytes() == updated
    finally:
        temp.unlink(missing_ok=True)
    deploy.write_json(home/'environment-flags.json', {'environment': 'dev', 'keys': sorted(ENV.values()),
        'all_other_bytes_preserved': True, 'role_mfa_enabled': False, 'representatives_enabled': False,
        'before_sha256': hashlib.sha256(original).hexdigest(), 'after_sha256': hashlib.sha256(updated).hexdigest()})
    print(json.dumps({'environment': 'dev', 'durable_feature_flags': len(ENV), 'all_other_bytes_preserved': True}))


if __name__ == '__main__':
    main()
