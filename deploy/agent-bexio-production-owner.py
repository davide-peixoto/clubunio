"""Exact Bexio invoice rollout; PROD activation only with a fresh release-gate ticket."""
import base64
import hashlib
import json
import os
from pathlib import Path
import shutil
import socket
import subprocess
import sys
import time

NAMES = ['app/ClubUnio/Assistant/' + name + '.php' for name in
         ['AssistantBexioEnvironment', 'AssistantBexioCompanyClient', 'AssistantBexioTransfer', 'AssistantProvider']]
NAMES += ['app/ClubUnio/Services/BexioInvoiceVerification.php', 'config/clubunio-assistant-bexio.php',
          'lang/de/assistant_bexio.php', 'lang/en/assistant_bexio.php',
          'tools/agent-billing-native-qa.php', 'tools/agent-bexio-production-qa.php']


def main():
    import pwd
    assert os.geteuid() == 0 and len(sys.argv) == 4 and socket.getfqdn() == 'vps.clubunio.com'
    env, manifest_name, pin = sys.argv[1:]
    assert env in ['stage', 'prod']
    gate = '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
    if env == 'prod':
        ticket = os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET')
        assert ticket, 'Fresh reviewed release ticket required'
        subprocess.run(['/usr/bin/python3', gate, 'authorize', '--ticket', ticket, '--command-json',
                        json.dumps(['/usr/bin/python3', str(Path(__file__).resolve()), *sys.argv[1:]])], check=True, capture_output=True)
    manifest = Path(manifest_name)
    assert hashlib.sha256(manifest.read_bytes()).hexdigest() == pin
    m = json.loads(manifest.read_text())
    assert m['target'] == env and set(m['files']) == set(NAMES) == set(m['before'])
    root = Path('/home/runcloud/webapps/ClubUnio' + env.capitalize())
    actor = 'clubunio-' + env
    php = '/RunCloud/Packages/php83rc/bin/php'
    os.umask(0o077)
    home = Path('/root/clubunio-releases/agent-bexio-invoice-' + env + '-' + str(time.time_ns()))
    home.mkdir(mode=0o700)

    def sha(path):
        return hashlib.sha256(path.read_bytes()).hexdigest() if path.is_file() else None

    def run(args, runtime=False, data=None):
        r = subprocess.run((['runuser', '-u', actor, '--'] if runtime else []) + args, cwd=root, capture_output=True, input=data)
        if r.returncode:
            (home / 'private-error.log').write_bytes(r.stdout + r.stderr)
            raise RuntimeError('Native check failed; private diagnostic retained')
        return r.stdout

    protected = m['protected_before']
    assert all(sha(root / n) == h for n, h in protected.items()), 'Concurrent protected configuration change'
    files = {n: base64.b64decode(v) for n, v in m['files'].items()}
    assert all(sha(root / n) == h for n, h in m['before'].items()), 'Concurrent source change'
    config_names = ['.env', 'bootstrap/cache/config.php'] if env == 'prod' else []
    assert set(m['configuration']) == set(config_names)
    dml = m.get('parameter_changes')
    if dml:
        assert env == 'prod' and dml['rows'] == 3
        for key in ['apply', 'restore']:
            candidate = Path(dml[key]['candidate'])
            assert not candidate.is_symlink() and candidate.resolve().is_relative_to(manifest.parent.resolve())
            assert sha(candidate) == dml[key]['sha256']
        admin = int(dml['actor_id'])
        auth = "require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();$t=App\\ClubUnio\\Models\\Tenant::where('slug','sv-sissach')->sole();$a=App\\ClubUnio\\Models\\Account::findOrFail(" + str(admin) + ");abort_unless((int)$t->id===12&&$a->active&&!$a->api_only&&App\\ClubUnio\\Services\\BexioConnectionService::canManage($a,$t)&&$a->hasUnrestrictedBackofficeAccess($t),403);"
        run([php, '-r', auth], True)
    for n, info in m['configuration'].items():
        p = Path(info['candidate'])
        assert not p.is_symlink() and p.resolve().is_relative_to(manifest.parent.resolve())
        assert sha(p) == info['sha256']
        files[n] = p.read_bytes()
    metadata = {}
    for n, content in files.items():
        dest = root / n
        assert dest.parent.is_dir() and dest.resolve().is_relative_to(root) and not dest.is_symlink()
        if dest.exists():
            s = dest.stat()
            metadata[n] = [s.st_uid, s.st_gid, s.st_mode & 0o7777]
            backup = home / 'before' / n
            backup.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(dest, backup)
        else:
            metadata[n] = None
        if n.endswith('.php'):
            lint = home / ('lint-' + str(len(metadata)) + '.php')
            lint.write_bytes(content)
            run([php, '-l', str(lint)])
    (home / 'metadata.json').write_text(json.dumps(metadata))
    installed = []
    data_applied = False
    # New classes first, then the environment guard, then its callers, then activation.
    order = sorted(NAMES, key=lambda n: (m['before'][n] is not None, n != 'app/ClubUnio/Assistant/AssistantBexioEnvironment.php')) + config_names
    try:
        for n in order:
            dest = root / n
            temp = dest.with_name('.' + dest.name + '.bexio-production-next')
            assert not temp.exists()
            if dest.exists():
                shutil.copy2(dest, temp)
                os.chown(temp, *metadata[n][:2])
            temp.write_bytes(files[n])
            if metadata[n] is None:
                temp.chmod(0o640)
                os.chown(temp, 0, pwd.getpwnam(actor).pw_gid)
                run(['setfacl', '-m', 'u:' + actor + ':r--,g:users-rc:---', str(temp)])
            elif 'system.posix_acl_access' in os.listxattr(dest):
                assert os.getxattr(dest, 'system.posix_acl_access') == os.getxattr(temp, 'system.posix_acl_access')
            os.replace(temp, dest)
            installed.append(n)
            run(['test', '-r', str(dest)], True)
        if dml:
            run(['runuser', '-u', 'postgres', '--', 'psql', '-X', '-q', '-v', 'ON_ERROR_STOP=1', '-d', 'clubunio_prod'],
                data=Path(dml['apply']['candidate']).read_bytes())
            data_applied = True
            values = {'BEXIO_LANGUAGE_ID': '1', 'BEXIO_BANK_ACCOUNT_ID': '1', 'BEXIO_INVOICE_DUE_DAYS': str(dml['due_days'])}
            probe = "require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();foreach(json_decode($argv[1],true)as $key=>$value){$row=App\\ClubUnio\\Models\\Setting::where('tenant_id',12)->where('area','bexio')->where('key',$key)->sole();abort_unless($row->enabled&&Illuminate\\Support\\Facades\\Crypt::decryptString($row->encrypted_value)===$value,409);}"
            run([php, '-r', probe, json.dumps(values)], True)
        qa = json.loads(run([php, 'tools/agent-billing-native-qa.php', str(root), env], True))
        assert not qa['failed'] and qa['rollback'] and qa['persistent_fixture_rows'] == 0 and qa['outbound'] == 0
        provider = json.loads(run([php, 'tools/agent-bexio-production-qa.php', str(root)], True)) if env == 'prod' else None
        if provider:
            assert not provider['failed'] and provider['read_only'] and provider['invoice_posts'] == provider['outbound_delivery'] == 0
        delivery = json.loads(run([php, 'tools/message-delivery-native-qa.php', str(root), env], True))
        assert not delivery['failed'] and delivery['read_only'] and delivery['outbound'] == 0
        assert all(sha(root / n) == h for n, h in protected.items() if n not in config_names)
        assert all(sha(root / n) == hashlib.sha256(b).hexdigest() for n, b in files.items())
        run(['systemctl', 'reload', 'php83rc-fpm'])
        url = 'https://app.clubunio.com/up' if env == 'prod' else 'https://stage.clubunio.com/up'
        run(['curl', '--fail', '--silent', '--output', '/dev/null', url])
        receipt = dict(target=env, source_commit=m['source_commit'], backup=str(home), files=len(NAMES),
                       qa=qa, provider_qa=provider, delivery_qa=delivery, health=200, data_migration=data_applied,
                       configuration_rows_changed=3 if data_applied else 0,
                       enabled_production_tenants=[12] if env == 'prod' else [],
                       hashes={n: sha(root / n) for n in files}, unrelated_configuration_preserved=True,
                       intentional_configuration_changes=config_names)
        (home / 'complete.json').write_text(json.dumps(receipt, indent=2))
        print(json.dumps(receipt))
    except BaseException:
        for n in reversed(installed):
            dest = root / n
            assert sha(dest) == hashlib.sha256(files[n]).hexdigest(), 'Concurrent rollback change'
            if metadata[n] is None:
                dest.unlink()
            else:
                shutil.copy2(home / 'before' / n, dest)
                os.chown(dest, *metadata[n][:2])
                os.chmod(dest, metadata[n][2])
        if data_applied:
            run(['runuser', '-u', 'postgres', '--', 'psql', '-X', '-q', '-v', 'ON_ERROR_STOP=1', '-d', 'clubunio_prod'],
                data=Path(dml['restore']['candidate']).read_bytes())
        run(['systemctl', 'reload', 'php83rc-fpm'])
        (home / 'rolled-back.json').write_text(json.dumps({'source_and_configuration_restored': True}))
        raise


if __name__ == '__main__':
    main()
