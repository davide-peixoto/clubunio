<?php

// Read original evidence only; never write membership, inventory, signatures or integrity flags.
if (PHP_SAPI !== 'cli' || ! in_array(count($argv), [3, 4], true) || ! in_array($argv[1], ['dev', 'stage', 'prod'], true)) exit(2);
$target = $argv[1];
$privateSource = ($argv[3] ?? null) === '--verify-provisioned-private-source';
if (count($argv) === 4 && (! $privateSource || $target !== 'prod')) exit(2);
$roots = ['dev' => '/var/www/svs-laravel/current', 'stage' => '/home/runcloud/webapps/ClubUnioStage', 'prod' => '/home/runcloud/webapps/ClubUnioProd'];
$root = realpath($argv[2]);
if ($root !== realpath($roots[$target])) exit(2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = Illuminate\Support\Facades\DB::connection('clubunio');
if ($db->getDriverName() !== 'pgsql' || $db->selectOne('SELECT current_database() AS name')->name !== 'clubunio_'.$target) exit(2);
umask(0077);
$home = ($target === 'dev' ? '/home/admin' : '/root/clubunio-releases').'/material-history-20261203';
if (! is_dir($home)) mkdir($home, 0700, true);
$output = $home.'/pdfs-'.$target;
if (! is_dir($output)) mkdir($output, 0700);
Illuminate\Support\Facades\Mail::fake();
Illuminate\Support\Facades\Queue::fake();
Illuminate\Support\Facades\Event::fake();
Illuminate\Support\Facades\Notification::fake();
$db->beginTransaction();
$db->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
$originalAzure = config('clubunio-integrations.azure');
$report = [];
try {
    foreach (App\ClubUnio\Models\Tenant::orderBy('id')->get() as $tenant) {
        $records = App\ClubUnio\Models\LegacyMaterialReceipt::where('tenant_id', $tenant->id)->orderBy('id')->get();
        if ($records->isEmpty()) continue;
        if ($privateSource) {
            if ($tenant->slug !== 'sv-sissach' || (int) $tenant->id !== 12) throw new LogicException('Exact private source tenant required');
            $profile = $db->table('clubunio.tenant_storage_profiles')->where('tenant_id', $tenant->id)
                ->where('id', '85a44b9e-1321-4108-b666-8521f1874ef8')->where('provider', 'azure')
                ->where('account', 'vatspesendateien')->where('container', 'svs-prod-private')->sole();
            $key = Illuminate\Support\Facades\Crypt::decryptString($profile->encrypted_key);
            if (strlen(base64_decode($key, true) ?: '') !== 64) throw new LogicException('Private source credential invalid');
            // Process-local GET-only source reader. No profile activation or runtime configuration writes.
            config(['clubunio-integrations.azure' => ['enabled' => true, 'tenant_slug' => 'sv-sissach',
                'account' => $profile->account, 'container' => $profile->container, 'key' => $key]]);
            unset($key);
        }
        $actor = App\ClubUnio\Models\Account::where('active', true)->where('api_only', false)
            ->whereIn('id', $db->table('clubunio.tenant_accounts')->where('tenant_id', $tenant->id)->whereIn('role', ['admin', 'office'])->select('account_id'))
            ->orderBy('id')->get()->first(fn ($a) => app(App\ClubUnio\Services\MaterialInventoryAccess::class)->capabilities($a, $tenant)['chief']);
        foreach ($records as $record) {
            foreach (['original' => true, 'preferred' => false] as $kind => $original) {
                $item = ['tenant_id' => $tenant->id, 'receipt_id' => $record->id, 'source_id' => $record->source_id, 'kind' => $kind];
                try {
                    if (! $actor) throw new LogicException('No existing chief');
                    if ($record->legacy_read_only || $record->integrity_state === 'source_metadata_only') {
                        // Operator-only evidence verification, not a public download or integrity activation.
                        $documentId = $original ? $record->original_document_id : ($record->signed_document_id ?: $record->original_document_id);
                        $expected = $original ? $record->original_sha256 : ($record->signed_sha256 ?: $record->original_sha256);
                        $document = App\ClubUnio\Models\MemberDocument::where('tenant_id', $tenant->id)
                            ->where('member_id', $record->member_id)->where('active', true)->findOrFail($documentId);
                        $bytes = app(App\ClubUnio\Services\TenantDocumentStorage::class)->read($tenant, $document->storage_path, $document->filename);
                        if (! is_string($expected) || ! preg_match('/^[a-f0-9]{64}$/D', $expected)
                            || ! hash_equals($expected, hash('sha256', $bytes))) throw new LogicException('Evidence hash differs');
                        $item['metadata_only_unchanged'] = true;
                    } else {
                        $response = app(App\ClubUnio\Services\LegacyMaterialReceiptService::class)->pdf($actor, $tenant, $record->id, true, $original);
                        $bytes = $response->getContent();
                        if ($response->getStatusCode() !== 200) throw new LogicException('Invalid response');
                    }
                    if (! str_starts_with($bytes, '%PDF-')) throw new LogicException('Invalid PDF');
                    $file = $record->id.'-'.$kind.'.pdf';
                    if (file_exists($output.'/'.$file) && hash_file('sha256', $output.'/'.$file) !== hash('sha256', $bytes)) throw new LogicException('Evidence changed');
                    file_put_contents($output.'/'.$file, $bytes);
                    chmod($output.'/'.$file, 0600);
                    $item += ['verified' => true, 'file' => $file, 'sha256' => hash('sha256', $bytes), 'bytes' => strlen($bytes)];
                } catch (Throwable $e) {
                    $item += ['verified' => false, 'error_type' => $e::class,
                        'error_code' => $e->getCode(),
                        'reason' => in_array($e->getMessage(), ['Document storage disabled', 'Document not found',
                            'Document storage unavailable', 'Evidence hash differs', 'No existing chief'], true) ? $e->getMessage() : 'Evidence verification failed',
                        'status' => $e instanceof Symfony\Component\HttpKernel\Exception\HttpExceptionInterface ? $e->getStatusCode() : null];
                }
                $report[] = $item;
            }
        }
    }
} finally {
    config(['clubunio-integrations.azure' => $originalAzure]);
    $db->rollBack();
}
file_put_contents($home.'/pdf-audit-'.$target.($privateSource ? '-private-source' : '').'.json', json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode(['target' => $target, 'documents' => count($report), 'verified' => count(array_filter($report, fn ($r) => $r['verified'])), 'db_writes' => 0], JSON_THROW_ON_ERROR).PHP_EOL;
