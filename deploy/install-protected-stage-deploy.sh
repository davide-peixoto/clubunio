#!/bin/bash
set -euo pipefail
test "$(id -u)" = 0
state=/var/lib/clubunio-stage-deploy
runtime=/home/runcloud/webapps/ClubUnioStage
test ! -e "$state"
mkdir -m 700 "$state"
git init --bare -q "$state/repository.git"
git --git-dir="$state/repository.git" remote add origin "$(git -C "$runtime" remote get-url origin)"
ssh_command=$(git -C "$runtime" config --get core.sshCommand || true)
if [ -n "$ssh_command" ]; then git --git-dir="$state/repository.git" config core.sshCommand "$ssh_command"; fi
git --git-dir="$state/repository.git" fetch -q origin refs/heads/stage:refs/remotes/origin/stage
# Initial runtime baseline is the two-file release just independently verified.
python3 - <<'PY'
import json, pathlib, subprocess
s=pathlib.Path('/var/lib/clubunio-stage-deploy')
r=pathlib.Path('/home/runcloud/webapps/ClubUnioStage')
revision='4600a98d9de3b99037f8d61e0bc464d7de209669'
for name in ['app/ClubUnio/Services/WebsiteTeamData.php','app/ClubUnio/Http/WebsiteApiController.php']:
    expected=subprocess.check_output(['git','--git-dir='+str(s/'repository.git'),'show',revision+':'+name])
    if (r/name).read_bytes().replace(b'\r\n',b'\n') != expected.replace(b'\r\n',b'\n'):
        raise RuntimeError('Initial runtime baseline mismatch')
(s/'state.json').write_text(json.dumps({'revision':revision,'files':2,'initialization':'Verified targeted website release'}))
(s/'state.json').chmod(0o600)
PY
install -o root -g root -m 700 /tmp/protected-stage-deploy.py /usr/local/sbin/clubunio-stage-deploy.py
install -o root -g root -m 644 /tmp/clubunio-stage-deploy.service /etc/systemd/system/clubunio-stage-deploy.service
install -o root -g root -m 644 /tmp/clubunio-stage-deploy.timer /etc/systemd/system/clubunio-stage-deploy.timer
systemctl daemon-reload
systemctl start clubunio-stage-deploy.service
systemctl enable --now clubunio-stage-deploy.timer
systemctl list-timers clubunio-stage-deploy.timer --no-pager
