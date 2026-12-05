"""Restore only the unchanged pre-release import permit after the aborted UI check.

No identity/application SQL writes, no hash adoption and no baseline repair.
The corrected, separately rehearsed identity policy must already match exactly.
"""
import fcntl
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import shutil

ROOT = Path('/root/clubunio-svs-production')
HOME = Path('/root/clubunio-releases/stage-registration-prod-biometric-20261205-v2')
FAILED = ROOT / 'release-checks/f19966de48e44af3a23ffea02a86b992/apply-d09b9197b67d42599f0987bf59971699'
APP = Path('/home/runcloud/webapps/ClubUnioProd')


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def load(path, name):
    spec = importlib.util.spec_from_file_location(name, path)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def main():
    assert os.geteuid() == 0
    os.umask(0o077)
    with (ROOT / 'cycle.lock').open('a') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        assert not (ROOT / 'live-enabled.json').exists()
        assert json.loads((FAILED / 'failed.json').read_text())['status'] == 'release_failed_import_disabled'
        assert json.loads((HOME / 'identity-copy-proof.json').read_text())['preapplied_ui_configuration_reviewed']
        identity = load(HOME / 'keycloak-login-settings-release.py', 'reviewed_identity')
        identity.validate(json.loads((HOME / 'identity-before.json').read_text()), identity.snapshot('keycloak'))
        previous = FAILED / 'live-enabled.failed.json'
        permit = json.loads(previous.read_text())
        assert permit['release_sha256'] == sha(ROOT / 'release-files.json')
        release = json.loads((ROOT / 'release-files.json').read_text())
        assert all(sha(ROOT / 'code' / path) == value for path, value in release.items())
        runtime = json.loads((ROOT / 'runtime-files.json').read_text())
        old_plan = json.loads((Path('/root/clubunio-releases/stage-registration-prod-biometric-20261205') / 'plan.json').read_text())
        assert runtime == old_plan['expected_runtime']
        assert all(sha(APP / path) == value for path, value in runtime.items())
        gate = load(ROOT / 'release-gate/prod-release-svs-gate.py', 'reviewed_release_gate')
        assert gate.schema('clubunio_prod', HOME) == json.loads((FAILED / 'schema-before.json').read_text())
        assert gate.contract(gate.schema('clubunio_prod', HOME)) == json.loads((ROOT / 'code' / gate.CONTRACT).read_text())
        shutil.copy2(previous, ROOT / 'live-enabled.json')
        assert sha(ROOT / 'live-enabled.json') == sha(previous)
        proof = {'status': 'passed', 'restored_only_identical_pre_release_import_permit': True,
                 'frozen_code_unchanged': True, 'approved_runtime_unchanged': True,
                 'schema_unchanged': True, 'identity_policy_separately_reviewed': True,
                 'application_data_or_field_baseline_writes': False}
        (HOME / 'permit-recovery.json').write_text(json.dumps(proof, indent=2) + '\n')
        print(json.dumps(proof))


if __name__ == '__main__':
    main()
