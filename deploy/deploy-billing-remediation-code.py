"""Five-path DEV-only code installer. No data repair, flags or cache mutations.

Preflight (default): --bundle /root/...tar --manifest-sha256 <pin>
 --helpers /root/deploy-club-requirements.py --helpers-sha256 <sealed-9287...-pin>
Apply adds: --apply --preflight /root/.../evidence.json --preflight-sha256 <pin>.
Tar: manifest.json and exactly five regular after/<runtimepath> entries.
Manifest: {version:1,task:'billing-review-remediation-20261130',environment:'dev',
 host:'svs-pi-server',release:<fixed>,database:'clubunio_dev',base:'defe51d8',
 files:[{path,before_sha256:<normalized HEAD or null>,after_sha256:<normalized>}]}.
Normalize CRLF to LF and clubora. to clubunio.; first two PATHS must be absent.

Uses sealed identity/metadata/install helpers, not their flag-off apply().
Representatives remain true/[4], role MFA false. No config:cache, cache:clear,
route:cache, view:cache, .env edits, application command execution, workers, SSH,
Git, Stage or PROD. Only artisan list --raw is used after installation.
Source rollback runs under owned maintenance; protected files/caches are never
restored over external edits, because this installer never changes them.
"""

import argparse
import contextlib
import difflib
import hashlib
import io
import json
import os
from pathlib import Path
import re
import shutil
import socket
import stat
import tarfile
import types

HOME = Path('/root/clubunio-releases/billing-remediation-code-20261130')
PATHS = ('app/ClubUnio/Services/BillingReviewRemediationService.php',
         'app/Console/Commands/BillingReviewRemediationCommand.php',
         'app/ClubUnio/Services/LegacyBillingRecipientMigrationService.php',
         'lang/de/billing_recipients.php', 'lang/en/billing_recipients.php')
COMMAND = 'clubunio:remediate-billing-reviews'
MFA = ('app/ClubUnio/Http/PlatformOidcController.php', 'config/clubunio-role-mfa.php',
       'app/ClubUnio/Services/AccountSecurity.php', 'app/ClubUnio/Services/KeycloakMobileAssurance.php',
       'app/ClubUnio/Services/KeycloakWebAssurance.php', 'app/ClubUnio/Services/RoleMfaPolicy.php')


def require(ok, message):
    if not ok:
        raise RuntimeError(message)


def digest(data):
    return hashlib.sha256(data).hexdigest()


def root_file(path, pin=None):
    require(path.is_absolute() and path.is_relative_to(Path('/root')) and path == path.resolve(strict=True), 'Canonical private /root file required')
    require(not any(p.is_symlink() for p in [path, *path.parents]), 'Artifact symlink refused')
    s = path.stat()
    require(stat.S_ISREG(s.st_mode) and s.st_uid == 0 and s.st_nlink == 1 and not s.st_mode & 0o077, 'Root-private regular file required')
    if pin is not None:
        require(re.fullmatch('[0-9a-f]{64}', pin) and digest(path.read_bytes()) == pin, 'Artifact hash mismatch')


def normalize(data):
    require(0 < len(data) <= 4 * 1024 * 1024 and b'\0' not in data, 'Invalid source size/type')
    data.decode('utf-8', errors='strict')
    value = data.replace(b'\r\n', b'\n').replace(b'clubora.', b'clubunio.')
    require(b'\r' not in value and not value.startswith(b'\xef\xbb\xbf') and value.endswith(b'\n'), 'Invalid source encoding')
    return value


def load_helpers(path, pin):
    root_file(path, pin)
    source = path.read_bytes()
    require(digest(source) == pin, 'Helper changed during read')
    h = types.ModuleType('sealed_remediation_helpers')
    h.__file__ = str(path)
    exec(compile(source, str(path), 'exec'), h.__dict__)
    require(tuple(h.PROTECTED) == ('.env','composer.json','composer.lock') and len(h.MIGRATIONS) == 6
            and h.MIGRATIONS[-1] == '2026_11_30_020060_automatic_team_planning'
            and h.LEDGER.count('count($rows)!==6') == 1, 'Unexpected sealed helper contract')
    # Local query copy only; no old validator/global/file is modified.
    ledger = h.LEDGER.replace('count($rows)!==6', 'count($rows)!==7').replace('Exact six migrations required','Exact seven migrations required')
    migrations = [*h.MIGRATIONS, '2026_11_30_020070_representative_billing']
    return h, ledger, migrations


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--bundle', type=Path, required=True)
    parser.add_argument('--manifest-sha256', required=True)
    parser.add_argument('--helpers', type=Path, required=True)
    parser.add_argument('--helpers-sha256', required=True)
    mode = parser.add_mutually_exclusive_group()
    mode.add_argument('--apply', action='store_true')
    mode.add_argument('--dry-run', action='store_true')
    parser.add_argument('--preflight', type=Path)
    parser.add_argument('--preflight-sha256')
    args = parser.parse_args()
    require(os.geteuid() == 0 and socket.getfqdn() == 'svs-pi-server', 'Root on exact DEV Pi only')
    os.umask(0o077)
    h, ledger, migrations = load_helpers(args.helpers, args.helpers_sha256)
    h.identity()  # Original three mandatory protected files; optional MFA absence stays allowed.
    root_file(args.bundle)
    with tarfile.open(args.bundle, 'r:') as archive:
        members = archive.getmembers()
        require(len(members) == 6 and len({m.name for m in members}) == 6
                and all(m.isfile() and 0 < m.size <= 4 * 1024 * 1024 for m in members), 'Exactly six regular tar entries required')
        blobs = {m.name: archive.extractfile(m).read() for m in members}
    require(set(blobs) == {'manifest.json', *['after/' + p for p in PATHS]}, 'Exact five-path archive allowlist required')
    require(re.fullmatch('[0-9a-f]{64}', args.manifest_sha256) and digest(blobs['manifest.json']) == args.manifest_sha256, 'Manifest pin mismatch')
    m = h.read_json(blobs['manifest.json'])
    require(set(m) == {'version','task','environment','host','release','database','base','files'}
            and m['version'] == 1 and m['task'] == 'billing-review-remediation-20261130'
            and m['environment'] == 'dev' and m['host'] == 'svs-pi-server' and m['release'] == str(h.RELEASE)
            and m['database'] == 'clubunio_dev' and m['base'] == 'defe51d8' and len(m['files']) == 5, 'Exact remediation manifest required')
    entries = {}
    for entry in m['files']:
        require(set(entry) == {'path','before_sha256','after_sha256'} and entry['path'] in PATHS
                and entry['path'] not in entries, 'Invalid/duplicate source entry')
        p = h.runtime_path(entry['path'])
        require((entry['before_sha256'] is None) == (p in PATHS[:2]), 'Only the exact two new sources may be absent')
        require(entry['before_sha256'] is None or re.fullmatch('[0-9a-f]{64}', entry['before_sha256']), 'Invalid HEAD before pin')
        after = blobs['after/' + p]
        require(after == normalize(after) and digest(after) == entry['after_sha256'], 'After source hash/encoding mismatch')
        entries[p] = entry

    def flags_and_ledger():
        h.identity()
        code = h.CONFIG_GUARD + r'''
if(($c['clubunio-representatives']['enabled']??null)!==true || ($c['clubunio-representatives']['tenant_ids']??null)!==[4])throw new RuntimeException('Representatives must remain true for tenant 4 only');
'''
        h.run([h.PHP, '-r', code, str(h.RELEASE / h.CONFIG)])
        h.run([h.PHP, '-r', ledger, str(h.RELEASE / h.CONFIG)], data=json.dumps(migrations).encode())

    protected_paths = tuple(dict.fromkeys([*h.PROTECTED, *MFA, h.CONFIG, h.ROUTES,
                                          'bootstrap/cache/services.php','bootstrap/cache/packages.php']))
    def protected():
        return {p: h.sha(h.RELEASE / p) for p in protected_paths}

    flags_and_ledger()
    h.no_links(HOME)
    HOME.mkdir(parents=True, exist_ok=True, mode=0o700)
    require(HOME.stat().st_uid == 0 and not HOME.stat().st_mode & 0o077, 'Private remediation evidence directory required')
    home = HOME / args.manifest_sha256
    h.no_links(home)
    home.mkdir(mode=0o700, exist_ok=True)
    require(home.stat().st_uid == 0 and not home.stat().st_mode & 0o077, 'Private manifest directory required')
    h.no_links(h.HOME)
    h.no_links(h.HOME / '.lock')
    require(h.HOME.is_dir() and h.HOME.stat().st_uid == 0 and not h.HOME.stat().st_mode & 0o077, 'Private sealed lock directory required')
    import fcntl
    with (h.HOME / '.lock').open('a+b') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        if not args.apply:
            require(args.preflight is None and args.preflight_sha256 is None, 'Preflight cannot consume apply approval')
            guard = protected()
            patch = []
            for p in PATHS:
                target = h.RELEASE / p
                if entries[p]['before_sha256'] is None:
                    require(h.sha(target) is None, 'New file already exists; no overwrite')
                else:
                    require(h.sha(target) is not None and digest(normalize(target.read_bytes())) == entries[p]['before_sha256'], 'Existing DEV file differs from normalized HEAD defe51d8: ' + p)
                    patch.extend(difflib.unified_diff(target.read_bytes().replace(b'\r\n',b'\n').decode().splitlines(True),
                                 blobs['after/' + p].decode().splitlines(True), fromfile='a/' + p, tofile='b/' + p, n=3))
            payload = {'delta.patch': ''.join(patch).encode(), **{'new/' + p: blobs['after/' + p] for p in PATHS[:2]}}
            previous = set(home.glob('preflight-*/evidence.json'))
            with contextlib.redirect_stdout(io.StringIO()):
                h.preflight(args, {'tracked': list(PATHS[2:]), 'new': list(PATHS[:2])}, payload, list(PATHS), home)
            proofs = set(home.glob('preflight-*/evidence.json')) - previous
            require(len(proofs) == 1 and protected() == guard, 'Preflight changed protected state or produced no unique proof')
            proof_path = next(iter(proofs))
            proof = h.read_json(proof_path.read_bytes())
            require(proof['candidate'] == {p: entries[p]['after_sha256'] for p in PATHS}, 'Candidate is not exact reviewed after source')
            proof.update({'helpers_sha256': args.helpers_sha256, 'protected_hashes': guard, 'task': m['task']})
            h.write_json(proof_path, proof)
            print(json.dumps({'preflight': str(proof_path), 'preflight_sha256': digest(proof_path.read_bytes()), 'files': 5, 'active_changed': False}))
            return

        require(args.preflight is not None and args.preflight_sha256, 'Apply requires pinned preflight')
        root_file(args.preflight, args.preflight_sha256)
        require(args.preflight.is_relative_to(home) and args.preflight.name == 'evidence.json', 'Foreign preflight')
        proof = h.read_json(args.preflight.read_bytes())
        require(proof.get('task') == m['task'] and proof['helpers_sha256'] == args.helpers_sha256
                and proof['manifest_sha256'] == args.manifest_sha256 and proof.get('metadata_roundtrip_tested') is True, 'Preflight inputs changed')
        require(protected() == proof['protected_hashes'] and h.snapshot(list(PATHS)) == proof['baseline']
                and h.metadata_snapshot(list(PATHS)) == proof['baseline_metadata'], 'Source/protected metadata changed since preflight')
        candidate = args.preflight.parent / 'candidate'
        require(proof['candidate'] == {p: entries[p]['after_sha256'] for p in PATHS}
                and all(h.sha(candidate / p) == entries[p]['after_sha256'] for p in PATHS), 'Candidate changed')
        backup = home / 'before'
        require(not backup.exists() and not (home / 'complete.json').exists(), 'No apply/backup reuse')
        backup.mkdir(mode=0o700)
        metas = {}
        for p in PATHS[2:]:
            metas[p] = h.metadata(h.RELEASE / p)
            dest = backup / p
            dest.parent.mkdir(parents=True, exist_ok=True, mode=0o700)
            shutil.copyfile(h.RELEASE / p, dest)
        h.write_json(backup / 'metadata.json', metas)
        h.write_json(backup / 'protected-hashes.json', proof['protected_hashes'])
        down, owned, installed = h.maintenance_path(), None, []
        def artisan(*command):
            return h.run(['runuser','-u','www-data','--',h.PHP,str(h.RELEASE / 'artisan'),*command], cwd=h.RELEASE)
        try:
            flags_and_ledger()
            require(protected() == proof['protected_hashes'] and h.snapshot(list(PATHS)) == proof['baseline']
                    and h.metadata_snapshot(list(PATHS)) == proof['baseline_metadata'] and not down.exists(), 'Concurrent state/maintenance change')
            artisan('down','--retry=60')
            owned = h.sha(down)
            require(owned is not None, 'Owned maintenance not established')
            for p in PATHS:
                require(h.CURRENT.resolve(strict=True) == h.RELEASE and h.sha(h.RELEASE / p) == proof['baseline'][p], 'Concurrent source change')
                h.install(candidate / p, h.RELEASE / p, metas[p] if p in metas else h.new_metadata(0o640))
                installed.append(p)
            commands = artisan('list','--raw','--no-ansi','--no-interaction').decode()
            require(COMMAND in {line.split()[0] for line in commands.splitlines() if line.split()}, 'New command is not registered')
            require(protected() == proof['protected_hashes'] and all(h.sha(h.RELEASE / p) == entries[p]['after_sha256'] for p in PATHS), 'Protected/cache/source hash changed')
            require(h.sha(down) == owned and h.CURRENT.resolve(strict=True) == h.RELEASE, 'Maintenance ownership changed')
            h.run(['systemctl','reload','php8.3-fpm'])
            artisan('up')
        except BaseException:
            if owned is None or h.CURRENT.resolve(strict=True) != h.RELEASE or h.sha(down) != owned:
                h.write_json(home / 'rollback.json', {'automatic_cleanup': False, 'attention': 'Maintenance not owned; inspect manually', 'installed': installed})
                raise
            failures = []
            for p in reversed(installed):
                try:
                    require(h.sha(h.RELEASE / p) == entries[p]['after_sha256'], 'Concurrent source change during rollback')
                    if p in metas:
                        h.install(backup / p, h.RELEASE / p, metas[p])
                    else:
                        (h.RELEASE / p).unlink()
                except BaseException:
                    failures.append(p)
            if protected() != proof['protected_hashes']:
                failures.append('protected/cache changed externally; not overwritten')
            if not failures:
                h.run(['systemctl','reload','php8.3-fpm'])
                artisan('up')
            h.write_json(home / 'rollback.json', {'restored': not failures, 'attention': failures, 'caches_written': False})
            raise
        result = {'task': m['task'], 'manifest_sha256': args.manifest_sha256, 'helpers_sha256': args.helpers_sha256,
                  'source_hashes': proof['candidate'], 'protected_hashes': proof['protected_hashes'], 'command_registered': COMMAND,
                  'config_env_routes_caches_unchanged': True, 'data_repair_executed': False, 'flags_changed': False}
        h.write_json(home / 'complete.json', result)
        print(json.dumps({'complete': str(home / 'complete.json'), 'sha256': digest((home / 'complete.json').read_bytes()), 'files': 5}))


if __name__ == '__main__':
    main()
