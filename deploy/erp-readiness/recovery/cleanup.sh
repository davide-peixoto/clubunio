#!/bin/bash
# Only after BOTH test sessions have ended. Never stop a Stage service.
set -euo pipefail
work=/dev/shm/cu-stage-recovery-264
test "$(readlink -f "$work")" = "$work"
test "$(stat -fc %T "$work")" = tmpfs
test "$(stat -c '%U:%a' "$work")" = root:700
cd "$work"
for app in booking modules; do
  name="qa264-$app"
  test "$(docker inspect -f '{{.HostConfig.NetworkMode}}' "$name-db")" = none
  test "$(docker inspect -f '{{.Image}}' "$name-db")" = "$(cat db.image)"
  test "$(docker inspect -f '{{range .Mounts}}{{if eq .Destination "/run/db-root"}}{{.Source}}{{end}}{{end}}' "$name-db")" = "$work/$app/root"
  namespace="container:$(docker inspect -f '{{.Id}}' "$name-db")"
  for member in "$name" "$name-redis"; do
    test "$(docker inspect -f '{{.HostConfig.NetworkMode}}' "$member")" = "$namespace"
    test "$(docker inspect -f '{{.HostConfig.AutoRemove}}' "$member")" = true
  done
done
for app in booking modules; do
  name="qa264-$app"
  docker stop -t 10 "$name" "$name-redis" >/dev/null
  docker stop -t 30 "$name-db" >/dev/null
done
test -z "$(docker ps -aq --filter 'name=^/qa264-(modules|booking)(-db|-redis)?$')"
cd /dev/shm
rm -r -- /dev/shm/cu-stage-recovery-264
test ! -e "$work"
echo 'Stage 264 ephemeral recovery removed.'
