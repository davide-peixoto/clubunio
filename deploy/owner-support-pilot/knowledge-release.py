"""Provision the two named pilot applications. PROD uses the sealed gate exclusively."""
from pathlib import Path
import runpy
import subprocess
import sys

HOME = Path(__file__).resolve().parent


def database(env, mode):
    seed = runpy.run_path(str(HOME/'knowledge-seed.py'))
    ddl = (HOME/'knowledge.sql').read_text(encoding='utf-8')
    database = 'clubunio_'+env
    role = database+'_app'
    owner = 'postgres' if env == 'dev' else 'userunio'
    statement = f"""
BEGIN;
SET LOCAL lock_timeout = '3s';
DO $guard$ BEGIN
 IF current_database() <> '{database}' OR to_regclass('clubunio.club_knowledge_articles') IS NOT NULL
 THEN RAISE EXCEPTION 'Wrong target'; END IF;
END $guard$;
SET LOCAL ROLE {owner};
{ddl.replace('__APP_ROLE__',role)}
{seed['sql'](env, rehearsal=mode=='rehearse')}
RESET ROLE;
SET LOCAL ROLE {role};
SELECT locale,state,count(*) FROM clubunio.club_knowledge_articles GROUP BY locale,state;
{'ROLLBACK' if mode=='rehearse' else 'COMMIT'};
"""
    subprocess.run(['ssh','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','root@vps.clubunio.com',
                    f'test "$(hostname -f)" = vps.clubunio.com && runuser -u postgres -- psql -X -v ON_ERROR_STOP=1 -d {database}'],
                   input=statement.encode(),check=True,timeout=60)


if __name__=='__main__':
    env,mode = sys.argv[1:]
    if env not in ('dev','stage'):
        raise ValueError('Pilot only')
    if mode in ('rehearse','install'):
        database(env,mode)
    else:
        runpy.run_path(str(HOME/'app-release.py'))['main'](
            base='e988b20baa9fc0314c517d6cdd4fe598c9dbc15f',
            new=['app/ClubUnio/Services/ClubKnowledge.php','app/ClubUnio/Services/ClubKnowledgeAnswer.php',
                 'resources/views/clubunio/support/club-knowledge.blade.php',
                 'lang/de/club_knowledge.php','lang/en/club_knowledge.php'],
            old=['app/ClubUnio/Http/SupportCenterController.php','resources/views/clubunio/support/platform-center.blade.php',
                 'resources/views/clubunio/support/center.blade.php','public/js/clubunio-support.js'],
            smoke='knowledge-check.php')
