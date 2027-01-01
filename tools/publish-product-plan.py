"""Publish only the four approved planning sources via verified SSH, never HTML or chat transcripts."""
import hashlib
import json
from pathlib import Path
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
FOLDER = ROOT / 'outputs/ClubUnio-Planung'


def snapshot():
    files = {'plan': FOLDER/'Pendenzen.md', 'checked': FOLDER/'Abgleich.txt',
             'roadmap': ROOT/'deploy/CLUBUNIO-PRODUKTROADMAP.md',
             'catalog': ROOT/'deploy/CLUBUNIO-FUNKTIONSKATALOG.md'}
    if any(p.resolve() != p or not p.is_file() or p.stat().st_size > 4_000_000 for p in files.values()):
        raise ValueError('Missing or unexpected planning source')
    contents = {key: path.read_bytes() for key, path in files.items()}
    if any(p.read_bytes() != contents[key] for key, p in files.items()):
        raise ValueError('Planning sources changed, please retry')
    data = {key: value.decode('utf-8-sig') for key, value in contents.items()}
    data['checked'] = data['checked'].strip()
    return json.dumps(data, ensure_ascii=False).encode('utf-8')


def publish(review=False):
    payload = b'' if review else snapshot()
    result = subprocess.run([
        'ssh', '-T', '-o', 'BatchMode=yes', '-o', 'StrictHostKeyChecking=yes',
        '-o', 'ConnectTimeout=12', 'root@vps.clubunio.com',
        'cd /home/runcloud/webapps/ClubUnioProd && exec runuser -u clubunio-prod -- '
        '/RunCloud/Packages/php83rc/bin/php tools/product-plan-import.php'+(' --review' if review else ''),
    ], input=payload, check=True, capture_output=True, timeout=190)
    receipt = json.loads(result.stdout)
    if review:
        if not receipt or not all('proposals' in v for v in receipt.values()):
            raise ValueError('Invalid ERP review')
        print(json.dumps(receipt))
        return
    if receipt['sha256'] != hashlib.sha256(payload).hexdigest():
        raise ValueError('Snapshot receipt mismatch')
    if receipt['erp']['count'] != receipt['tasks'] or not receipt['tasks']:
        raise ValueError('ERP receipt mismatch')
    print(json.dumps(receipt))


if __name__ == '__main__':
    if sys.argv[1:] not in ([], ['--review']):
        raise SystemExit('Usage: publish-product-plan.py [--review]')
    publish(bool(sys.argv[1:]))
