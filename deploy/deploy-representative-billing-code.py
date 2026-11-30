"""Narrow DEV-only wrapper for the reviewed 36-file 2c251535..d7319d19 release.

Payload is an uncompressed tar containing source-review.json, before/<path> for
existing sources, and after/<path> for all 36 sources. Use ONLY the combined v2
review with adapters_reviewed=true and the four merged adapter after hashes.

Preflight (default, inactive candidate only):
  python3 /root/deploy-representative-billing-code.py \
    --payload /root/representative-billing-code.tar --manifest-sha256 <manifest-pin> \
    --helpers /root/deploy-club-requirements.py --helpers-sha256 <sealed-helper-pin> \
    --db-evidence /root/billing-db-complete.json \
    --db-evidence-sha256 bde7c191f51c924959229d408b1fcd2523d0568a432719504a0dd188a107f3ba
Install with the SAME arguments plus --apply --preflight /root/.../evidence.json
and --preflight-sha256 <preflight-pin>. No --flags input: the wrapper captures
the current flag plan and requires representatives=false and MFA=false.

Reuses the pinned old module's native metadata, patch --fuzz=0, maintenance,
encrypted cache backup, route/view cache, hash checks and source/cache rollback.
Only the IN-MEMORY helper copy is adapted to the exact seven-row ledger and
additional protected MFA paths. The sealed old file and its validators are not
edited. No activation helper, .env mutation, DB mutation, worker restart, SSH,
Git, Stage or PROD. Main owns the later separate tenant-4 activation.
"""

import argparse
import difflib
import hashlib
import json
import os
from pathlib import Path
import re
import socket
import stat
import tarfile
import types

MIGRATION = '2026_11_30_020070_representative_billing'
DB_PIN = 'bde7c191f51c924959229d408b1fcd2523d0568a432719504a0dd188a107f3ba'
HOME = Path('/root/clubunio-releases/representative-billing-code-20261130')
ADAPTERS = {'app/ClubUnio/Mobile/' + name + '.php' for name in (
    'MobileAccess', 'MobileInvoiceController', 'MobileMemberData', 'MobilePublicIntake')}
MFA = {'app/ClubUnio/Http/PlatformOidcController.php', 'config/clubunio-role-mfa.php'} | {
    'app/ClubUnio/Services/' + name + '.php' for name in
    ('AccountSecurity', 'KeycloakMobileAssurance', 'KeycloakWebAssurance', 'RoleMfaPolicy')}


def require(ok, message):
    if not ok:
        raise RuntimeError(message)


def digest(data):
    return hashlib.sha256(data).hexdigest()


def root_file(path, pin=None):
    require(path.is_absolute() and path.is_relative_to(Path('/root')) and path == path.resolve(strict=True), 'Canonical /root file required')
    require(not any(p.is_symlink() for p in [path, *path.parents]), 'Artifact symlink refused')
    s = path.stat()
    require(stat.S_ISREG(s.st_mode) and s.st_uid == 0 and s.st_nlink == 1 and not s.st_mode & 0o077, 'Root-private regular file required')
    if pin is not None:
        require(re.fullmatch('[0-9a-f]{64}', pin) and digest(path.read_bytes()) == pin, 'Reviewed artifact hash mismatch')


def normalize(data):
    require(0 < len(data) <= 4 * 1024 * 1024 and b'\0' not in data, 'Empty/binary/oversized source')
    data.decode('utf-8', errors='strict')
    data = data.replace(b'\r\n', b'\n').replace(b'clubora.', b'clubunio.')
    require(b'\r' not in data and not data.startswith(b'\xef\xbb\xbf') and data.endswith(b'\n'), 'Noncanonical source encoding')
    return data


def load_helpers(path, pin):
    root_file(path, pin)
    data = path.read_bytes()
    require(digest(data) == pin, 'Helper changed during read')
    h = types.ModuleType('sealed_representative_billing_code_helpers')
    h.__file__ = str(path)
    exec(compile(data, str(path), 'exec'), h.__dict__)
    expected = ['2026_11_30_020010_member_representatives', '2026_11_30_020020_club_chat_groups',
                '2026_11_30_020030_contribution_basis', '2026_11_30_020040_event_eligibility',
                '2026_11_30_020050_team_material', '2026_11_30_020060_automatic_team_planning']
    require(h.MIGRATIONS == expected and h.LEDGER.count('count($rows)!==6') == 1, 'Unexpected sealed helper contract')
    # Exact cardinality INCREASE, never bypass the identity/ledger checks or old flag validators.
    h.MIGRATIONS = [*expected, MIGRATION]
    h.LEDGER = h.LEDGER.replace('count($rows)!==6', 'count($rows)!==7').replace('Exact six migrations required', 'Exact seven migrations required')
    required_protected = tuple(h.PROTECTED)
    require(required_protected == ('.env', 'composer.json', 'composer.lock'), 'Unexpected sealed identity prerequisites')
    sealed_identity = h.identity
    h.PROTECTED = tuple(dict.fromkeys([*required_protected, *sorted(MFA)]))

    def identity_with_optional_mfa():
        # Identity requires only the original three files. Snapshots/after-checks
        # additionally preserve optional MFA hashes, including an exact None baseline.
        snapshot_protected = h.PROTECTED
        h.PROTECTED = required_protected
        try:
            return sealed_identity()
        finally:
            h.PROTECTED = snapshot_protected

    h.identity = identity_with_optional_mfa
    return h


def payload(args, h):
    root_file(args.payload)
    with tarfile.open(args.payload, 'r:') as archive:
        members = archive.getmembers()
        require(len(members) <= 73 and len({m.name for m in members}) == len(members)
                and all(m.isfile() and 0 <= m.size <= 4 * 1024 * 1024 for m in members)
                and sum(m.size for m in members) <= 64 * 1024 * 1024, 'Unsafe/unbounded tar')
        blobs = {m.name: archive.extractfile(m).read() for m in members}
    raw = blobs.get('source-review.json', b'')
    require(re.fullmatch('[0-9a-f]{64}', args.manifest_sha256) and digest(raw) == args.manifest_sha256, 'Final source-review pin mismatch')
    manifest = h.read_json(raw)
    require(set(manifest) == {'version','task','environment','host','release','database','base','head','adapters_reviewed','files'}, 'Unexpected manifest schema')
    require(manifest['version'] == 1 and manifest['task'] == 'representative-billing-20261130'
            and manifest['environment'] == 'dev' and manifest['host'] == 'svs-pi-server'
            and manifest['release'] == str(h.RELEASE) and manifest['database'] == 'clubunio_dev'
            and manifest['base'] == '2c251535' and manifest['head'] == 'd7319d19'
            and manifest['adapters_reviewed'] is True and len(manifest['files']) == 36, 'Exact reviewed billing release required')
    expected, seen, deferred, tracked, new, patch = {'source-review.json'}, set(), set(), [], [], []
    for entry in manifest['files']:
        require(set(entry) == {'path','before_sha256','after_sha256','base_sha256','baseline_matches_base','deferred_adapter'}, 'Unexpected source entry')
        p = h.runtime_path(entry['path'])
        require(p not in MFA and p.casefold() not in seen, 'MFA source or duplicate path refused')
        seen.add(p.casefold())
        require(type(entry['deferred_adapter']) is bool and type(entry['baseline_matches_base']) is bool
                and entry['deferred_adapter'] == (p in ADAPTERS), 'Exact four reviewed adapters required')
        if entry['deferred_adapter']:
            deferred.add(p)
        after_name = 'after/' + p
        expected.add(after_name)
        after = blobs.get(after_name, b'')
        require(normalize(after) == after and digest(after) == entry['after_sha256'], 'Merged after source hash/encoding mismatch: ' + p)
        before = None
        if entry['before_sha256'] is not None:
            before_name = 'before/' + p
            expected.add(before_name)
            before = blobs.get(before_name, b'')
            require(digest(before) == entry['before_sha256'], 'Raw DEV before source hash mismatch: ' + p)
            baseline = digest(normalize(before))
            tracked.append(p)
            # Both endpoints are reviewed exact snapshots; no generic baseline promotion.
            patch.extend(difflib.unified_diff(before.replace(b'\r\n', b'\n').decode().splitlines(True), after.decode().splitlines(True),
                                             fromfile='a/' + p, tofile='b/' + p, n=3))
        else:
            baseline = None
            new.append(p)
        require(entry['baseline_matches_base'] == (baseline == entry['base_sha256']), 'Baseline metadata does not match source bytes')
        require(entry['baseline_matches_base'] or entry['deferred_adapter'], 'Unreviewed non-adapter DEV divergence')
    require(deferred == ADAPTERS and set(blobs) == expected, 'Missing adapter or unexpected payload member')
    # Adapter snapshots unchanged by their reviewed merge need no empty patch header.
    changed_tracked = [p for p in tracked if blobs['before/' + p].replace(b'\r\n', b'\n') != blobs['after/' + p]]
    return manifest, blobs, tracked, changed_tracked, new, ''.join(patch).encode()


def current_flags(h):
    code = h.CONFIG_GUARD + r'''
if(($c['clubunio-representatives']['enabled']??false)!==false)throw new RuntimeException('Representatives must stay false during code install');
$p=['clubunio-role-mfa.enabled'=>false];
foreach(['clubunio-representatives','clubunio-chat-groups','clubunio-event-eligibility','clubunio-team-material','automatic_planning'] as $s){
 $p[$s.'.enabled']=$c[$s]['enabled']??false;$p[$s.'.tenant_ids']=$c[$s]['tenant_ids']??[];
} echo json_encode($p,JSON_THROW_ON_ERROR);
'''
    plan = h.read_json(h.run([h.PHP, '-r', code, str(h.RELEASE / h.CONFIG)]))
    h.validate_flags(plan)  # Retains the old hard representatives=false and MFA=false gates.
    env = (h.RELEASE / '.env').read_bytes()
    values = re.findall(rb'^\s*(?:export\s+)?CLUBUNIO_REPRESENTATIVES_ENABLED\s*=\s*([^\r\n]*)', env, re.M)
    require(len(values) <= 1 and all(v.strip().strip(b'\"\'').lower() in (b'false',b'0',b'off',b'no') for v in values), 'Environment representatives flag must remain false')
    return plan


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--payload', type=Path, required=True)
    parser.add_argument('--manifest-sha256', required=True)
    parser.add_argument('--helpers', type=Path, required=True)
    parser.add_argument('--helpers-sha256', required=True)
    parser.add_argument('--db-evidence', type=Path, required=True)
    parser.add_argument('--db-evidence-sha256', required=True)
    mode = parser.add_mutually_exclusive_group()
    mode.add_argument('--apply', action='store_true')
    mode.add_argument('--dry-run', action='store_true')
    parser.add_argument('--preflight', type=Path)
    parser.add_argument('--preflight-sha256')
    args = parser.parse_args()
    require(os.geteuid() == 0 and socket.getfqdn() == 'svs-pi-server', 'Root on exact Pi DEV only')
    os.umask(0o077)
    h = load_helpers(args.helpers, args.helpers_sha256)
    h.identity()
    root_file(args.db_evidence, args.db_evidence_sha256)
    require(args.db_evidence_sha256 == DB_PIN, 'Only the reviewed verified DEV DB execution proof is accepted')
    db = h.read_json(args.db_evidence.read_bytes())
    require(db.get('database') == 'clubunio_dev' and db.get('migration') == MIGRATION
            and db.get('migration_applied') is True and db.get('backup_verified') is True
            and db.get('migrations') == h.MIGRATIONS and db.get('user_data_converted') is False, 'Successful exact owner DDL/backup proof required')
    manifest, blobs, tracked, changed, new, patch = payload(args, h)
    paths = [e['path'] for e in manifest['files']]
    flags = current_flags(h)
    h.run([h.PHP, '-r', h.LEDGER, str(h.RELEASE / h.CONFIG)], data=json.dumps(h.MIGRATIONS).encode())
    h.no_links(HOME)
    HOME.mkdir(parents=True, exist_ok=True, mode=0o700)
    require(HOME.stat().st_uid == 0 and not HOME.stat().st_mode & 0o077, 'Private billing evidence directory required')
    home = HOME / args.manifest_sha256
    h.no_links(home)
    home.mkdir(mode=0o700, exist_ok=True)
    require(home.stat().st_uid == 0 and not home.stat().st_mode & 0o077, 'Private manifest evidence directory required')
    h.no_links(h.HOME)
    require(h.HOME.is_dir() and h.HOME.stat().st_uid == 0 and not h.HOME.stat().st_mode & 0o077,
            'Existing sealed installer lock directory must remain root-private')
    h.no_links(h.HOME / '.lock')
    import fcntl
    with (h.HOME / '.lock').open('a+b') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        compatible = {'tracked': changed, 'new': new, 'config_flags': flags}
        pins = {'manifest_sha256': args.manifest_sha256, 'helpers_sha256': args.helpers_sha256,
                'db_evidence_sha256': args.db_evidence_sha256}
        if not args.apply:
            require(args.preflight is None and args.preflight_sha256 is None, 'Preflight does not consume apply approval')
            for entry in manifest['files']:
                require(h.sha(h.RELEASE / entry['path']) == entry['before_sha256'], 'Current DEV differs from reviewed raw before: ' + entry['path'])
            # Include unchanged reviewed tracked files in candidate/backup as well.
            compatible['tracked'] = tracked
            payload_blobs = {'delta.patch': patch, **{'new/' + p: blobs['after/' + p] for p in new}}
            previous_proofs = set(home.glob('preflight-*/evidence.json'))
            h.preflight(args, compatible, payload_blobs, paths, home)
            proofs = set(home.glob('preflight-*/evidence.json')) - previous_proofs
            require(len(proofs) == 1, 'Expected exactly one new sealed preflight')
            proof_path = next(iter(proofs))
            proof = h.read_json(proof_path.read_bytes())
            require(proof['candidate'] == {e['path']: e['after_sha256'] for e in manifest['files']}, 'Candidate does not equal all reviewed merged after hashes')
            h.write_json(proof_path.parent / 'wrapper-pins.json', pins | {'flags': flags})
            h.write_json(proof_path.parent / 'source-review.json', manifest)
            print(json.dumps({'billing_preflight': str(proof_path), 'preflight_sha256': digest(proof_path.read_bytes()),
                              'files': 36, 'representatives_enabled': False, 'activation_performed': False}))
            return
        require(args.preflight is not None and args.preflight_sha256, 'Apply needs exact pinned preflight')
        root_file(args.preflight, args.preflight_sha256)
        require(args.preflight.is_relative_to(home) and args.preflight.name == 'evidence.json', 'Foreign billing preflight')
        root_file(args.preflight.parent / 'wrapper-pins.json')
        require(h.read_json((args.preflight.parent / 'wrapper-pins.json').read_bytes()) == pins | {'flags': flags}, 'Wrapper inputs or existing flag plan changed')
        proof = h.read_json(args.preflight.read_bytes())
        require(proof['candidate'] == {e['path']: e['after_sha256'] for e in manifest['files']}, 'Pinned preflight candidate differs from reviewed source')
        flag_path = args.preflight.parent / 'unchanged-flags.json'
        h.write_json(flag_path, flags)
        args.flags, args.flags_sha256 = flag_path, digest(flag_path.read_bytes())
        compatible['tracked'] = tracked
        h.apply(args, compatible, paths, home)
        require(current_flags(h) == flags, 'Code installation changed flags')
        complete = h.read_json((home / 'complete.json').read_bytes())
        h.write_json(home / 'billing-complete.json', complete | pins | {'task': manifest['task'], 'base': manifest['base'],
                     'head': manifest['head'], 'adapters_reviewed': True, 'representatives_enabled': False,
                     'activation_performed': False, 'env_changed': False})
        print(json.dumps({'billing_code_complete': str(home / 'billing-complete.json'),
                          'sha256': digest((home / 'billing-complete.json').read_bytes()), 'representatives_enabled': False}))


if __name__ == '__main__':
    main()
