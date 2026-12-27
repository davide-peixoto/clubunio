"""Build the central library from a pinned tree. --stage only uploads a private gate plan."""
import argparse
import base64
import json
from pathlib import Path
import re
import runpy
import shlex
import subprocess
import uuid

BASE = 'a802d76567b8697266cedd8fdd99d6b18f30ba08'
PILOT = 'deploy/owner-support-pilot/'
HERE = PILOT+'library-release/'
PREVIOUS = PILOT+'kb-prod/build.py'
kb = runpy.run_path(PREVIOUS)
git, require, sha = kb['git'], kb['require'], kb['sha']
CONTROLLER, VIEW, PLATFORM = kb['CONTROLLER'], kb['VIEW'], kb['PLATFORM']
SERVICE = 'app/ClubUnio/Services/'
KNOWLEDGE = SERVICE+'SupportKnowledge.php'
PORTAL = 'resources/views/clubunio/portal/'
LAYOUT = PORTAL+'layout.blade.php'
NEW = {
    SERVICE+'HelpLibrary.php':CONTROLLER,
    SERVICE+'SupportModuleContext.php':CONTROLLER,
    'lang/de/help_library.php':'lang/de/support.php',
    'lang/en/help_library.php':'lang/en/support.php',
    VIEW+'help-library.blade.php':PLATFORM,
}
OLD = [KNOWLEDGE, CONTROLLER, 'public/js/clubunio-support.js', VIEW+'launcher.blade.php',
       VIEW+'center.blade.php', PLATFORM, LAYOUT, PORTAL+'shell.blade.php']
SEED = PILOT+'library-data/seed.php'
SEED_SHA = '9d068bd7723e86e85f4b7b091d90b820a9a8dec07df68123c3cae7083d416243'
CATALOGS = [f'lang/{locale}/support-{surface}-{part}.php' for locale in ('de','en')
            for surface in ('web','app') for part in ('guides','extra')]


def local(name):
    return Path(name).read_bytes().replace(b'\r\n', b'\n')


def native(env, name, data):
    if env == 'prod':
        data = kb['native'](name, data)
    else:
        data = data.replace(b'\r\n',b'\n').replace(b'clubora.',b'clubunio.').replace(b'clubora_',b'clubunio_')
    if env != 'dev' and name == LAYOUT:
        stack = b"    @stack('head')\n"
        require(data.count(stack)==1,'Unexpected layout')
        data = data.replace(stack,b'')
    return data


def preimages(env):
    result = dict.fromkeys(NEW)
    for name in OLD:
        data = native(env,name,git(BASE,name))
        if name == KNOWLEDGE:
            data = data.replace(b'\n',b'\r\n')
        result[name] = sha(data)
    return result


def probe(read):
    # Run the actual predecessor in a separate class against the same media, locale and FAQ.
    original = git(BASE, KNOWLEDGE).replace(b'final class SupportKnowledge',b'final class OriginalSupportKnowledge')
    return original + b'\n' + read(HERE+'probe.php').removeprefix(b'<?php')


def migration(env, read, rehearsal=False):
    require(env in ('dev','stage','prod'), 'Unexpected database')
    schema = read(PILOT+'library.sql').decode('utf8')
    require('__APP_ROLE__' in schema, 'Missing grant placeholder')
    owner = 'postgres' if env=='dev' else 'userunio'
    seed = subprocess.check_output(['php',SEED])
    require(sha(seed)==SEED_SHA,'Unreviewed seed')
    seed = seed.decode('utf8')
    expected = seed.replace('INSERT INTO clubunio.help_library ', 'INSERT INTO expected_library ')
    require(expected!=seed, 'Invalid seed')
    # Gate copies intentionally omit schema grants. Check grants on the new table
    # there, then exercise the real runtime role in the native read-only probe.
    role_switch = '' if env=='prod' else 'SET LOCAL ROLE :"runtime_role";'
    sql = f"""BEGIN;
SET LOCAL lock_timeout='5s';
DO $guard$
BEGIN
 IF current_database() <> 'clubunio_{env}' OR to_regclass('clubunio.help_library') IS NOT NULL
 THEN RAISE EXCEPTION 'Wrong target or table exists'; END IF;
END $guard$;
SELECT 'clubunio_' || '{env}_app' AS runtime_role \\gset
SET LOCAL ROLE {owner};
{schema.replace('__APP_ROLE__',':"runtime_role"')}
{seed}
CREATE TEMP TABLE expected_library ON COMMIT DROP AS
 SELECT surface,locale,guide_key,revision,state,payload,position FROM clubunio.help_library WITH NO DATA;
{expected}
DO $verify$
BEGIN
 IF (SELECT count(*) FROM clubunio.help_library WHERE state='published' AND revision=1)<>256
 OR EXISTS (SELECT * FROM expected_library EXCEPT ALL
   SELECT surface,locale,guide_key,revision,state,payload,position FROM clubunio.help_library)
 OR EXISTS (SELECT surface,locale,guide_key,revision,state,payload,position FROM clubunio.help_library
   EXCEPT ALL SELECT * FROM expected_library)
 OR NOT has_table_privilege('clubunio_' || '{env}_app','clubunio.help_library','SELECT')
 OR NOT has_column_privilege('clubunio_' || '{env}_app','clubunio.help_library','state','UPDATE')
 OR has_column_privilege('clubunio_' || '{env}_app','clubunio.help_library','payload','UPDATE')
 THEN RAISE EXCEPTION 'Library verification failed'; END IF;
END $verify$;
RESET ROLE;
{role_switch}
SELECT locale,surface,count(*) FROM clubunio.help_library GROUP BY locale,surface ORDER BY 1,2;
{'ROLLBACK' if rehearsal else 'COMMIT'};
"""
    require(sql.count('clubunio_'+env)==1, 'Unexpected database literal')
    return sql.encode('utf8')


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('commit')
    parser.add_argument('--stage',action='store_true')
    args = parser.parse_args()
    require(re.fullmatch('[0-9a-f]{40}',args.commit),'Full Git commit required')
    read = lambda name: git(args.commit,name)
    for name in [PREVIOUS, SEED, *CATALOGS, HERE+'build.py', HERE+'owner.py', HERE+'probe.php']:
        require(read(name).replace(b'\r\n',b'\n') == local(name), 'Uncommitted source '+name)
    files, manifest = {}, {}
    for name,before in preimages('prod').items():
        content = native('prod',name,read(name))
        blob = 'candidate-'+str(len(files))
        files[blob] = content
        manifest[name] = dict(file=blob,before=before,after=sha(content),template=NEW.get(name,name))
    files['owner.py'] = read(HERE+'owner.py')
    files['probe.php'] = probe(read)
    files['manifest.json'] = json.dumps(manifest,indent=2).encode()
    files['live.sql'] = migration('prod',read)
    files['copy.sql'] = files['live.sql'].replace(b'clubunio_prod',b'__CLUBUNIO_REHEARSAL_DATABASE__')
    print('files',len(manifest),'manifest',sha(files['manifest.json']),'DDL',sha(files['live.sql']),flush=True)
    if args.stage:
        payload = dict(files={k:base64.b64encode(v).decode() for k,v in files.items()},commit=args.commit,
                       release_id=uuid.uuid4().hex,gate=kb['GATE'],gate_sha256=kb['GATE_SHA'])
        stage = kb['STAGE'].replace("'kb-'","'library-'")
        subprocess.run(['ssh','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','root@vps.clubunio.com',
                        'python3 -c '+shlex.quote(stage)],input=json.dumps(payload).encode(),check=True,timeout=180)


if __name__=='__main__':
    main()
