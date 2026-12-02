<?php

// Operator-only, preview-hash guarded repair of embedded imported references.
use App\ClubUnio\Models\{Account, Registration, Tenant};
use App\ClubUnio\Services\{ModulePermissionService, RegistrationLookupReferences};
use Illuminate\Support\Facades\{Crypt, DB, Http, Mail, Queue};

if (PHP_SAPI !== 'cli' || ! in_array($argv[2] ?? '', ['dev', 'stage', 'prod'], true)
    || ! in_array($argv[3] ?? '', ['preview', 'test', 'apply'], true)) exit(2);
$root = realpath($argv[1]); $target = $argv[2]; $mode = $argv[3];
require $root.'/vendor/autoload.php';
require_once __DIR__.'/RegistrationLookupReferences.php';
$app = require $root.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Http::preventStrayRequests(); Mail::fake(); Queue::fake();
$db = DB::connection('clubunio');
if ($db->getDatabaseName() !== 'clubunio_'.$target || (new Tenant)->getTable() !== 'clubunio.tenants') exit(2);
$sourceFile = $argv[4] ?? ''; $sourceHash = $argv[5] ?? '';
if (! is_file($sourceFile) || ! hash_equals($sourceHash, hash_file('sha256', $sourceFile))) exit(2);
$source = json_decode(file_get_contents($sourceFile), true, 512, JSON_THROW_ON_ERROR);
if (($source['database'] ?? '') !== 'clubunio_stage_refresh_20261110' || $source['tenant_id'] !== 1
    || count($source['catalogs']['countries']) !== 250 || count($source['catalogs']['genders']) !== 3) exit(2);
$db->beginTransaction();
try {
    $db->select('SELECT pg_advisory_xact_lock(20261202, 3)');
    $actor = Account::where('username', 'davide.peixoto@svsissach.ch')->where('active', true)->sole();
    $tenants = Tenant::whereIn('slug', ['sv-sissach', 'sv-sissach-refresh'])->orderBy('id')->lockForUpdate()->get();
    if ($tenants->isEmpty()) throw new LogicException('Missing repair tenant');
    $plan = []; $before = []; $replacements = []; $counts = []; $fingerprints = [];
    foreach ($tenants as $tenant) {
        app(ModulePermissionService::class)->authorize($actor, $tenant, 'registrations', 'update');
        $catalogs = [];
        foreach (array_unique(RegistrationLookupReferences::FIELDS) as $table) {
            $columns = ['id', 'code']; if ($table === 'countries') $columns[] = 'iso3';
            $catalogs[$table] = $db->table('clubunio.'.$table)->where('tenant_id', $tenant->id)->orderBy('id')->get($columns)->map(fn ($r) => (array) $r)->all();
        }
        $fingerprints[$tenant->id] = $catalogs;
        $counts[$tenant->slug] = ['scanned' => 0, 'registrations' => 0, 'fields' => array_fill_keys(array_keys(RegistrationLookupReferences::FIELDS), 0)];
        foreach (Registration::where('tenant_id', $tenant->id)->whereNotNull('legacy_id')->orderBy('id')->lockForUpdate()->get() as $record) {
            $counts[$tenant->slug]['scanned']++;
            $details = json_decode(Crypt::decryptString($record->applicant_encrypted), true, 512, JSON_THROW_ON_ERROR);
            $next = RegistrationLookupReferences::recover($details, $source['catalogs'], $catalogs);
            if ($next === $details) continue;
            $fields = [];
            foreach (RegistrationLookupReferences::FIELDS as $field => $table) {
                if (($next[$field] ?? null) !== ($details[$field] ?? null)) {
                    $fields[$field] = ['from' => $details[$field], 'to' => $next[$field]];
                    $counts[$tenant->slug]['fields'][$field]++;
                }
            }
            $counts[$tenant->slug]['registrations']++;
            $before[$record->id] = $record->only(['id', 'tenant_id', 'applicant_encrypted', 'revision', 'updated_at']);
            $plan[$record->id] = ['tenant' => $tenant->id, 'revision' => $record->revision, 'payload_hash' => hash('sha256', $record->applicant_encrypted), 'fields' => $fields];
            $replacements[$record->id] = $next;
        }
    }
    $hash = hash('sha256', json_encode([$target, $sourceHash, $plan, $fingerprints], JSON_THROW_ON_ERROR));
    $report = ['target' => $target, 'mode' => $mode, 'source_sha256' => $sourceHash, 'plan_hash' => $hash, 'counts' => $counts, 'data_changes' => 0];
    if ($mode === 'preview') { $db->rollBack(); echo json_encode($report, JSON_THROW_ON_ERROR).PHP_EOL; exit; }
    if (! hash_equals($hash, $argv[6] ?? '')) throw new LogicException('Repair changed since preview');
    $directory = $argv[7] ?? '';
    if (! str_starts_with($directory, '/root/') && ! str_starts_with($directory, '/var/backups/')) throw new LogicException('Private backup path required');
    if (! is_dir($directory) || (fileperms($directory) & 0077) !== 0) throw new LogicException('Backup directory must be private');
    $serialized = json_encode(['target' => $target, 'plan_hash' => $hash, 'rows' => $before], JSON_THROW_ON_ERROR);
    $backup = $directory.'/'.$target.'-'.$mode.'-before.enc';
    $handle = fopen($backup, 'x'); if (! $handle) throw new LogicException('Existing backup'); chmod($backup, 0600);
    fwrite($handle, Crypt::encryptString($serialized)); fflush($handle); if (function_exists('fsync')) fsync($handle); fclose($handle);
    if (Crypt::decryptString(file_get_contents($backup)) !== $serialized) throw new LogicException('Backup readback mismatch');
    $auditIds = [];
    foreach ($plan as $id => $entry) {
        $written = $db->table('clubunio.registrations')->where('tenant_id', $entry['tenant'])->where('id', $id)->where('revision', $entry['revision'])
            ->where('applicant_encrypted', $before[$id]['applicant_encrypted'])->update([
                'applicant_encrypted' => Crypt::encryptString(json_encode($replacements[$id], JSON_THROW_ON_ERROR)),
                'revision' => $entry['revision'] + 1, 'updated_at' => now(),
            ]);
        if ($written !== 1) throw new LogicException('Concurrent registration update');
        $auditIds[] = $db->table('clubunio.object_changes')->insertGetId(['tenant_id' => $entry['tenant'], 'actor_id' => $actor->id,
            'object_type' => 'registrations', 'object_id' => $id, 'before_value' => null,
            'after_value' => json_encode(['operation' => 'embedded_lookup_reference_repair', 'source_sha256' => $sourceHash, 'revision' => $entry['revision'] + 1, 'fields' => $entry['fields']], JSON_THROW_ON_ERROR)]);
        $saved = Registration::findOrFail($id);
        if (json_decode(Crypt::decryptString($saved->applicant_encrypted), true, 512, JSON_THROW_ON_ERROR) !== $replacements[$id]) throw new LogicException('Persisted payload mismatch');
    }
    if ($mode === 'test') {
        // Exercise the exact encrypted backup as a restore, then roll back the rehearsal.
        $restore = json_decode(Crypt::decryptString(file_get_contents($backup)), true, 512, JSON_THROW_ON_ERROR);
        foreach ($restore['rows'] as $id => $row) {
            unset($row['id']); $db->table('clubunio.registrations')->where('id', $id)->update($row);
            $actual = Registration::findOrFail($id)->only(array_keys($before[$id]));
            if (json_encode($actual, JSON_THROW_ON_ERROR) !== json_encode($before[$id], JSON_THROW_ON_ERROR)) throw new LogicException('Restore mismatch');
        }
        $db->table('clubunio.object_changes')->whereIn('id', $auditIds)->delete();
        $db->rollBack(); $report['restore_verified'] = true; $report['rollback'] = true;
    } else {
        $db->commit(); $report['data_changes'] = count($plan); $report['audit_rows'] = count($auditIds);
    }
    $report['backup'] = $backup;
    echo json_encode($report, JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    while ($db->transactionLevel()) $db->rollBack();
    fwrite(STDERR, json_encode(['failed' => true, 'class' => $e::class, 'reason' => $e instanceof LogicException ? $e->getMessage() : null]).PHP_EOL); exit(1);
}
