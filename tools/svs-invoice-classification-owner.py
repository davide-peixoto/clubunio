"""Hash-bound copy-first reconciliation. PROD apply requires the existing release-gate ticket."""
import base64
import hashlib
import json
import os
from pathlib import Path
import pwd
import shutil
import subprocess
import sys
import uuid

GATE = '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'


def sha(p):
    return hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None


def main():
    assert os.geteuid() == 0 and len(sys.argv) == 5
    env, mode, folder_name, pin = sys.argv[1:]
    assert env in ['prod'] and mode in ['rehearse', 'apply']
    home = Path(folder_name)
    assert home in [Path('/root/clubunio-releases/invoice-pending-20261208'),Path('/root/clubunio-releases/invoice-pending-contributions-20261209')]
    os.umask(0o077)
    payload = home / 'payload.json'
    assert sha(payload) == pin
    data = json.loads(payload.read_text())
    root = Path(data['root'])
    assert (env == 'dev' and mode == 'rehearse' and str(root).startswith('/var/www/svs-laravel/releases/') and not root.is_dir()) or root == (Path('/var/www/svs-laravel/current').resolve() if env == 'dev' else Path('/home/runcloud/webapps/ClubUnio' + env.capitalize()))
    user = 'www-data' if env == 'dev' else 'clubunio-' + env
    php = '/usr/bin/php' if env == 'dev' else '/RunCloud/Packages/php83rc/bin/php'
    if env == 'dev' and mode == 'rehearse' and not root.is_dir():
        # DEV PHP runs on Pi; its PostgreSQL database is on the VPS. Rehearse the exact private Pi archive beside that DB.
        root = home / 'native-base'
        assert root.is_dir()
        php = '/RunCloud/Packages/php83rc/bin/php'

    def run(args, content=None, cwd=None, actor=False):
        if actor:
            args = ['runuser', '-u', user, '--'] + args
        p = subprocess.run(args, input=content, capture_output=True, cwd=cwd or root)
        if p.returncode:
            with (home / 'errors-private.log').open('ab') as f:
                f.write(p.stdout + p.stderr + b'\n')
            raise RuntimeError('Reconciliation command failed; see private release log')
        return p.stdout

    def sql(db, query):
        return run(['runuser', '-u', 'postgres', '--', 'psql', '-X', '-qAt', '-v', 'ON_ERROR_STOP=1', '-d', db], query.encode()).decode().strip()

    for n, value in data['before'].items():
        assert sha(root / n) == value, 'Concurrent native source change: ' + n
    for n, value in data['protected'].items():
        assert sha(root / n) == value, 'Private configuration changed'
    files = {n: base64.b64decode(v) for n, v in data['files'].items()}
    assert len(files) == 3 and all(n.startswith(('app/ClubUnio/', 'tools/')) and '..' not in Path(n).parts for n in files)
    if mode == 'apply' and env == 'prod':
        run(['/usr/bin/python3', GATE, 'authorize', '--ticket', os.environ['CLUBUNIO_SVS_RELEASE_TICKET'],
             '--command-json', json.dumps(['/usr/bin/python3', *sys.argv])])

    # Every application uses a new backup and its complete restore, even after a previous rehearsal.
    suffix = uuid.uuid4().hex[:8]
    database = data['database']
    dump = run(['runuser', '-u', 'postgres', '--', 'pg_dump', '-Fc', '--lock-wait-timeout=10s', database])
    key = home / 'backup.key'
    if not key.exists():
        key.write_bytes(os.urandom(48))
    cipher = home / ('backup-' + suffix + '.dump.enc')
    run(['openssl', 'enc', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-salt', '-pass', 'file:' + str(key), '-out', str(cipher)], dump)
    assert run(['openssl', 'enc', '-d', '-aes-256-cbc', '-pbkdf2', '-iter', '200000', '-pass', 'file:' + str(key), '-in', str(cipher)]) == dump
    name = 'clubunio_svs_rehearsal_' + suffix
    role = name + '_app'
    secret = uuid.uuid4().hex + uuid.uuid4().hex
    lab = home / ('lab-' + suffix)
    lab.mkdir(mode=0o700)
    run(['runuser', '-u', 'postgres', '--', 'createdb', '-T', 'template0', name])
    try:
        sql(name, "CREATE ROLE " + role + " LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT NOREPLICATION PASSWORD '" + secret + "'; REVOKE ALL ON DATABASE " + name + ' FROM PUBLIC;')
        run(['runuser', '-u', 'postgres', '--', 'pg_restore', '--exit-on-error', '--no-owner', '--no-privileges', '-d', name], dump)
        sql(name, 'GRANT CONNECT ON DATABASE ' + name + ' TO ' + role + '; GRANT USAGE ON SCHEMA clubunio TO ' + role + '; GRANT ALL ON ALL TABLES IN SCHEMA clubunio TO ' + role + '; GRANT ALL ON ALL SEQUENCES IN SCHEMA clubunio TO ' + role)
        for directory in ['app', 'bootstrap', 'config', 'database', 'routes', 'resources', 'lang']:
            shutil.copytree(root / directory, lab / directory, ignore=shutil.ignore_patterns('cache') if directory == 'bootstrap' else None)
        run(['cp', '-al', str(root / 'vendor'), str(lab / 'vendor')])
        for n in ['composer.json', 'composer.lock', 'artisan']:
            shutil.copy2(root / n, lab / n)
        for n in ['bootstrap/cache', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'storage/app/private']:
            (lab / n).mkdir(parents=True, exist_ok=True)
        cfg = lab / 'bootstrap/cache/config.php'
        shutil.copy2(root / 'bootstrap/cache/config.php', cfg)
        patch = r'''$p=$argv[1];$c=require $p;$qa=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
foreach($c['database']['connections'] as &$d)if(($d['driver']??'')==='pgsql'){$d['host']='127.0.0.1';$d['port']=5432;$d['database']=$qa['db'];$d['username']=$qa['user'];$d['password']=$qa['password'];$d['url']=null;$d['sslmode']='disable';unset($d['sslrootcert']);}
$c['clubunio']['connection']=$c['database']['connections']['clubunio'];$c['app']['env']='testing';$c['cache']['default']='array';$c['session']['driver']='array';$c['logging']['default']='null';$c['mail']['default']='array';$c['queue']['default']='sync';file_put_contents($p,"<?php return ".var_export($c,true).";");'''
        run([php, '-r', patch, str(cfg)], json.dumps({'db': name, 'user': role, 'password': secret}).encode())
        for n, content in files.items():
            path = lab / n
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_bytes(content)
            run([php, '-l', str(path)])

        def fingerprints():
            tables = sql(name, "select tablename from pg_tables where schemaname='clubunio' order by tablename").splitlines()
            parts = ["select '" + t + "',encode(sha256(convert_to(coalesce(jsonb_agg(to_jsonb(t) order by to_jsonb(t))::text,'[]'),'UTF8')),'hex') from clubunio.\"" + t + '\" t' for t in tables]
            # PostgreSQL may parallelise UNION ALL. Compare table hashes by name, independent of row arrival order.
            return '\n'.join(sorted(sql(name, ' UNION ALL '.join(parts)).splitlines()))

        before = fingerprints()
        (home / ('before-' + suffix + '.jsonl')).write_text(before)
        output = run([php, '-d', 'memory_limit=1024M', str(lab / 'tools/svs-invoice-classification-native.php'), str(lab), name, 'qa'], json.dumps({'cipher': (home / 'dataset.enc').read_text(), 'calendar_policy': data['calendar_policy'], 'allowed_invoice_ids': data['allowed_invoice_ids'], 'allowed_contribution_line_ids': data.get('allowed_contribution_line_ids',[])}).encode(), cwd=lab)
        (home / ('qa-' + suffix + '-private.log')).write_bytes(output)
        qa = json.loads(output)
        assert qa['passed'] and qa['rollback'] and qa['outbound'] == 0
        assert qa['summary']['category_assigned'] == data['expected_categories'] and qa['summary']['season_assigned'] == data['expected_seasons'] and qa['summary']['native_amount_differences'] == 0
        assert qa['summary']['contribution_lines_assigned']==data.get('expected_contributions',0)
        assert qa['summary']['legacy_empty_archives_confirmed'] == 51 and qa['summary']['calendar_periods_confirmed'] == 1
        after = fingerprints()
        (home / ('after-' + suffix + '.jsonl')).write_text(after)
        assert before == after, 'Copy QA failed to preserve original database'
        proof = {'passed': True, 'target': env, 'payload_sha256': pin, 'backup_sha256': sha(cipher), 'qa': qa,
                 'preserved_tables': len(before.splitlines()), 'owner_sha256': sha(Path(__file__))}
        # Prove that these exact changes survive the next one-way merge; never run a live delta here.
        committed = json.loads(run([php, '-d', 'memory_limit=1024M', str(lab / 'tools/svs-invoice-classification-native.php'), str(lab), name, 'qa-commit'], json.dumps({'cipher': (home / 'dataset.enc').read_text(), 'calendar_policy': data['calendar_policy'], 'allowed_invoice_ids': data['allowed_invoice_ids'], 'allowed_contribution_line_ids': data.get('allowed_contribution_line_ids',[])}).encode(), cwd=lab))
        assert committed['passed'] and not committed['rollback']
        protected_query = "select jsonb_build_object('invoices',(select jsonb_agg(jsonb_build_array(id,member_id,season_id,invoice_category_id,status_id,workflow_status_id) order by id) from clubunio.invoices where tenant_id=12),'lines',(select jsonb_agg(jsonb_build_array(id,contribution,status_id,gross_amount,discount,net_amount) order by id) from clubunio.invoice_lines where tenant_id=12))"
        classified = sql(name, protected_query)
        candidate = 'clubunio_stage_svs_candidate_' + suffix
        run(['runuser', '-u', 'postgres', '--', 'createdb', '-O', 'userunio', candidate])
        try:
            sql(name, 'GRANT CONNECT ON DATABASE '+name+' TO userunio; GRANT USAGE ON SCHEMA clubunio,migration_control TO userunio; GRANT ALL ON ALL TABLES IN SCHEMA clubunio,migration_control TO userunio; GRANT ALL ON ALL SEQUENCES IN SCHEMA clubunio,migration_control TO userunio;')
            snapshot = Path(data['snapshot_dir'])
            source_hash = sha(snapshot / 'manifest.json')
            frozen = home / ('delta-code-' + suffix)
            shutil.copytree('/root/clubunio-svs-production/code', frozen, symlinks=True)
            candidate_importer=Path(data['importer_candidate'])
            assert sha(candidate_importer)==data['importer_candidate_sha256']
            shutil.copy2(candidate_importer,frozen/'app/ClubUnio/Services/SvsDeltaImporter.php')
            os.environ['CLUBUNIO_SVS_SNAPSHOT_DIR'] = str(snapshot)
            run([php, str(frozen / 'tools/build-svs-import-candidate.php'), candidate, str(snapshot), source_hash], cwd=frozen)
            for label in ['after-classification-merge','after-classification-repeat']:
                result=json.loads(run([php, str(frozen / 'tools/run-svs-delta-import.php'), '--apply', candidate, name, source_hash], cwd=frozen))
                assert result['conflicts']==0
                if label.endswith('repeat'): assert result['inserted']==result['updated']==0
                (home / (label+'-'+suffix+'.json')).write_text(json.dumps(result,indent=2))
            assert classified == sql(name, protected_query), 'Delta overwrote classified invoice data'
            proof['classified_delta_preserved']=True
            proof['classified_delta_repeat_writes']=0
        finally:
            run(['runuser', '-u', 'postgres', '--', 'dropdb', candidate])
            if 'frozen' in locals() and frozen.is_dir() and frozen.parent==home: shutil.rmtree(frozen)
        (home / ('copy-' + suffix + '.json')).write_text(json.dumps(proof, indent=2))
    finally:
        run(['runuser', '-u', 'postgres', '--', 'dropdb', name])
        sql('postgres', 'DROP ROLE IF EXISTS ' + role)
        assert lab.resolve().is_relative_to(home.resolve())
        shutil.rmtree(lab)
    if mode == 'rehearse':
        print(json.dumps(proof))
        return
    assert not (home / 'applied.json').exists()
    for n, value in data['before'].items():
        assert sha(root / n) == value
    backup = home / 'source-before'
    for n, content in files.items():
        dest = root / n
        assert dest.parent.is_dir() and not dest.is_symlink() and dest.resolve().is_relative_to(root)
        temp = dest.with_name('.' + dest.name + '.invoice-next')
        assert not temp.exists()
        if dest.exists():
            old = backup / n
            old.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(dest, old)
            shutil.copy2(dest, temp)
            os.chown(temp, dest.stat().st_uid, dest.stat().st_gid)
            if 'system.posix_acl_access' in os.listxattr(dest):
                assert os.getxattr(dest, 'system.posix_acl_access') == os.getxattr(temp, 'system.posix_acl_access')
        else:
            temp.touch(mode=0o640)
            os.chown(temp, 0, pwd.getpwnam(user).pw_gid)
            if env != 'dev':
                run(['setfacl', '-m', 'u:' + user + ':r--,g:users-rc:---', str(temp)])
        temp.write_bytes(content)
        os.replace(temp, dest)
    result = json.loads(run([php, '-d', 'memory_limit=1024M', 'tools/svs-invoice-classification-native.php', str(root), database, 'apply'], json.dumps({'cipher': (home / 'dataset.enc').read_text(), 'calendar_policy': data['calendar_policy'], 'allowed_invoice_ids': data['allowed_invoice_ids'], 'allowed_contribution_line_ids': data.get('allowed_contribution_line_ids',[]), 'expected': qa['plan_hash']}).encode(), actor=True))
    assert result['passed'] and not result['rollback']
    assert all(sha(root / n) == value for n, value in data['protected'].items())
    run(['systemctl', 'reload', 'php8.3-fpm' if env == 'dev' else 'php83rc-fpm'])
    (home / 'applied.json').write_text(json.dumps(result, indent=2))
    print(json.dumps({'passed': True, 'target': env, 'result': result, 'copy': proof}))


if __name__ == '__main__':
    main()
