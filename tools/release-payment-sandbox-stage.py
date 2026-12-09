"""Stage payment promotion: public-source snapshot, additive prepare and receipt-gated apply."""
import argparse
import base64
import difflib
import importlib.util
import hashlib
import io
import json
from pathlib import Path
import re
import shlex
import subprocess
import tarfile

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / 'storage/framework/testing/payment-sandbox-stage-prepare-20261207'
STAGE_ROOT = '/home/runcloud/webapps/ClubUnioStage'
HOST = 'root@vps.clubunio.com'
MIGRATIONS = ['2026_12_06_010000_integration_platform', '2026_12_06_010010_integration_payment_attempts',
              '2026_12_07_010000_payment_event_foundation', '2026_12_07_020000_payment_routing',
              '2026_12_07_020010_payment_attempt_routes', '2026_12_07_030000_sandbox_checkouts']
SHARED = ['bootstrap/app.php', 'routes/clubunio-platform.php', 'routes/mobile.php', 'routes/console.php',
          'app/ClubUnio/Mobile/MobileController.php', 'app/ClubUnio/Mobile/MobileInvoiceController.php',
          'app/ClubUnio/Mobile/MobileMemberData.php', 'resources/views/clubunio/platform/show.blade.php',
          'resources/js/platform-app.jsx']
OWNED = sorted([str(p.relative_to(ROOT)).replace('\\', '/') for p in (ROOT / 'app/ClubUnio/Integrations').rglob('*.php')] + [
    'app/ClubUnio/Http/PlatformIntegrationsController.php', 'app/ClubUnio/Mobile/MobileInvoicePaymentController.php',
    'app/Console/Commands/ProcessPaymentEvents.php', 'app/Console/Commands/ProcessSandboxPaymentEvents.php',
    'config/clubunio-integration-platform.php', 'config/clubunio-payment-sandbox.php',
    'routes/clubunio-platform-integrations.php', 'resources/views/clubunio/platform/integrations.blade.php',
    'resources/views/clubunio/payments/sandbox-return.blade.php', 'public/js/clubunio-payment-routing.js',
    'public/css/clubunio-integrations.css',
    'tools/payment-sandbox-native-qa.php', 'tools/payment-sandbox-configure.php',
    'tools/payment-sandbox-stage-migration-sql.php'] + ['database/clubunio/' + n + '.php' for n in MIGRATIONS] + [
    'lang/' + lang + '/' + catalog + '.php' for lang in ['de', 'en'] for catalog in ['integrations', 'payment_routing', 'payment_sandbox', 'invoice_payment']])


def sha(data):
    return hashlib.sha256(data).hexdigest()


def native(data):
    return data.replace(b'\r\n', b'\n').replace(b'clubora.', b'clubunio.')


def add_once(text, marker, anchor, addition, after=True):
    if marker in text:
        return text
    assert text.count(anchor) == 1, 'Stage patch anchor missing/ambiguous: ' + marker
    return text.replace(anchor, anchor + addition if after else addition + anchor, 1)


def patch_shared(name, data):
    newline = '\r\n' if b'\r\n' in data else '\n'
    text = data.decode('utf-8').replace('\r\n', '\n')
    if name == 'bootstrap/app.php':
        text = add_once(text, 'SandboxPublicController::routes()', 'then: function () {', '\n            \\App\\ClubUnio\\Integrations\\Payments\\Sandbox\\SandboxPublicController::routes();')
        text = add_once(text, "dontFlash(['credentials'])", '->withExceptions(function (Exceptions $exceptions) {', "\n        $exceptions->dontFlash(['credentials']);\n        $exceptions->dontReportWhen(fn (\\Throwable $error) => request()->is('payments/sandbox/*'));\n        $exceptions->render(function (\\Throwable $error, Request $request) {\n            if ($request->is('payments/sandbox/*')) {\n                $status = $error instanceof \\Symfony\\Component\\HttpKernel\\Exception\\HttpExceptionInterface ? $error->getStatusCode() : 400;\n                return response()->json(['error' => 'invalid_callback'], $status)->header('Cache-Control', 'no-store');\n            }\n        });")
        if "'credentials.*'" not in text:
            match = re.search(r'\$middleware->trimStrings\(except: \[([^\]]*)\]\);', text)
            assert match, 'Stage trimStrings anchor requires review'
            replacement = match.group(0).replace(']);', ", 'credentials.*']);")
            text = text.replace(match.group(0), replacement, 1)
    elif name == 'routes/clubunio-platform.php':
        if 'clubunio-platform-integrations.php' not in text:
            text += "\nrequire __DIR__.'/clubunio-platform-integrations.php';\n"
    elif name == 'routes/mobile.php':
        anchor = "        Route::get('invoices/{invoice}', [Mobile::class, 'invoice'])->whereNumber('invoice');"
        text = add_once(text, 'MobileInvoicePaymentController::class', anchor, "\n        Route::post('invoices/{invoice}/payment', \\App\\ClubUnio\\Mobile\\MobileInvoicePaymentController::class)->whereNumber('invoice')->middleware('throttle:20,1');\n        Route::get('invoices/{invoice}/payment/{attempt}', [\\App\\ClubUnio\\Mobile\\MobileInvoicePaymentController::class, 'status'])->whereNumber('invoice')->whereNumber('attempt')->middleware('throttle:30,1');")
    elif name == 'routes/console.php':
        if 'clubunio:payment-sandbox:process' not in text:
            text += "\nSchedule::command('clubunio:payment-sandbox:process --limit=50')->everyMinute()->withoutOverlapping(5)\n    ->when(fn () => app(\\App\\ClubUnio\\Integrations\\Payments\\Sandbox\\SandboxGate::class)->enabled());\n"
    elif name == 'resources/views/clubunio/platform/show.blade.php':
        text = add_once(text, 'data-platform-integrations', "@section('content')", "\n@if(app(\\App\\ClubUnio\\Integrations\\IntegrationConnections::class)->available())\n<section class=\"platform-section\"><a href=\"{{ route('clubunio.platform.integrations', $tenant->id) }}\" data-platform-integrations>{{ trans('integrations.title') }}</a></section>\n@endif")
    elif name == 'resources/js/platform-app.jsx':
        text = add_once(text, "from '../../public/js/clubunio-payment-routing.js'", "import { createRoot } from 'react-dom/client';", "\nimport { initializePaymentRoutingForms, handlePaymentRoutingChange } from '../../public/js/clubunio-payment-routing.js';")
        text = add_once(text, 'initializePaymentRoutingForms(document)', '        document.title=page.title;', '        initializePaymentRoutingForms(document);\n', after=False)
        text = add_once(text, 'onChange={handlePaymentRoutingChange}', 'onInput={filter}', ' onChange={handlePaymentRoutingChange}')
    else:
        variable = '$row' if name.endswith('MobileInvoiceController.php') else '$invoice'
        if 'InvoicePaymentService::class)->metadata(' not in text:
            anchor = "'HasPdf' =>" if name.endswith('MobileMemberData.php') else "'currency' => 'CHF', 'has_pdf' => (bool) " + variable + '->bexio_invoice_id'
            indentation = re.search(r'^([ \t]*)' + re.escape(anchor), text, re.M)
            assert indentation, 'Stage DTO indentation anchor requires review'
            text = add_once(text, 'InvoicePaymentService::class)->metadata(', anchor,
                            "'payment' => app(\\App\\ClubUnio\\Integrations\\InvoicePaymentService::class)->metadata(" + variable + "),\n" + indentation.group(1), after=False)
    return text.replace('\n', newline).encode()


def inspect():
    assert not (OUT / 'stage-snapshot.json').exists(), 'Review existing snapshot before rereading'
    names = OWNED + SHARED
    remote = """from pathlib import Path
import base64,hashlib,json,subprocess
root=Path(STAGE_PATH)
assert root.is_dir() and str(root.resolve())==STAGE_PATH
files={}
for name in NAMES:
 p=root/name
 assert not p.is_symlink()
 if not p.exists(): files[name]=None;continue
 assert p.is_file() and p.resolve().is_relative_to(root) and p.stat().st_size<2000000
 data=p.read_bytes();st=p.stat()
 acl=subprocess.check_output(['getfacl','--absolute-names','--omit-header',str(p)],stderr=subprocess.DEVNULL).decode()
 files[name]={'sha256':hashlib.sha256(data).hexdigest(),'body':base64.b64encode(data).decode(),'uid':st.st_uid,'gid':st.st_gid,'mode':st.st_mode&511,'acl':acl}
print(json.dumps({'target':'stage','root':str(root),'files':files}))
""".replace('STAGE_PATH', repr(STAGE_ROOT)).replace('NAMES', repr(names))
    snapshot = subprocess.check_output(['ssh', '-o', 'BatchMode=yes', '-o', 'ConnectTimeout=10', HOST,
                                        'python3 -c ' + shlex.quote(remote)])
    value = json.loads(snapshot)
    assert value['target'] == 'stage' and value['root'] == STAGE_ROOT and set(value['files']) == set(names)
    OUT.mkdir(parents=True, exist_ok=True)
    (OUT / 'stage-snapshot.json').write_bytes(snapshot)
    print(json.dumps({'snapshot_readonly': True, 'target': 'stage', 'files': len(names)}))


def prepare(snapshot_path):
    baseline = json.loads(snapshot_path.read_text(encoding='utf-8'))
    assert baseline['target'] == 'stage' and baseline['root'] == STAGE_ROOT
    assert not (OUT / 'manifest.json').exists(), 'Review existing prepared package'
    proposed = {}; changes = {}; blocked = []; diffs = []
    for name in OWNED + SHARED:
        assert name in baseline['files'], 'Snapshot incomplete: ' + name
        prior = baseline['files'][name]
        old = base64.b64decode(prior['body'], validate=True) if prior else None
        if prior: assert sha(old) == prior['sha256']
        if name == 'resources/js/platform-app.jsx' and old is None:
            continue  # Stage uses the native server-rendered platform; no React asset migration.
        if name in SHARED:
            assert old is not None, 'Shared Stage source missing: ' + name
            try: data = patch_shared(name, old)
            except AssertionError as error: blocked.append({'file': name, 'reason': str(error)});continue
        else:
            data = native((ROOT / name).read_bytes())
            if old is not None and old != data:
                blocked.append({'file': name, 'reason': 'Owned Stage file differs; explicit merge review required'});continue
        if old is not None and name in SHARED:
            diffs += list(difflib.unified_diff(old.decode().splitlines(True), data.decode().splitlines(True), fromfile='stage-before/'+name, tofile='stage-proposed/'+name))
        proposed[name] = data
        changes[name] = {'before_sha256': sha(old) if old is not None else None, 'sha256': sha(data),
                         'operation': 'additive_patch' if name in SHARED else ('create' if old is None else 'unchanged'),
                         'preserve_uid_gid_mode_acl': prior is not None}
    OUT.mkdir(parents=True, exist_ok=True)
    source_manifest = {name: item['sha256'] for name, item in sorted(changes.items())}
    source_digest = sha(json.dumps(source_manifest, sort_keys=True, separators=(',', ':')).encode())
    manifest = {'source_manifest_sha256': source_digest, 'prepared_only': True, 'installable': not blocked, 'target': 'stage', 'root': STAGE_ROOT,
                'app_url': 'https://stage.clubunio.com', 'database': 'clubunio_stage', 'role': 'clubunio_stage_app',
                'migrations': MIGRATIONS, 'files': changes, 'blocked': blocked, 'requires_stage_asset_build': baseline['files'].get('resources/js/platform-app.jsx') is not None,
                'excluded': ['.env', 'DEV database/data/credentials', 'existing accounting modules', 'PROD'],
                'before_apply_required': ['DEV sandbox acceptance proof', 'full backend suite for exact package',
                    'Stage encrypted restore and ACL proof', 'review generated shared-file diffs', 'build assets using Stage baseline',
                    'atomic installer with exact baseline + ACL rollback and route/view cache backup', 'native Stage rollback QA']}
    (OUT / 'manifest.json').write_text(json.dumps(manifest, indent=2))
    (OUT / 'shared-changes.patch').write_text(''.join(diffs))
    if snapshot_path.resolve() != (OUT / 'stage-snapshot.json').resolve(): (OUT / 'stage-snapshot.json').write_bytes(snapshot_path.read_bytes())
    (OUT / 'install.py').write_bytes((ROOT / 'deploy/install-payment-sandbox-stage.py').read_bytes())
    (OUT / 'database.py').write_bytes((ROOT / 'deploy/payment-sandbox-stage-database.py').read_bytes())
    (OUT / 'worker.py').write_bytes((ROOT / 'deploy/payment-sandbox-worker.py').read_bytes())
    source_dir = OUT / 'proposed'
    for name, data in proposed.items():
        path = source_dir / name;path.parent.mkdir(parents=True, exist_ok=True);path.write_bytes(data)
    if not blocked:
        with tarfile.open(OUT / 'payment-sandbox-stage.tar.gz', 'w:gz') as archive:
            for name, data in proposed.items():
                entry = tarfile.TarInfo(name);entry.size = len(data);entry.mode = 0o640
                archive.addfile(entry, io.BytesIO(data))
    emitter = subprocess.run(['php', str(ROOT / 'tools/payment-sandbox-stage-migration-sql.php')], cwd=ROOT, capture_output=True, check=True)
    ddl = json.loads(emitter.stdout.decode('utf-8-sig'))
    assert ddl['migrations'] == MIGRATIONS and len(ddl['sql']) == 44
    (OUT / 'ddl.json').write_text(json.dumps(ddl, indent=2))
    print(json.dumps({'prepared_only': True, 'target': 'stage', 'files': len(changes), 'blocked': blocked,
                      'manifest': str(OUT / 'manifest.json'), 'apply_available': True, 'source_manifest_sha256': source_digest}))


def seal(args):
    receipts = {'dev-installed.json': args.dev_receipt, 'provider-e2e.json': args.provider_receipt,
                'full-suite.json': args.suite_receipt, 'backup-verified.json': args.backup_receipt}
    assert all(receipts.values()), 'All DEV/provider/suite/Stage-restore receipts are required'
    manifest = json.loads((OUT / 'manifest.json').read_text())
    assert manifest['installable'] and not manifest['blocked']
    for name in OWNED:
        assert sha(native((ROOT / name).read_bytes())) == manifest['files'][name]['sha256'], 'Prepared local provider source changed: ' + name
    assert (OUT / 'install.py').read_bytes() == (ROOT / 'deploy/install-payment-sandbox-stage.py').read_bytes()
    assert (OUT / 'database.py').read_bytes() == (ROOT / 'deploy/payment-sandbox-stage-database.py').read_bytes()
    assert (OUT / 'worker.py').read_bytes() == (ROOT / 'deploy/payment-sandbox-worker.py').read_bytes()
    for name, path in receipts.items(): (OUT / name).write_bytes(path.read_bytes())
    artifacts = ['manifest.json', 'stage-snapshot.json', 'ddl.json', 'payment-sandbox-stage.tar.gz', 'install.py', 'database.py', 'worker.py']
    gates = {'version': 1, 'target': 'stage', 'root': STAGE_ROOT,
             'artifacts': {n: sha((OUT / n).read_bytes()) for n in artifacts},
             'receipts': {n: sha((OUT / n).read_bytes()) for n in receipts}}
    (OUT / 'promotion-gates.json').write_text(json.dumps(gates, indent=2))
    spec = importlib.util.spec_from_file_location('stage_database_gate', OUT / 'database.py')
    database = importlib.util.module_from_spec(spec);spec.loader.exec_module(database);database.HOME = OUT
    try: database.promotion_gates()
    except Exception:
        (OUT / 'promotion-gates.json').unlink();raise
    print(json.dumps({'sealed': True, 'target': 'stage', 'source_manifest_sha256': manifest['source_manifest_sha256']}))


def upload(apply=False):
    names = ['manifest.json', 'stage-snapshot.json', 'ddl.json', 'payment-sandbox-stage.tar.gz', 'install.py', 'database.py', 'worker.py']
    if apply:
        gates = json.loads((OUT / 'promotion-gates.json').read_text())
        for n, digest in {**gates['artifacts'], **gates['receipts']}.items(): assert sha((OUT / n).read_bytes()) == digest
        manifest = json.loads((OUT / 'manifest.json').read_text())
        for n in OWNED: assert sha(native((ROOT / n).read_bytes())) == manifest['files'][n]['sha256'], 'Source changed after acceptance: ' + n
        names += ['promotion-gates.json', *gates['receipts']]
    home = '/root/clubunio-releases/payment-sandbox-stage-20261207'
    guard = "from pathlib import Path;import os;p=Path(" + repr(home) + ");assert not p.is_symlink();p.mkdir(parents=True,exist_ok=True,mode=448);assert not (p/'before.json').exists();os.chmod(p,448)"
    subprocess.run(['ssh', HOST, 'python3 -c ' + shlex.quote(guard)], check=True)
    subprocess.run(['scp', '-q', *[str(OUT / n) for n in names], HOST + ':' + home + '/'], check=True)
    if apply: subprocess.run(['ssh', HOST, 'python3 ' + home + '/install.py apply'], check=True)
    else: print(json.dumps({'uploaded_prepare_only': True, 'target': 'stage', 'runtime_changed': False}))


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('operation', choices=['inspect', 'prepare', 'seal', 'upload', 'apply'])
    parser.add_argument('--snapshot', type=Path, default=OUT / 'stage-snapshot.json')
    parser.add_argument('--output', type=Path, default=OUT)
    for name in ['dev', 'provider', 'suite', 'backup']: parser.add_argument('--' + name + '-receipt', type=Path)
    args = parser.parse_args()
    globals()['OUT'] = args.output
    if args.operation == 'inspect': inspect()
    elif args.operation == 'prepare': prepare(args.snapshot)
    elif args.operation == 'seal': seal(args)
    elif args.operation == 'upload': upload()
    else: upload(apply=True)


if __name__ == '__main__': main()
