"""DEV ONLY. Default: inactive candidate/preflight, no active source/cache/flag changes.

Prepared artifacts come from prepare-club-requirements.py and are individually
reviewed/pinned. This script never connects over SSH, migrates a DB, edits .env,
starts queues/schedulers, enables MFA, or accepts Stage/PROD/alternate releases.

Later manual preflight:
  --bundle /root/<reviewed>.tar --manifest-sha256 <pin> [--dry-run]
Later separately reviewed apply additionally REQUIRES:
  --apply --preflight /root/.../evidence.json --preflight-sha256 <pin>
  --flags /root/<explicit-plan>.json --flags-sha256 <pin>
The flag JSON must equal the full config_flags plan sealed in the manifest.
Flags affect only the cached config, not .env; a later config:cache needs separate
review of durable configuration (not an automatic activation/durability approval).
Existing root-private DEV rollback keys only; never generate or import a VPS key.
Existing instance-specific config is retained.
Representatives must remain disabled for this release until separate adapter review.
Metadata uses native POSIX ownership/modes and system.posix_acl_access xattrs
(base64 in the root-private backup). No getfacl/setfacl/apt dependency. Only new
task-owned directories have inherited ACLs cleared; existing directories are untouched.
Apply builds view:cache under maintenance; rollback clears compiled views after
restoring sources/caches. No real HTTP/provider/notification checks or workers.
"""

import argparse
import base64
import hashlib
import json
import os
from pathlib import Path, PurePosixPath
import re
import shutil
import socket
import stat
import subprocess
import tarfile
import tempfile


CURRENT = Path("/var/www/svs-laravel/current")
RELEASE = Path("/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1")
STORAGE = Path("/var/www/svs-laravel/shared/storage")
HOME = Path("/root/clubunio-releases/club-requirements-20261130")
KEY = Path("/root/clubunio-backups/master.key")
FALLBACK_KEY = Path("/root/clubunio-releases/app-module-releases-20261130/rollback.key")
PHP = "/usr/bin/php"
CONFIG = "bootstrap/cache/config.php"
ROUTES = "bootstrap/cache/routes-v7.php"
PROTECTED = (".env", "composer.json", "composer.lock")
ACCESS_ACL = 'system.posix_acl_access'
DEFAULT_ACL = 'system.posix_acl_default'
FEATURES = ("clubunio-representatives", "clubunio-chat-groups",
            "clubunio-event-eligibility", "clubunio-team-material", "automatic_planning")
MIGRATIONS = [
    "2026_11_30_020010_member_representatives", "2026_11_30_020020_club_chat_groups",
    "2026_11_30_020030_contribution_basis", "2026_11_30_020040_event_eligibility",
    "2026_11_30_020050_team_material", "2026_11_30_020060_automatic_team_planning",
]

# No Laravel bootstrap: inspect cached identity and query only the six owner ledger rows.
CONFIG_GUARD = r'''
$c=require $argv[1]; $d=$c['database']['connections']['clubunio']??[];
if(($c['app']['url']??null)!=='https://dev.clubunio.ch'
 ||($d['driver']??null)!=='pgsql'||($d['database']??null)!=='clubunio_dev'
 ||($d['username']??null)!=='clubunio_dev_app'
 ||($d['host']??null)!=='clubunio.com;hostaddr=127.0.0.1'
 ||(string)($d['port']??'')!=='15432'||($d['sslmode']??null)!=='verify-full'
 ||($c['clubunio-role-mfa']['enabled']??false)!==false) throw new RuntimeException('DEV identity/MFA guard');
'''
LEDGER = CONFIG_GUARD + r'''
$dsn='pgsql:host='.$d['host'].';port='.$d['port'].';dbname=clubunio_dev;sslmode=verify-full;connect_timeout=5';
foreach(['sslrootcert','sslcert','sslkey'] as $k) if(!empty($d[$k]))$dsn.=';'.$k.'='.$d[$k];
$p=new PDO($dsn,$d['username'],$d['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$p->beginTransaction(); $p->exec('SET TRANSACTION READ ONLY');
$p->exec("SET LOCAL statement_timeout='5s'");
$i=$p->query('SELECT current_database() AS db,current_user AS role')->fetch(PDO::FETCH_ASSOC);
if($i['db']!=='clubunio_dev'||$i['role']!=='clubunio_dev_app')throw new RuntimeException('Actual DB identity');
$rows=$p->query("SELECT migration,batch FROM clubunio.migrations WHERE migration LIKE '2026_11_30_0200%' ORDER BY migration")->fetchAll(PDO::FETCH_ASSOC);
$expected=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
if(array_column($rows,'migration')!==$expected||count($rows)!==6)throw new RuntimeException('Exact six migrations required');
foreach($rows as $row)if((int)$row['batch']<1)throw new RuntimeException('Invalid migration ledger batch');
$p->commit(); echo json_encode(['database'=>'clubunio_dev','migrations'=>array_column($rows,'migration')]);
'''
WRITE_CONFIG = CONFIG_GUARD + r'''
$plan=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
foreach($plan as $key=>$value){[$section,$field]=explode('.',$key,2);$c[$section][$field]=$value;}
if(($c['clubunio-role-mfa']['enabled']??null)!==false)throw new RuntimeException('MFA must remain false');
if(($c['clubunio-representatives']['enabled']??null)!==false)throw new RuntimeException('Representatives must remain false');
if(file_put_contents($argv[2],'<?php return '.var_export($c,true).';'.PHP_EOL,LOCK_EX)===false)throw new RuntimeException('Config candidate write failed');
'''
CHECK_FLAGS = CONFIG_GUARD + r'''
$p=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
foreach($p as $k=>$v){[$s,$f]=explode('.',$k,2);if(($c[$s][$f]??null)!==$v)throw new RuntimeException('Flag mismatch');}
'''


def require(condition, message):
    if not condition:
        raise RuntimeError(message)


def digest(data):
    return hashlib.sha256(data).hexdigest()


def no_duplicate_keys(pairs):
    result = {}
    for key, value in pairs:
        require(key not in result, "Duplicate JSON key")
        result[key] = value
    return result


def read_json(data):
    return json.loads(data, object_pairs_hook=no_duplicate_keys)


def write_json(path, value):
    path.write_text(json.dumps(value, sort_keys=True, indent=2) + "\n", encoding="utf-8")
    path.chmod(0o600)


def run(args, data=None, cwd=None):
    result = subprocess.run(args, input=data, cwd=cwd, capture_output=True, timeout=180, check=False,
                            env={"PATH": "/usr/sbin:/usr/bin:/sbin:/bin", "HOME": "/root", "LC_ALL": "C"})
    require(result.returncode == 0, "Command failed: " + Path(args[0]).name + " (private evidence retained)")
    return result.stdout


def no_links(path):
    require(not any(p.is_symlink() for p in [path, *path.parents]), "Symlink path refused: " + str(path))


def sha(path):
    no_links(path)
    if not path.exists():
        return None
    s = path.stat()
    require(stat.S_ISREG(s.st_mode) and s.st_nlink == 1, "Nonregular/hardlinked file refused")
    return digest(path.read_bytes())


def private_file(path):
    no_links(path)
    require(path.is_absolute() and path == path.resolve(strict=True), "Canonical absolute private path required")
    require(path.is_file() and path.is_relative_to(Path('/root')), "Expected private /root file")
    s = path.stat()
    require(s.st_uid == 0 and s.st_nlink == 1 and s.st_mode & 0o077 == 0, "Root-private 0600 file required")


def encryption_key(primary=KEY, fallback=FALLBACK_KEY):
    # Existing DEV keys only. An unsafe primary is an error, never a reason to bypass validation.
    key = primary if primary.exists() or primary.is_symlink() else fallback
    private_file(key)
    return key


def runtime_path(name):
    require(isinstance(name, str) and re.fullmatch(r"[A-Za-z0-9_./-]+", name), "Invalid runtime path")
    p = PurePosixPath(name)
    require(str(p) == name and not p.is_absolute() and ".." not in p.parts, "Noncanonical source path")
    require(not any(part.endswith('.') for part in p.parts), "Trailing-dot alias refused")
    require(not any(part.startswith('.') or part.lower() in {
        'vendor', 'storage', 'uploads', 'tests', 'node_modules', 'secrets', 'credentials'
    } for part in p.parts), "Non-runtime path")
    require(p.parts[0].lower() != 'mobile', "Standalone mobile repository refused")
    allowed = ((name.startswith(('app/', 'config/', 'routes/', 'lang/de/', 'lang/en/')) and name.endswith('.php'))
               or (name.startswith('resources/views/clubunio/') and name.endswith('.blade.php'))
               or (name.startswith('public/js/clubunio-') and name.endswith('.js')))
    require(allowed and 'secret' not in name.lower() and 'credential' not in name.lower(), "Source outside runtime allowlist")
    return name


def validate_flags(plan):
    expected = {'clubunio-role-mfa.enabled'} | {f + s for f in FEATURES for s in ('.enabled', '.tenant_ids')}
    require(isinstance(plan, dict) and set(plan) == expected, "Complete explicit flag plan required")
    require(plan['clubunio-role-mfa.enabled'] is False, "Role MFA MUST remain false")
    require(plan['clubunio-representatives.enabled'] is False, "Representatives MUST remain false until separate adapter review")
    for feature in FEATURES:
        enabled, tenants = plan[feature + '.enabled'], plan[feature + '.tenant_ids']
        require(type(enabled) is bool and isinstance(tenants, list), "Invalid flag types")
        require(all(type(i) is int and 0 < i < 2**53 for i in tenants) and len(set(tenants)) == len(tenants), "Invalid tenant IDs")
        require(not enabled or tenants, "Enabled flag needs explicitly selected tenants")


def maintenance_path(release=RELEASE, shared_storage=STORAGE):
    """Only this reviewed symlink is allowed; all later down-file operations are canonical."""
    no_links(release)
    no_links(shared_storage)
    storage_link = release / 'storage'
    require(storage_link.is_symlink() and storage_link.resolve(strict=True) == shared_storage,
            "Expected exact shared/storage symlink")
    require(shared_storage.is_dir(), "Shared storage missing")
    down = shared_storage / 'framework/down'
    no_links(down)
    require(down.parent.is_dir(), "Canonical maintenance directory missing")
    return down


def identity():
    require(CURRENT.is_symlink() and CURRENT.resolve(strict=True) == RELEASE, "Current release differs; rereview fixed guard")
    no_links(RELEASE)
    require(RELEASE.is_dir() and not maintenance_path().exists(), "Inactive/maintenance release refused")
    for name in (*PROTECTED, CONFIG):
        require(sha(RELEASE / name) is not None, "Required protected file missing")
    # Never enable/relax MFA through a later environment reload either.
    values = re.findall(rb'^\s*(?:export\s+)?CLUBUNIO_ROLE_MFA_ENABLED\s*=\s*([^\r\n]*)',
                        (RELEASE / '.env').read_bytes(), flags=re.MULTILINE)
    require(len(values) <= 1 and all(v.strip().strip(b'\"\'').lower() in (b'false', b'0', b'off', b'no') for v in values),
            "Environment MFA flag must be absent or explicitly false")
    run([PHP, '-r', CONFIG_GUARD, str(RELEASE / CONFIG)])


def load_bundle(args):
    private_file(args.bundle)
    with tarfile.open(args.bundle, 'r:') as archive:
        members = archive.getmembers()
        require(len(members) <= 252 and all(m.isfile() and m.size <= 4 * 1024 * 1024 for m in members), "Unsafe archive")
        require(len({m.name for m in members}) == len(members) and sum(m.size for m in members) <= 64 * 1024 * 1024, "Duplicate/oversized archive")
        blobs = {m.name: archive.extractfile(m).read() for m in members}
    data = blobs.get('manifest.json', b'')
    require(digest(data) == args.manifest_sha256, "Manifest pin mismatch")
    m = read_json(data)
    require(set(m) == {'version','task','environment','host','release','database','head','review_sha256','tracked','new','migrations','config_flags','hashes'}, "Unexpected manifest fields")
    require(m['version'] == 1 and m['task'] == 'club-requirements-20261130' and m['environment'] == 'dev'
            and m['host'] == 'svs-pi-server' and m['release'] == str(RELEASE) and m['database'] == 'clubunio_dev'
            and m['migrations'] == MIGRATIONS, "Not the exact DEV task manifest")
    require(isinstance(m['tracked'], list) and isinstance(m['new'], list), "Explicit source lists required")
    paths = [runtime_path(p) for p in m['tracked'] + m['new']]
    require(0 < len(paths) <= 250 and len({p.casefold() for p in paths}) == len(paths), "Duplicate/unbounded source selection")
    expected = {'delta.patch'} | {'new/' + p for p in m['new']}
    require(set(m['hashes']) == expected and set(blobs) == expected | {'manifest.json'}, "Unexpected archive content")
    require(all(digest(blobs[p]) == m['hashes'][p] for p in expected), "Payload hash mismatch")
    patch = blobs['delta.patch'].decode('utf-8')
    require(re.findall(r'^--- a/(.+)$', patch, re.MULTILINE) == m['tracked']
            and re.findall(r'^\+\+\+ b/(.+)$', patch, re.MULTILINE) == m['tracked']
            and not re.search(r'^(?:\*\*\* |Index:|diff |GIT binary)', patch, re.MULTILINE), "Patch path mismatch")
    if m['config_flags'] is not None:
        validate_flags(m['config_flags'])
    return m, blobs, paths


def snapshot(paths):
    return {p: sha(RELEASE / p) for p in [*paths, *PROTECTED, CONFIG, ROUTES]}


def preflight(args, manifest, blobs, paths, home):
    encryption_key()  # Check availability/permissions only; never print or read key content here.
    for binary in ('patch', 'openssl', 'runuser', 'systemctl'):
        require(shutil.which(binary, path='/usr/sbin:/usr/bin:/sbin:/bin'), 'Missing required local binary: ' + binary)
    work = Path(tempfile.mkdtemp(prefix='preflight-', dir=home))
    candidate = work / 'candidate'
    candidate.mkdir(mode=0o700)
    before = snapshot(paths)
    before_metadata = metadata_snapshot(paths)
    # Exercise native restore/verification ONLY on a root-private disposable inode.
    # Includes every distinct original ACL/mode/owner plus the new-file fallback.
    probe = work / 'metadata-probe'
    probe.write_bytes(b'metadata round-trip only\n')
    plans = [meta for meta in before_metadata.values() if meta is not None] + [new_metadata(0o640)]
    unique = {json.dumps(meta, sort_keys=True): meta for meta in plans}
    for meta in unique.values():
        restore_metadata(probe, meta)
    probe.unlink()
    directory_probe = work / 'directory-probe'
    directory_probe.mkdir(mode=0o700)
    initialize_new_directory(directory_probe)
    directory_probe.rmdir()
    for p in paths:
        target = candidate / p
        target.parent.mkdir(parents=True, exist_ok=True, mode=0o700)
        if p in manifest['tracked']:
            require(before[p] is not None, "Tracked instance file missing: " + p)
            target.write_bytes((RELEASE / p).read_bytes().replace(b'\r\n', b'\n'))
        else:
            require(before[p] is None, "Existing instance variant will NOT be overwritten: " + p)
            target.write_bytes(blobs['new/' + p])
    patch = work / 'delta.patch'
    patch.write_bytes(blobs['delta.patch'])
    if manifest['tracked']:
        command = ['patch', '--batch', '--forward', '--fuzz=0', '--no-backup-if-mismatch', '-p1', '-i', str(patch)]
        run([*command, '--dry-run'], cwd=candidate)
        run(command, cwd=candidate)
    for p in paths:
        target = candidate / p
        require(sha(target) is not None, "Candidate path missing")
        if p.endswith('.php'):
            run([PHP, '-l', str(target)])
        else:
            # The isolated candidate has no package.json declaring browser ES modules.
            run(['/usr/bin/node', '--input-type=module', '--check'], data=target.read_bytes())
    identity()
    require(snapshot(paths) == before, "Active source/cache changed during preflight")
    require(metadata_snapshot(paths) == before_metadata, "Active metadata changed during preflight")
    evidence = {'version': 1, 'manifest_sha256': args.manifest_sha256, 'release': str(RELEASE),
                'baseline': before, 'candidate': {p: sha(candidate / p) for p in paths},
                'metadata_backend': 'native-posix-xattr-v1', 'baseline_metadata': before_metadata,
                'metadata_roundtrip_tested': True,
                'ledger_checked': False, 'flags_applied': False}
    proof = work / 'evidence.json'
    write_json(proof, evidence)
    print(json.dumps({'preflight_only': True, 'evidence': str(proof), 'preflight_sha256': digest(proof.read_bytes()),
                      'files': len(paths), 'active_unchanged': True, 'apply_requires_separate_owner_ledger_and_flag_plan': True}))


def xattr_names(path):
    require(all(callable(getattr(os, name, None)) for name in ('listxattr', 'getxattr', 'setxattr', 'removexattr')),
            'Native POSIX xattr APIs required; no ACL is silently ignored')
    # Any permission/filesystem error is fatal, not equivalent to "no ACL".
    return os.listxattr(path, follow_symlinks=False)


def access_acl(path):
    if ACCESS_ACL not in xattr_names(path):
        return None
    raw = os.getxattr(path, ACCESS_ACL, follow_symlinks=False)
    require(0 < len(raw) <= 65536, 'Invalid access ACL size')
    return base64.b64encode(raw).decode('ascii')


def metadata(path):
    no_links(path)
    s = path.stat()
    require(stat.S_ISREG(s.st_mode) or stat.S_ISDIR(s.st_mode), 'Non-POSIX source metadata refused')
    return {'uid': s.st_uid, 'gid': s.st_gid, 'mode': stat.S_IMODE(s.st_mode),
            'acl_access_b64': access_acl(path)}


def metadata_snapshot(paths):
    return {p: metadata(RELEASE / p) if sha(RELEASE / p) is not None else None
            for p in [*paths, CONFIG, ROUTES]}


def new_metadata(mode):
    import grp

    require(mode in (0o640, 0o750), 'Unexpected new source mode')
    return {'uid': 0, 'gid': grp.getgrnam('www-data').gr_gid, 'mode': mode, 'acl_access_b64': None}


def restore_metadata(path, meta):
    no_links(path)
    require(set(meta) == {'uid', 'gid', 'mode', 'acl_access_b64'}, 'Unsupported metadata backup; rerun preflight')
    require(all(type(meta[key]) is int and meta[key] >= 0 for key in ('uid', 'gid', 'mode'))
            and meta['mode'] <= 0o7777, 'Invalid POSIX metadata')
    raw = None
    if meta['acl_access_b64'] is not None:
        raw = base64.b64decode(meta['acl_access_b64'], validate=True)
        require(0 < len(raw) <= 65536, 'Invalid saved ACL')
    # chmod can rewrite the ACL mask: restore exact ACL bytes AFTER owner/mode.
    os.chown(path, meta['uid'], meta['gid'], follow_symlinks=False)
    os.chmod(path, meta['mode'], follow_symlinks=False)
    names = xattr_names(path)
    if raw is not None:
        os.setxattr(path, ACCESS_ACL, raw, follow_symlinks=False)
    elif ACCESS_ACL in names:
        # Temporary replacement inode may inherit a parent's default ACL. Never clear an original inode here.
        os.removexattr(path, ACCESS_ACL, follow_symlinks=False)
    require(metadata(path) == meta, 'UID/GID/mode/access ACL restoration verification failed')


def initialize_new_directory(directory):
    # Call only immediately after this task creates an inode, never on an existing instance directory.
    for name in (ACCESS_ACL, DEFAULT_ACL):
        if name in xattr_names(directory):
            os.removexattr(directory, name, follow_symlinks=False)
    restore_metadata(directory, new_metadata(0o750))
    require(DEFAULT_ACL not in xattr_names(directory), 'Unexpected inherited default ACL')


def install(source, target, meta):
    no_links(target)
    missing = []
    parent = target.parent
    while not parent.exists():
        require(parent.is_relative_to(RELEASE), "Directory outside fixed release")
        missing.append(parent)
        parent = parent.parent
    # Never change ownership, mode or ACLs of existing instance directories.
    for directory in reversed(missing):
        directory.mkdir(mode=0o750)
        initialize_new_directory(directory)
    fd, temp = tempfile.mkstemp(prefix='.requirements-', dir=target.parent)
    os.close(fd)
    tmp = Path(temp)
    try:
        shutil.copyfile(source, tmp)
        restore_metadata(tmp, meta)
        os.replace(tmp, target)
    finally:
        if tmp.exists():
            tmp.unlink()


def apply(args, manifest, paths, home):
    require(args.preflight and args.preflight_sha256 and args.flags and args.flags_sha256, "Apply needs separately pinned preflight AND explicit flags")
    private_file(args.preflight)
    private_file(args.flags)
    key = encryption_key()
    require(args.preflight.is_relative_to(home) and args.preflight.name == 'evidence.json', "Foreign preflight evidence")
    require(digest(args.preflight.read_bytes()) == args.preflight_sha256 and digest(args.flags.read_bytes()) == args.flags_sha256, "Approval file changed")
    proof, flags = read_json(args.preflight.read_bytes()), read_json(args.flags.read_bytes())
    validate_flags(flags)
    require(flags == manifest['config_flags'] and proof['manifest_sha256'] == args.manifest_sha256
            and proof['release'] == str(RELEASE) and proof['flags_applied'] is False, "Unreviewed apply/flag selection")
    require(proof.get('metadata_backend') == 'native-posix-xattr-v1' and proof.get('metadata_roundtrip_tested') is True,
            'Fresh native metadata preflight required')
    candidate = args.preflight.parent / 'candidate'
    require(set(proof['candidate']) == set(paths) and snapshot(paths) == proof['baseline'], "Stale source/config/route baseline")
    require(all(sha(candidate / p) == proof['candidate'][p] for p in paths), "Candidate changed since preflight")
    require(metadata_snapshot(paths) == proof['baseline_metadata'], 'UID/GID/mode/ACL changed since preflight')
    identity()
    ledger = json.loads(run([PHP, '-r', LEDGER, str(RELEASE / CONFIG)], data=json.dumps(MIGRATIONS).encode()))
    backup = home / 'before'
    require(not backup.exists() and not (home / 'complete.json').exists(), "Existing apply evidence; no overwrite/reapply")
    backup.mkdir(mode=0o700)
    metas = {}
    for p in [*paths, CONFIG, ROUTES]:
        if sha(RELEASE / p) is not None:
            metas[p] = metadata(RELEASE / p)
            require(metas[p] == proof['baseline_metadata'][p], 'Metadata changed during backup')
            if p != CONFIG:
                target = backup / p
                target.parent.mkdir(parents=True, exist_ok=True, mode=0o700)
                shutil.copyfile(RELEASE / p, target)
    config_backup = backup / 'config.php.enc'
    def cipher(data, decrypt=False):
        return run(['openssl', 'enc', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-pass', 'file:' + str(key),
                    *(['-d'] if decrypt else ['-salt'])], data=data)
    original_config = (RELEASE / CONFIG).read_bytes()
    config_backup.write_bytes(cipher(original_config))
    require(cipher(config_backup.read_bytes(), True) == original_config, "Encrypted rollback verification failed")
    write_json(backup / 'metadata.json', metas)
    config_candidate = home / 'config-candidate.php'
    run([PHP, '-r', WRITE_CONFIG, str(RELEASE / CONFIG), str(config_candidate)], data=json.dumps(flags).encode())
    config_candidate.chmod(0o600)
    run([PHP, '-l', str(config_candidate)])
    applied, maintenance_hash, cache_touched = [], None, False
    down = maintenance_path()
    def artisan(command):
        return run(['runuser', '-u', 'www-data', '--', PHP, str(RELEASE / 'artisan'), *command], cwd=RELEASE)
    try:
        require(snapshot(paths) == proof['baseline'], "Concurrent source/cache change before maintenance")
        require(metadata_snapshot(paths) == proof['baseline_metadata'], 'Concurrent metadata change before maintenance')
        require(not down.exists() and maintenance_path() == down, "Foreign maintenance/storage change")
        artisan(['down', '--retry=60'])
        maintenance_hash = sha(down)
        require(maintenance_hash is not None, "Maintenance not established")
        for p in paths:
            require(CURRENT.resolve(strict=True) == RELEASE and sha(RELEASE / p) == proof['baseline'][p], "Concurrent source change")
            meta = metas[p] if p in metas else new_metadata(0o640)
            install(candidate / p, RELEASE / p, meta)
            applied.append(p)
        require(sha(RELEASE / CONFIG) == proof['baseline'][CONFIG] and sha(RELEASE / ROUTES) == proof['baseline'][ROUTES], "Concurrent cache change")
        cache_touched = True
        install(config_candidate, RELEASE / CONFIG, metas[CONFIG])
        artisan(['route:cache'])
        require(sha(RELEASE / ROUTES) is not None, 'Expected fixed route cache was not generated')
        run([PHP, '-l', str(RELEASE / ROUTES)])
        if ROUTES in metas:
            route_candidate = home / 'route-candidate.php'
            route_candidate.write_bytes((RELEASE / ROUTES).read_bytes())
            install(route_candidate, RELEASE / ROUTES, metas[ROUTES])
        artisan(['view:cache'])
        require(all(sha(RELEASE / p) == proof['candidate'][p] for p in paths), "Installed source hash mismatch")
        require(all(sha(RELEASE / p) == proof['baseline'][p] for p in PROTECTED), "Private/Composer files changed")
        run([PHP, '-r', CHECK_FLAGS, str(RELEASE / CONFIG)], data=json.dumps(flags).encode())
        run([PHP, '-r', LEDGER, str(RELEASE / CONFIG)], data=json.dumps(MIGRATIONS).encode())
        require(sha(down) == maintenance_hash and CURRENT.resolve(strict=True) == RELEASE, "Maintenance/current changed")
        run(['systemctl', 'reload', 'php8.3-fpm'])
        write_json(home / 'validated-under-maintenance.json', {'manifest_sha256': args.manifest_sha256,
                   'source_hashes': proof['candidate'], 'mfa_enabled': False})
        artisan(['up'])
    except BaseException:
        # No established ownership: do not remove maintenance, clear caches or reload somebody else's runtime.
        if maintenance_hash is None or CURRENT.resolve(strict=True) != RELEASE or sha(down) != maintenance_hash:
            write_json(home / 'rollback.json', {'restored': False, 'automatic_cleanup': False,
                       'attention': 'Maintenance ownership not established or changed; manual inspection required',
                       'installed_by_this_run': applied, 'ddl_rolled_back': False})
            raise
        # Restore only our installed source; never overwrite somebody else's later edits.
        failures = []
        for p in reversed(applied):
            try:
                require(sha(RELEASE / p) == proof['candidate'][p], "Concurrent source change during rollback")
                if proof['baseline'][p] is None:
                    (RELEASE / p).unlink()
                else:
                    install(backup / p, RELEASE / p, metas[p])
            except BaseException:
                failures.append(p)
        if cache_touched:
            try:
                restored = home / 'restore-config.php'
                restored.write_bytes(cipher(config_backup.read_bytes(), True))
                install(restored, RELEASE / CONFIG, metas[CONFIG])
                restored.unlink()
                if proof['baseline'][ROUTES] is None:
                    if sha(RELEASE / ROUTES) is not None:
                        (RELEASE / ROUTES).unlink()
                else:
                    install(backup / ROUTES, RELEASE / ROUTES, metas[ROUTES])
            except BaseException:
                failures.append('config/route cache')
        try:
            require(maintenance_path() == down and sha(down) == maintenance_hash, "Maintenance ownership lost")
            if not failures:
                artisan(['view:clear'])
                run(['systemctl', 'reload', 'php8.3-fpm'])
                artisan(['up'])
        except BaseException:
            failures.append('runtime/maintenance')
        write_json(home / 'rollback.json', {'restored': not failures, 'attention': failures,
                   'maintenance_retained_on_failure': True, 'ddl_rolled_back': False})
        raise
    # Once opened, an evidence-write/closed-stdout error must never trigger a live source rollback.
    write_json(home / 'complete.json', {'environment': 'dev', 'release': str(RELEASE), 'manifest_sha256': args.manifest_sha256,
               'preflight_sha256': args.preflight_sha256, 'flags_sha256': args.flags_sha256, 'migrations': ledger['migrations'],
               'source_hashes': proof['candidate'], 'private_unchanged': True, 'mfa_enabled': False})
    print(json.dumps({'applied': True, 'environment': 'dev', 'files': len(paths), 'mfa_enabled': False}))


def main():
    import fcntl

    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--bundle', type=Path, required=True)
    parser.add_argument('--manifest-sha256', required=True)
    mode = parser.add_mutually_exclusive_group()
    mode.add_argument('--apply', action='store_true')
    mode.add_argument('--dry-run', action='store_true')
    parser.add_argument('--preflight', type=Path)
    parser.add_argument('--preflight-sha256')
    parser.add_argument('--flags', type=Path)
    parser.add_argument('--flags-sha256')
    args = parser.parse_args()
    require(os.geteuid() == 0 and socket.getfqdn() == 'svs-pi-server', 'Root on svs-pi-server ONLY; no Stage/PROD')
    require(re.fullmatch(r'[0-9a-f]{64}', args.manifest_sha256), 'Exact reviewed manifest digest required')
    os.umask(0o077)
    no_links(HOME)
    HOME.mkdir(parents=True, exist_ok=True, mode=0o700)
    require(HOME.stat().st_uid == 0 and HOME.stat().st_mode & 0o077 == 0, 'Private evidence directory required')
    with (HOME / '.lock').open('a+b') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        identity()
        manifest, blobs, paths = load_bundle(args)
        home = HOME / args.manifest_sha256
        no_links(home)
        home.mkdir(mode=0o700, exist_ok=True)
        require(home.stat().st_uid == 0 and home.stat().st_mode & 0o077 == 0, 'Root-private artifact directory required')
        if args.apply:
            apply(args, manifest, paths, home)
        else:
            require(not any([args.preflight, args.preflight_sha256, args.flags, args.flags_sha256]), 'Preflight never consumes/applies flags')
            preflight(args, manifest, blobs, paths, home)


if __name__ == '__main__':
    main()
