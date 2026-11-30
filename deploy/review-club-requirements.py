"""Emit a review manifest for the current task's runtime-only delta; never deploy."""
import importlib.util
import json
from pathlib import Path
import subprocess
import sys


ROOT = Path(__file__).resolve().parents[1]
DEFERRED_MFA = {
    'app/ClubUnio/Http/PlatformOidcController.php',
    'app/ClubUnio/Services/AccountSecurity.php',
    'app/ClubUnio/Services/KeycloakMobileAssurance.php',
    'app/ClubUnio/Services/KeycloakWebAssurance.php',
    'app/ClubUnio/Services/RoleMfaPolicy.php',
    'config/clubunio-role-mfa.php',
}
DEFERRED_REPRESENTATIVE_ADAPTERS = {
    'app/ClubUnio/Mobile/MobileAccess.php',
    'app/ClubUnio/Mobile/MobileInvoiceController.php',
    'app/ClubUnio/Mobile/MobileMemberData.php',
    'app/ClubUnio/Mobile/MobilePublicIntake.php',
}


def main():
    assert len(sys.argv) in (2, 3)
    output = Path(sys.argv[1]).absolute()
    assert output.is_relative_to(ROOT / 'storage' / 'app') and not output.exists()
    spec = importlib.util.spec_from_file_location('requirements_prepare', ROOT / 'deploy/prepare-club-requirements.py')
    prepare = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(prepare)
    def git(*args):
        return subprocess.run(['git', '--no-optional-locks', *args], cwd=ROOT,
                              capture_output=True, check=True).stdout
    head = git('rev-parse', 'HEAD').decode().strip()
    tracked = git('diff', '--name-only', '-z').decode().split('\0')
    new = git('ls-files', '--others', '--exclude-standard', '-z').decode().split('\0')
    flags = json.loads(Path(sys.argv[2]).read_text(encoding='utf-8')) if len(sys.argv) == 3 else None
    prepare.validate_flags(flags)
    review = {'version': 1, 'tracked': [], 'new': [], 'config_flags': flags}
    for kind, paths in [('tracked', tracked), ('new', new)]:
        for name in sorted(set(paths)):
            if not name or name in DEFERRED_MFA | DEFERRED_REPRESENTATIVE_ADAPTERS:
                continue
            try:
                prepare.runtime_path(name)
            except RuntimeError:
                continue
            source = ROOT / name
            assert source.is_file() and not source.is_symlink()
            current = prepare.normalize(source.read_bytes())
            if kind == 'tracked':
                before = prepare.normalize(git('show', head+':'+name))
                if before != current:
                    review[kind].append({'path': name, 'head_sha256': prepare.digest(before),
                                         'current_sha256': prepare.digest(current)})
            else:
                review[kind].append({'path': name, 'sha256': prepare.digest(current)})
    assert git('rev-parse', 'HEAD').decode().strip() == head
    assert review['tracked'] or review['new']
    output.parent.mkdir(parents=True, exist_ok=True)
    content = prepare.json_bytes(review)
    output.write_bytes(content)
    print(json.dumps({'review_only': True, 'head': head, 'deferred_mfa': sorted(DEFERRED_MFA),
                      'deferred_representative_adapters': sorted(DEFERRED_REPRESENTATIVE_ADAPTERS), 'sha256': prepare.digest(content),
                      'manifest': str(output), 'files': [r['path'] for k in ['tracked', 'new'] for r in review[k]]}, indent=2))


if __name__ == '__main__':
    main()
