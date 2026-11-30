"""Pinned PROD invoice-authorization hotfix; preserve deployed instance variants."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import socket
import subprocess

BASE = Path('/home/runcloud/webapps/ClubUnioProd')
BACKUP = Path('/root/clubunio-releases/mobile-office-invoices-20261130')
PHP = '/RunCloud/Packages/php83rc/bin/php'
PREFIX = 'app/ClubUnio/Mobile/'
EXPECTED = {
    'MobileAccess.php': '1cf7c7b19af4a7fabb6d716efdd37e20445b9fbcaa97142ef10164fe0a822a69',
    'MobileMemberData.php': '214736d13ca21245ad2ec3a69a889466d7214ba60048a802800c49c840671bae',
    'MobileInvoiceController.php': 'cce1a64f7a4f14b19e8c2dab465bb66f7df4dc7f85a06360de9e679e04dec41a',
}


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def replace_once(source, old, new):
    assert source.count(old) == 1, 'Unexpected runtime source; abort'
    return source.replace(old, new, 1)


def candidate(name, source):
    if name == 'MobileAccess.php':
        source = replace_once(source,
            'use App\\ClubUnio\\Services\\MemberAccessService;',
            'use App\\ClubUnio\\Services\\MemberAccessService;\nuse App\\ClubUnio\\Services\\ModulePermissionService;')
        source = replace_once(source, '    public function invoice(Account $actor, Tenant $tenant, int $id)',
            "    public function canViewAllInvoices(Account $actor, Tenant $tenant): bool\n"
            "    {\n        $this->enter($actor, $tenant);\n\n"
            "        return app(ModulePermissionService::class)->allows($actor, $tenant, 'invoices', 'view');\n    }\n\n"
            '    public function invoice(Account $actor, Tenant $tenant, int $id)')
        source = replace_once(source,
            "        if (! $this->admin($actor, $tenant)) {\n            $query->whereIn('member_id',",
            "        if (! $this->canViewAllInvoices($actor, $tenant)) {\n            $query->whereIn('member_id',")
    elif name == 'MobileInvoiceController.php':
        source = replace_once(source, '! $access->admin($actor, $tenant)', '! $access->canViewAllInvoices($actor, $tenant)')
    else:
        source = replace_once(source,
            "'CanReadInvoices' => !$teamRestricted && ($own || app(MobileAccess::class)->admin($actor, $tenant))",
            "'CanReadInvoices' => !$teamRestricted && ($own || app(MobileAccess::class)->canViewAllInvoices($actor, $tenant))")
        source = replace_once(source,
            'abort_unless(app(MobileAccess::class)->admin($actor, $tenant) || $this->represented($actor, $tenant, $id), 403);',
            'abort_unless(app(MobileAccess::class)->canViewAllInvoices($actor, $tenant) || $this->represented($actor, $tenant, $id), 403);')
    return source


VERIFY = r'''<?php
try {
$root='/home/runcloud/webapps/ClubUnioProd';require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Http::preventStrayRequests();
$db=Illuminate\Support\Facades\DB::connection('clubunio');
if($db->getDatabaseName()!=='clubunio_prod')throw new RuntimeException('Wrong database');
$db->beginTransaction();$db->statement('SET TRANSACTION READ ONLY');
try {
 $t=App\ClubUnio\Models\Tenant::where('slug','sv-sissach')->sole();
 $id=$db->table('clubunio.tenant_accounts as membership')->join('clubunio.accounts as account','account.id','=','membership.account_id')
    ->where('membership.tenant_id',$t->id)->where('membership.role','office')->where('account.active',true)->where('account.api_only',false)->value('membership.account_id');
 $a=App\ClubUnio\Models\Account::findOrFail($id);
 $app->instance('request',Illuminate\Http\Request::create('/api/mobile/v1/clubs/'.$t->id.'/invoices'));
 $i=app(App\ClubUnio\Services\InvoiceAccessService::class)->visible($a,$t)->firstOrFail();
 $d=app(App\ClubUnio\Mobile\MobileMemberData::class)->details($a,$t,$i->member_id);
 $list=app(App\ClubUnio\Mobile\MobileInvoiceController::class)->query($a,$t)->whereKey($i->id)->exists();
 $direct=app(App\ClubUnio\Mobile\MobileAccess::class)->invoice($a,$t,$i->id)->id===$i->id;
 $legacy=app(App\ClubUnio\Mobile\MobileMemberData::class)->invoices(request(),$a,$t,$i->member_id);
 echo json_encode(['dossier'=>$d['CanReadInvoices']===true,'list'=>$list,'direct'=>$direct,'member_list'=>$legacy['totalRecordCount']>0]);
} finally {$db->rollBack();}
} catch(Throwable $e) {fwrite(STDERR,get_class($e));exit(2);}
'''


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--apply', action='store_true')
    parser.add_argument('--retry-rolled-back', action='store_true')
    args = parser.parse_args()
    assert os.geteuid() == 0 and socket.getfqdn() == 'vps.clubunio.com'
    os.umask(0o077)
    protected_paths = ['.env', 'composer.lock', 'config/auth.php']
    protected = {p: digest(BASE / p) for p in protected_paths}
    for name, expected in EXPECTED.items():
        assert digest(BASE / PREFIX / name) == expected, 'Concurrent runtime source change: ' + name
        assert (BASE / PREFIX / name).stat().st_uid == 0, 'Expected root-owned source'
    if not args.apply:
        for name in EXPECTED:
            value = candidate(name, (BASE / PREFIX / name).read_text(encoding='utf-8'))
            subprocess.run([PHP, '-l'], input=value.encode(), check=True, capture_output=True)
        print('Candidates validated; PROD unchanged.')
        return
    if BACKUP.exists():
        assert args.retry_rolled_back and not (BACKUP / 'verified.json').exists(), 'Existing successful release preserved'
        assert all(digest(BACKUP / (name + '.before')) == value for name, value in EXPECTED.items())
    else:
        assert not args.retry_rolled_back
        BACKUP.mkdir(parents=True, mode=0o700)
    candidates = {}
    for name in EXPECTED:
        src = BASE / PREFIX / name
        if not (BACKUP / (name + '.before')).exists():
            shutil.copy2(src, BACKUP / (name + '.before'))
        target = BACKUP / name
        shutil.copy2(src, target)
        target.write_text(candidate(name, src.read_text(encoding='utf-8')), encoding='utf-8')
        subprocess.run([PHP, '-l', str(target)], check=True, capture_output=True)
        candidates[name] = digest(target)
    (BACKUP / 'manifest.json').write_text(json.dumps({'before': EXPECTED, 'candidate': candidates, 'protected': protected}, indent=2))
    applied = []
    try:
        for name in EXPECTED:
            dest = BASE / PREFIX / name
            assert digest(dest) == EXPECTED[name]
            temp = dest.with_suffix('.php.office-invoices-tmp')
            assert not temp.exists()
            shutil.copy2(BACKUP / name, temp)
            os.replace(temp, dest)
            applied.append(name)
        subprocess.run(['systemctl', 'reload', 'php83rc-fpm'], check=True)
        result = subprocess.run(['runuser', '-u', 'clubunio-prod', '--', PHP], input=VERIFY.encode(), capture_output=True)
        (BACKUP / 'check-private.log').write_bytes(result.stdout + b'\n' + result.stderr)
        result.check_returncode()
        checks = json.loads(result.stdout)
        assert checks and all(value is True for value in checks.values()), checks
        assert all(digest(BASE / p) == value for p, value in protected.items())
        (BACKUP / 'verified.json').write_text(json.dumps(checks, indent=2))
        print(json.dumps({'environment': 'prod', 'checks': checks, 'databaseWrites': False, 'providerRequests': False}))
    except BaseException:
        for name in reversed(applied):
            dest = BASE / PREFIX / name
            temp = dest.with_suffix('.php.office-invoices-rollback')
            shutil.copy2(BACKUP / (name + '.before'), temp)
            os.replace(temp, dest)
        subprocess.run(['systemctl', 'reload', 'php83rc-fpm'], check=True)
        raise


if __name__ == '__main__':
    main()
