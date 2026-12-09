"""Prepare only five reviewed DEV runtime files; no application or database writes."""
import argparse
import base64
import hashlib
import importlib.util
import json
from pathlib import Path
import shlex
import subprocess
import tarfile

ROOT = Path(__file__).resolve().parents[1]
BASE = 'defe51d8'
RELEASE = '/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1'
PATHS = sorted(['app/ClubUnio/Services/BillingReviewRemediationService.php',
                'app/ClubUnio/Services/LegacyBillingRecipientMigrationService.php',
                'app/Console/Commands/BillingReviewRemediationCommand.php',
                'lang/de/billing_recipients.php', 'lang/en/billing_recipients.php'])
NEW = {'app/ClubUnio/Services/BillingReviewRemediationService.php',
       'app/Console/Commands/BillingReviewRemediationCommand.php'}


def sha(data):
    return hashlib.sha256(data).hexdigest() if data is not None else None


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--output', type=Path, required=True)
    args = parser.parse_args()
    output = args.output.resolve()
    if not output.is_relative_to(ROOT/'storage/app') or output.exists():
        raise RuntimeError('New ignored storage/app output required')
    spec = importlib.util.spec_from_file_location('sealed_prepare', ROOT/'deploy/prepare-club-requirements.py')
    helper = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(helper)
    code = ('import pathlib,json,base64,sys; r=pathlib.Path(' + repr(RELEASE) + '); '
            'print(json.dumps({p:base64.b64encode((r/p).read_bytes()).decode() if (r/p).is_file() else None for p in json.load(sys.stdin)}))')
    response = subprocess.run(['ssh','-o','BatchMode=yes','admin@svs-pi-server',
                               'sudo -n python3 -c '+shlex.quote(code)], input=json.dumps(PATHS).encode(), capture_output=True, check=True)
    before = json.loads(response.stdout)
    output.mkdir(parents=True)
    entries = []
    for path in PATHS:
        helper.runtime_path(path)
        original = base64.b64decode(before[path]) if before[path] is not None else None
        if path in NEW:
            if original is not None: raise RuntimeError('New runtime path already exists: '+path)
        else:
            baseline = subprocess.run(['git','show',BASE+':'+path],cwd=ROOT,capture_output=True,check=True).stdout
            if original is None or helper.normalize(original) != helper.normalize(baseline):
                raise RuntimeError('Instance-specific divergence requires review: '+path)
        candidate = helper.normalize((ROOT/path).read_bytes())
        target = output/'after'/path
        target.parent.mkdir(parents=True,exist_ok=True)
        target.write_bytes(candidate)
        entries.append({'path':path,'before_sha256':sha(original),'after_sha256':sha(candidate)})
    manifest = {'version':1,'task':'billing-review-remediation-20261130','environment':'dev','host':'svs-pi-server',
                'release':RELEASE,'database':'clubunio_dev','base':BASE,'files':entries}
    manifest_file = output/'manifest.json'
    manifest_file.write_text(json.dumps(manifest,indent=2)+'\n',encoding='utf-8')
    with tarfile.open(output/'payload.tar','x:') as archive:
        archive.add(manifest_file,arcname='manifest.json',recursive=False)
        for entry in entries:
            path = 'after/'+entry['path']
            archive.add(output/path,arcname=path,recursive=False)
    print(json.dumps({'output':str(output),'files':len(entries),'manifest_sha256':sha(manifest_file.read_bytes())}))


if __name__ == '__main__':
    main()
