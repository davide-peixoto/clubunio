"""Rehearse the reviewed dated corrections on a fresh PROD restore, then remove that copy."""
import hashlib, json, os, subprocess, uuid
from pathlib import Path

HOME = Path('/root/clubunio-releases/ba-training-cancellations-20261203')

def main():
    os.umask(0o077)
    app = Path('/home/runcloud/webapps/ClubUnioProd')
    names = ['.env','bootstrap/cache/config.php','bootstrap/cache/routes-v7.php',
        *['app/ClubUnio/Services/'+name+'.php' for name in ['PitchPlanningProjection','PitchPlanningService',
          'PitchPlanningNotificationService','ActiveTrainingPlan','SignageService','TeamPlanningService',
          'TeamTrainingOccurrenceService','AutomaticTeamPlanningService','AutomaticTeamPlanningSources','SilentTeamPlanningService']]]
    sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
    code = {name: sha(app/name) for name in names}
    name = 'clubunio_ba_training_qa_'+uuid.uuid4().hex[:8]
    dump = HOME/('prod-before-'+uuid.uuid4().hex+'.dump')
    with dump.open('xb') as handle:
        subprocess.run(['runuser','-u','postgres','--','pg_dump','-Fc','--no-owner','--lock-wait-timeout=10s','clubunio_prod'],stdout=handle,check=True)
    subprocess.run(['runuser','-u','postgres','--','createdb','-O','userunio',name],check=True)
    try:
        with dump.open('rb') as handle:
            subprocess.run(['runuser','-u','postgres','--','pg_restore','--exit-on-error','--role=userunio','--no-owner','--no-privileges','-d',name],stdin=handle,check=True,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
        result = subprocess.run(['/RunCloud/Packages/php83rc/bin/php',str(HOME/'repair-ba-training-cancellations.php'),name,'rehearse'],capture_output=True)
        (HOME/'copy-output-private.txt').write_bytes(result.stdout+result.stderr)
        assert result.returncode == 0, 'Ba correction copy check failed; private diagnostic retained'
        proof = json.loads((HOME/'copy-result.json').read_text())
        assert proof['passed'] and proof['created'] == 5 and proof['repeat_writes'] == 0
        assert all(sha(app/name) == digest for name,digest in code.items()), 'Runtime changed during copy rehearsal'
        (HOME/'code-before.json').write_text(json.dumps(code,indent=2))
        print(json.dumps(proof))
    finally:
        subprocess.run(['runuser','-u','postgres','--','dropdb',name],check=True)

if __name__ == '__main__':
    main()
