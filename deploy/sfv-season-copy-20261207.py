"""Exercise the exact candidate against a fresh private PROD copy, never live DML."""
import base64
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile
import time
import uuid


def main():
    assert os.geteuid() == 0 and len(sys.argv) == 3
    payload, pin = Path(sys.argv[1]), sys.argv[2]
    assert hashlib.sha256(payload.read_bytes()).hexdigest() == pin
    m = json.loads(payload.read_text()); assert m['target'] == 'prod'
    root = Path('/home/runcloud/webapps/ClubUnioProd')
    php = '/RunCloud/Packages/php83rc/bin/php'; actor = 'clubunio-prod'
    files = {n: base64.b64decode(b) for n, b in m['files'].items()}
    assert all((hashlib.sha256((root / n).read_bytes()).hexdigest() if (root / n).is_file() else None) == h for n, h in m['before'].items())
    home = payload.parent / ('copy-' + uuid.uuid4().hex); home.mkdir(mode=0o700)
    target = 'clubunio_sfv_qa_' + uuid.uuid4().hex[:8]
    assert re.fullmatch('clubunio_sfv_qa_[a-f0-9]{8}', target)
    overlay = Path(tempfile.mkdtemp(prefix='clubunio-sfv-copy-'))
    created = False

    def run(args, data=None, env=None, label=None):
        r = subprocess.run(args, input=data, capture_output=True, env=env, cwd=root)
        if label:
            (home / label).write_bytes(r.stdout + r.stderr)
        if r.returncode:
            (home / 'private-error.log').write_bytes(r.stdout + r.stderr)
            raise RuntimeError('Native copy validation stopped; private diagnostic retained')
        return r.stdout

    try:
        dump = home / 'prod-before.dump'
        with dump.open('xb') as out:
            r = subprocess.run(['runuser', '-u', 'postgres', '--', 'pg_dump', '-Fc', '--no-owner', '--lock-wait-timeout=10s', 'clubunio_prod'], stdout=out, stderr=subprocess.PIPE)
        assert r.returncode == 0, 'Fresh PROD backup failed'
        run(['runuser', '-u', 'postgres', '--', 'createdb', '-O', 'userunio', target]); created = True
        run(['runuser', '-u', 'postgres', '--', 'psql', '-X', '-q', '-v', 'ON_ERROR_STOP=1', '-d', target],
            ('REVOKE ALL ON DATABASE '+target+' FROM PUBLIC; GRANT CONNECT ON DATABASE '+target+' TO clubunio_prod_app;').encode())
        with dump.open('rb') as src:
            r = subprocess.run(['runuser', '-u', 'postgres', '--', 'pg_restore', '--exit-on-error', '--role=userunio', '--no-owner', '-d', target], stdin=src, capture_output=True)
        if r.returncode:
            (home / 'private-error.log').write_bytes(r.stdout + r.stderr)
            raise RuntimeError('ACL-preserving copy restore failed')
        for n, b in files.items():
            p = overlay / n; p.parent.mkdir(mode=0o700, parents=True, exist_ok=True); p.write_bytes(b); p.chmod(0o600)
        config = overlay / 'config.php'
        build = "require 'vendor/autoload.php';$c=require $argv[1];$o=Dotenv\\Dotenv::parse(file_get_contents('/root/clubunio-svs-production/code/.env.postgresql.local'));if($o['PGUSER']!=='userunio'||$c['clubunio']['connection']['database']!=='clubunio_prod')exit(2);$d=$c['clubunio']['connection'];$d['database']=$argv[3];$d['username']=$o['PGUSER'];$d['password']=$o['PGPASSWORD'];$c['clubunio']['connection']=$d;foreach($c['database']['connections']as &$v){if(($v['database']??null)==='clubunio_prod')$v=$d;}unset($v);if($c['database']['connections']['clubunio']['database']!==$argv[3])exit(2);file_put_contents($argv[2],'<?php return '.var_export($c,true).';');"
        run([php, '-r', build, str(root / 'bootstrap/cache/config.php'), str(config), target]); config.chmod(0o600)
        env = os.environ.copy(); env['APP_CONFIG_CACHE'] = str(config); env['CLUBUNIO_SFV_COPY_QA'] = target; env['CLUBUNIO_SFV_COPY_ROLE'] = '1'
        qa = json.loads(run([php, str(overlay / 'tools/sfv-season-native-qa.php'), str(root), 'prod', str(overlay)], env=env, label='qa-private.log'))
        assert qa['copy'] and not qa['failed'] and qa['rollback'] and qa['outbound_delivery'] == qa['provider_calls'] == 0
        assert len(qa['checks']) >= 18
        run(['runuser', '-u', 'postgres', '--', 'dropdb', target]); created = False
        proof = {'source_commit': m['source_commit'], 'files': {n: hashlib.sha256(b).hexdigest() for n, b in files.items()},
                 'qa': qa, 'copy_removed': True, 'copy_auth': 'deploy_connection_set_restricted_app_role',
                 'completed_epoch': time.time(), 'backup_sha256': hashlib.sha256(dump.read_bytes()).hexdigest()}
        (payload.parent / 'copy-proof.json').write_text(json.dumps(proof, indent=2))
        print(json.dumps(proof))
    finally:
        if created:
            run(['runuser', '-u', 'postgres', '--', 'dropdb', target])
        assert overlay.parent == Path('/tmp') and overlay.name.startswith('clubunio-sfv-copy-')
        shutil.rmtree(overlay)


if __name__ == '__main__':
    main()
