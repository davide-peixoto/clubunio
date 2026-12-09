"""One operator-confirmed minor-parent repair, rehearsed on a fresh PROD copy."""
import base64, hashlib, json, os, pathlib, pwd, shutil, subprocess, sys, tempfile, uuid

ROOT = pathlib.Path('/home/runcloud/webapps/ClubUnioProd')
GATE = '/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py'
PHP = '/RunCloud/Packages/php83rc/bin/php'

def main():
    assert os.geteuid() == 0 and len(sys.argv) == 4
    mode, filename, pin = sys.argv[1:]
    assert mode in ['rehearse', 'apply']
    payload = pathlib.Path(filename)
    assert hashlib.sha256(payload.read_bytes()).hexdigest() == pin
    m = json.loads(payload.read_text())
    home = payload.parent
    def run(args, data=None):
        r = subprocess.run(args, input=data, capture_output=True)
        if r.returncode:
            (home / ('private-' + mode + '-error.log')).write_bytes(r.stdout + r.stderr)
            raise RuntimeError('Repair stopped; private diagnostic retained')
        return r.stdout
    if mode == 'apply':
        ticket = os.environ.get('CLUBUNIO_SVS_RELEASE_TICKET')
        assert ticket
        run(['/usr/bin/python3', GATE, 'authorize', '--ticket', ticket, '--command-json', json.dumps(['/usr/bin/python3', str(pathlib.Path(__file__).resolve()), *sys.argv[1:]])])
    appfile = ROOT / 'app/ClubUnio/Services/VerifiedMinorParentRepair.php'
    assert not appfile.exists(), 'Unexpected existing repair source'
    code = base64.b64decode(m['source'])
    qa = base64.b64decode(m['qa_source'])
    protected = {n: hashlib.sha256((ROOT/n).read_bytes()).hexdigest() for n in ['.env', '.env.postgresql.local', 'bootstrap/cache/config.php', 'composer.lock']}
    temp = pathlib.Path(tempfile.mkdtemp(prefix='clubunio-minor-parent-'))
    temp.chmod(0o711)
    try:
        source = temp / 'Repair.php'
        source.write_bytes(code)
        source.chmod(0o640)
        run(['setfacl', '-m', 'u:clubunio-prod:r--,g:users-rc:---', str(source)])
        run([PHP, '-l', str(source)])
        bootstrap = qa.replace(b"require $argv[2];", ('require '+json.dumps(str(source))+';').encode())
        bootstrap = bootstrap.replace(b'$argv[1]', json.dumps(str(ROOT)).encode())
        def check(database, commit, credentials=None):
            data = dict(m['input'], database=database, commit=commit)
            if credentials:
                data.update(copy_user=credentials[0], copy_password=credentials[1])
            # STDIN is the PHP program; provide the sealed numeric operator input inline.
            program = bootstrap.replace(b'stream_get_contents(STDIN)', ('base64_decode('+json.dumps(base64.b64encode(json.dumps(data).encode()).decode())+')').encode())
            output = run(['runuser', '-u', 'clubunio-prod', '--', PHP], program)
            (home / ('private-' + mode + '-qa.log')).write_bytes(output)
            return json.loads(output)
        if mode == 'rehearse':
            copy = 'clubunio_minor_parent_' + uuid.uuid4().hex[:12]
            dump = home / ('copy-before-' + uuid.uuid4().hex + '.dump')
            assert not dump.exists()
            with dump.open('xb') as out:
                r = subprocess.run(['runuser','-u','postgres','--','pg_dump','-Fc','--no-owner','--lock-wait-timeout=10s','clubunio_prod'],stdout=out,stderr=subprocess.PIPE)
                assert r.returncode == 0
            run(['runuser','-u','postgres','--','createdb','-O','userunio',copy])
            role = copy + '_app'
            secret = uuid.uuid4().hex + uuid.uuid4().hex
            def sql(database, query):
                return run(['runuser','-u','postgres','--','psql','-X','-qAt','-v','ON_ERROR_STOP=1','-d',database],query.encode())
            try:
                run(['runuser','-u','postgres','--','psql','-X','-q','-v','ON_ERROR_STOP=1','-d',copy,'-c','REVOKE ALL ON DATABASE '+copy+' FROM PUBLIC'])
                run(['runuser','-u','postgres','--','pg_restore','--exit-on-error','--role=userunio','--no-owner','--no-privileges','-d',copy], dump.read_bytes())
                sql(copy, "CREATE ROLE "+role+" LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT NOREPLICATION PASSWORD '"+secret+"'")
                sql(copy, 'GRANT CONNECT ON DATABASE '+copy+' TO '+role+'; GRANT USAGE ON SCHEMA clubunio TO '+role+'; GRANT ALL ON ALL TABLES IN SCHEMA clubunio TO '+role+'; GRANT ALL ON ALL SEQUENCES IN SCHEMA clubunio TO '+role)
                first = check(copy, True, (role, secret))
                repeat = check(copy, False, (role, secret))
                assert first['changed'] and not repeat['changed']
                result = {'mode': mode, 'first': first, 'repeat': repeat, 'live_writes': False}
            finally:
                run(['runuser','-u','postgres','--','dropdb',copy])
                sql('postgres', 'DROP ROLE IF EXISTS '+role)
        else:
            assert (home/'rehearse.json').is_file()
            proof = json.loads((home/'rehearse.json').read_text())
            assert proof['payload_sha256'] == pin and proof['owner_sha256'] == hashlib.sha256(pathlib.Path(__file__).read_bytes()).hexdigest()
            assert proof['first']['changed'] and not proof['repeat']['changed'] and not proof['live_writes']
            appfile.write_bytes(code)
            appfile.chmod(0o640)
            run(['setfacl','-m','u:clubunio-prod:r--,g:users-rc:---',str(appfile)])
            try:
                result = {'mode': mode, 'qa': check('clubunio_prod', True)}
            except BaseException:
                assert hashlib.sha256(appfile.read_bytes()).hexdigest() == hashlib.sha256(code).hexdigest()
                appfile.unlink()
                raise
        assert all(hashlib.sha256((ROOT/n).read_bytes()).hexdigest()==h for n,h in protected.items())
        result.update(payload_sha256=pin, owner_sha256=hashlib.sha256(pathlib.Path(__file__).read_bytes()).hexdigest())
        (home/(mode+'.json')).write_text(json.dumps(result,indent=2))
        print(json.dumps(result))
    finally:
        shutil.rmtree(temp)

if __name__ == '__main__':
    main()
