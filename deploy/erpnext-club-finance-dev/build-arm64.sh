#!/usr/bin/env bash
# Build the same ONFUSE source and policy as the operator ERP on ARM64.
set -euo pipefail
umask 077

here=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
context=$(mktemp -d)
trap 'rm -rf -- "$context"' EXIT
mkdir -- "$context/policy" "$context/vendor"
source_commit=48b8a0864179c6a47b76390cc098633209f56a9f
archive_sha=5ec08949c278186f8b6cd47566909b45d874535a77b8ab4f04600998f456b5ed
arm64_digest=sha256:3328218ee2300ea866b470bfe8258fe5f0315c32ace3d263c99d47d67c6aa7de
tag="clubunio/erpnext-finance-dev:arm64-16.62.0-${source_commit:0:8}"
policy="$here/../erpnext-prod/swiss"

curl --fail --silent --show-error --location --max-time 90 \
    "https://codeload.github.com/onfuseag/swiss_accounting_software/tar.gz/$source_commit" \
    --output "$context/upstream.tar.gz"
printf '%s  %s\n' "$archive_sha" "$context/upstream.tar.gz" | sha256sum -c -
tar -xzf "$context/upstream.tar.gz" --no-same-owner --strip-components=1 -C "$context/vendor"
rm -- "$context/upstream.tar.gz"
cp -- "$policy"/{patch.py,upstream.json,ui-strings.json,de.json} "$context/policy/"
cp -- "$policy/Dockerfile" "$context/Dockerfile"
# Use the verified ARM64 child of the same multi-architecture image index.
sed -i "1c FROM frappe/erpnext@$arm64_digest" "$context/Dockerfile"
# Pin the extra packages to the same versions as the previously verified operator build.
cat > "$context/policy/constraints.txt" <<'EOF'
chqr==1.2.5
pypdf4==1.27.0
segno==1.6.6
EOF
chmod 0755 "$context/policy"
chmod 0644 "$context/policy/constraints.txt"
sed -i 's|pip install --no-cache-dir|pip install --constraint /opt/clubunio-swiss-policy/constraints.txt --no-cache-dir|' "$context/Dockerfile"
grep -Fq 'install --constraint /opt/clubunio-swiss-policy/constraints.txt' "$context/Dockerfile"
docker build --platform linux/arm64 --pull=false --tag "$tag" "$context"
docker image inspect "$tag" --format '{{.Id}}'
