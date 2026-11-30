"""Add only the two canonical role constants to the hash-pinned older DEV service."""
import hashlib
import os
from pathlib import Path
import socket
import types

BEFORE = '0444f386a2d48679390e9dbdba06736e7365a26b58d623b087414b50caf1ab2d'
HELPER_SHA = '92870704c2f1fccce5663bb955c56713cc8eeeefc923cd21debd84d9fd46f060'


def main():
    if os.geteuid() != 0 or socket.getfqdn() != 'svs-pi-server':
        raise RuntimeError('Exact root DEV Pi required')
    os.umask(0o077)
    helper = Path('/root/deploy-club-requirements.py')
    raw = helper.read_bytes()
    if hashlib.sha256(raw).hexdigest() != HELPER_SHA:
        raise RuntimeError('Sealed helper changed')
    h = types.ModuleType('sealed_billing_compatibility_helpers')
    h.__file__ = str(helper)
    exec(compile(raw, str(helper), 'exec'), h.__dict__)
    h.private_file(helper)
    h.identity()
    target = h.RELEASE / 'app/ClubUnio/Services/ModulePermissionService.php'
    h.require(h.sha(target) == BEFORE, 'Exact reviewed DEV permission baseline required')
    before = target.read_bytes()
    marker = b'final class ModulePermissionService\n{\n'
    addition = (b"    public const TENANT_ADMIN_ROLE = 'admin';\n"
                b"    public const FULL_BACKOFFICE_ROLES = [self::TENANT_ADMIN_ROLE, 'office'];\n\n")
    h.require(before.count(marker) == 1 and b'FULL_BACKOFFICE_ROLES' not in before, 'Unexpected class contract')
    after = before.replace(marker, marker + addition, 1)
    h.require(after.replace(addition, b'', 1) == before, 'Existing permission logic changed')
    home = Path('/root/clubunio-releases/representative-billing-compatibility-20261130')
    h.no_links(home)
    h.require(not home.exists(), 'No compatibility reapply')
    home.mkdir(mode=0o700)
    (home / 'ModulePermissionService.before.php').write_bytes(before)
    candidate = home / 'ModulePermissionService.after.php'
    candidate.write_bytes(after)
    h.run([h.PHP, '-l', str(candidate)])
    meta = h.metadata(target)
    protected = {name: h.sha(h.RELEASE / name) for name in [*h.PROTECTED, h.CONFIG, h.ROUTES]}
    down = h.maintenance_path()
    ownership = None
    installed = False
    def artisan(*command):
        return h.run(['runuser', '-u', 'www-data', '--', h.PHP, str(h.RELEASE / 'artisan'), *command], cwd=h.RELEASE)
    try:
        h.require(h.sha(target) == BEFORE and not down.exists(), 'Concurrent source or maintenance change')
        artisan('down', '--retry=60')
        ownership = h.sha(down)
        h.require(ownership is not None, 'Maintenance not established')
        h.install(candidate, target, meta)
        installed = True
        h.require(all(h.sha(h.RELEASE / name) == pin for name, pin in protected.items()), 'Unrelated configuration changed')
        h.run(['systemctl', 'reload', 'php8.3-fpm'])
        h.require(h.sha(down) == ownership, 'Maintenance changed')
        artisan('up')
        result = {'applied': True, 'before_sha256': BEFORE, 'after_sha256': h.sha(target),
                  'constants_added': 2, 'existing_methods_unchanged': True, 'roles_or_grants_changed': False,
                  'config_or_routes_changed': False}
        h.write_json(home / 'complete.json', result)
        print(__import__('json').dumps(result))
    except BaseException:
        if ownership is not None and h.CURRENT.resolve(strict=True) == h.RELEASE and h.sha(down) == ownership:
            if installed:
                h.require(h.sha(target) == hashlib.sha256(after).hexdigest(), 'Concurrent permission change blocks restore')
                h.install(home / 'ModulePermissionService.before.php', target, meta)
            h.run(['systemctl', 'reload', 'php8.3-fpm'])
            artisan('up')
            h.write_json(home / 'rollback.json', {'restored': True})
        raise


if __name__ == '__main__':
    main()
