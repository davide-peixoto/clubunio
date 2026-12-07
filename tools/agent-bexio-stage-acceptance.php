<?php

// Explicit real-provider acceptance, synthetic data only. Never a PROD release tool.
if (PHP_SAPI !== 'cli' || ! in_array($argv[1] ?? '', ['prepare', 'contact', 'send', 'check', 'status'], true)) exit(2);
$root = '/home/runcloud/webapps/ClubUnioStage';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! in_array($argv[2] ?? 'de', ['de', 'en'], true)) exit(2);
app()->setLocale($argv[2] ?? 'de');

use App\ClubUnio\Models\{Account, Invoice, Member, Setting, Tenant};
use App\ClubUnio\Services\{BexioConnectionService, BexioContactClient, BexioContactPayload, BexioInvoiceVerification, BexioSandboxClient, InvoiceWorkflowService, SettingsService};
use App\ClubUnio\Assistant\AssistantBexioTransfer;
use Illuminate\Support\Facades\{Crypt, DB, Mail, Notification, Queue};

$phase = $argv[1];
set_exception_handler(function (Throwable $e) use (&$phase): void {
    // Provider exception chains can contain credentials or response bodies.
    fwrite(STDERR, json_encode(['failed' => true, 'phase' => $phase, 'class' => get_class($e),
        'code' => method_exists($e, 'getStatusCode') ? $e->getStatusCode() : (int) $e->getCode()])."\n");
    exit(1);
});
$db = DB::connection('clubunio');
abort_unless(config('app.url') === 'https://stage.clubunio.com' && $db->getDriverName() === 'pgsql'
    && $db->getDatabaseName() === 'clubunio_stage'
    && $db->selectOne('select current_user as name')->name === 'clubunio_stage_app', 403);
$tenant = Tenant::where('slug', 'sv-sissach')->sole();
$actor = Account::findOrFail(20);
abort_unless($actor->active && ! $actor->api_only && BexioConnectionService::canManage($actor, $tenant), 403);
Mail::fake(); Notification::fake(); Queue::fake();
$home = $root.'/storage/app/private/agent-bexio-stage-20261207';
if (! is_dir($home)) { mkdir($home, 0700, true); }
$lock = fopen($home.'/lock', 'c');
abort_unless($lock && flock($lock, LOCK_EX | LOCK_NB), 409);
$file = $home.'/state.json';
$state = is_file($file) ? json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) : [];
$persist = function () use (&$state, $file): void {
    $temp = $file.'.next';
    $h = fopen($temp, 'wb');
    if (! $h) throw new RuntimeException('Journal unavailable');
    chmod($temp, 0600);
    fwrite($h, json_encode($state, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
    fflush($h); fsync($h); fclose($h);
    if (! rename($temp, $file)) throw new RuntimeException('Journal publish failed');
};
$token = app(BexioConnectionService::class)->accessToken($tenant);
$sandbox = app(BexioSandboxClient::class);
$sandbox->verify($token);
$marker = 'ClubUnio Stage Bexio acceptance 20261207';

if ($phase === 'prepare') {
    abort_unless($state === [], 409);
    // All IDs are checked against the actual test-company catalog before changes.
    foreach (['/3.0/currencies' => [1, 'CHF'], '/3.0/banking/accounts' => [1, 'Musterbank'],
        '/2.0/unit' => [1, 'Stk'], '/2.0/language' => [1, 'Deutsch'], '/2.0/payment_type' => [4, 'Rechnung']] as $path => [$id, $name]) {
        $rows = array_values(array_filter($sandbox->get($token, $path), fn ($r) => ($r['id'] ?? null) === $id && ($r['name'] ?? null) === $name));
        abort_unless(count($rows) === 1, 409);
    }
    $taxes = array_values(array_filter($sandbox->get($token, '/3.0/taxes'), fn ($r) => ($r['id'] ?? null) === 3
        && ($r['code'] ?? null) === 'UEX' && ($r['is_active'] ?? false) && (string) ($r['value'] ?? '') === '0'));
    abort_unless(count($taxes) === 1 && ($sandbox->get($token, '/3.0/users/me')['id'] ?? null) === 1, 409);
    $values = ['BEXIO_LANGUAGE_ID' => '1', 'BEXIO_BANK_ACCOUNT_ID' => '1', 'BEXIO_CURRENCY_ID' => '1',
        'BEXIO_INVOICE_DUE_DAYS' => '20', 'BEXIO_MWST_TYPE' => '2', 'BEXIO_PAYMENT_TYPE_ID' => '4',
        'BEXIO_TAX_ID' => '3', 'BEXIO_UNIT_ID' => '1', 'BEXIO_USER_ID' => '1', 'BEXIO_OWNER_ID' => '1'];
    $state = ['marker' => $marker, 'tenant_id' => $tenant->id, 'actor_id' => $actor->id, 'phase' => 'preparing',
        'settings_before_encrypted' => Setting::where('tenant_id', $tenant->id)->where('area', 'bexio')
            ->whereIn('key', array_keys($values))->get()->map->getAttributes()->all()];
    $persist();
    $db->transaction(function () use ($db, $tenant, $actor, $values, $marker, &$state) {
        Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
        foreach ($values as $key => $value) {
            $row = Setting::where('tenant_id', $tenant->id)->where('area', 'bexio')->where('key', $key)->first();
            if (! $row) {
                $row = new Setting;
                $row->forceFill(['tenant_id' => $tenant->id, 'area' => 'bexio', 'key' => $key, 'label' => $key,
                    'value_type' => 'integer', 'is_secret' => false, 'enabled' => true, 'encrypted_value' => Crypt::encryptString($value)])->saveOrFail();
                $db->table('clubora.setting_changes')->insert(['tenant_id' => $tenant->id, 'setting_id' => $row->id, 'actor_id' => $actor->id]);
            } else {
                app(SettingsService::class)->update($actor, $tenant, $row->id, $value);
                $row->refresh()->forceFill(['enabled' => true])->saveOrFail();
            }
        }
        abort_if(Member::where('tenant_id', $tenant->id)->where('member_number', '20261207001')->exists(), 409);
        $member = new Member;
        $member->forceFill(['tenant_id' => $tenant->id, 'member_number' => '20261207001', 'first_name' => 'Synthetic',
            'last_name' => $marker, 'birth_date' => '2000-01-01', 'street' => 'Teststrasse', 'house_number' => '1',
            'postal_code' => '4450', 'city' => 'Sissach', 'email' => 'stage-bexio-qa@example.invalid',
            'billing_recipient_mode' => 'self'])->saveOrFail();
        $db->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
            'object_type' => 'members', 'object_id' => $member->id, 'after_value' => json_encode(['action' => 'synthetic_stage_bexio_acceptance', 'marker' => $marker])]);
        $workflow = app(InvoiceWorkflowService::class);
        $category = $db->table('clubora.invoice_categories')->where('tenant_id', $tenant->id)->where('active', true)->where('code', 'other')->sole();
        $invoice = $workflow->create($actor, $tenant, ['member_id' => $member->id, 'invoice_category_id' => $category->id,
            'tax_mode' => 'exempt', 'notes' => $marker.'; synthetic test only; no delivery or payment']);
        foreach ([['Synthetic Stage test item A', '12.34', '0.20'], ['Synthetic Stage test item B', '7.88', '0.00']] as [$description, $gross, $discount]) {
            $invoice = $workflow->change($actor, $tenant, $invoice->id, (int) $invoice->revision, 'line',
                ['description' => $description, 'gross_amount' => $gross, 'discount' => $discount]);
        }
        $invoice = $workflow->change($actor, $tenant, $invoice->id, (int) $invoice->revision, 'release');
        $state += ['member_id' => $member->id, 'invoice_id' => $invoice->id];
        $state['phase'] = 'prepared';
    });
    $persist();
}

if ($phase === 'contact') {
    abort_unless(in_array($state['phase'] ?? '', ['prepared', 'contact_writing', 'contact_created', 'contact_ready'], true), 409);
    $member = Member::where('tenant_id', $tenant->id)->findOrFail($state['member_id']);
    abort_unless($member->last_name === $marker && (string) $member->member_number === '20261207001', 409);
    $expected = app(BexioContactPayload::class)->build($tenant, $member) + ['mail_second' => null];
    $client = app(BexioContactClient::class);
    $remote = ! empty($state['contact_id']) ? $client->get($tenant, $state['contact_id']) : $client->findByNumber($tenant, $expected['nr']);
    if (! $remote && $state['phase'] === 'prepared') {
        $state['phase'] = 'contact_writing'; $persist();
        // Explicit single synthetic POST in this process only; no persistent switch or scheduler activation.
        config(['clubunio-bexio-contacts.allow_writes' => true]);
        $sandbox->verify($token);
        $remote = $client->create($tenant, $expected + ['remarks' => $marker]);
        $state['contact_id'] = $remote['id']; $state['phase'] = 'contact_created'; $persist();
        $remote = $client->get($tenant, $remote['id']);
    }
    // A missing remote after an interrupted POST is never permission to POST again.
    abort_unless($remote && app(BexioInvoiceVerification::class)->contact($expected, $remote)
        && ($remote['remarks'] ?? '') === $marker, 409);
    $db->transaction(function () use ($db, $member, $remote, $tenant, $actor) {
        $member = Member::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($member->id);
        abort_unless(! $member->bexio_contact_id || (int) $member->bexio_contact_id === $remote['id'], 409);
        if (! $member->bexio_contact_id) {
            $member->forceFill(['bexio_contact_id' => $remote['id'], 'billing_bexio_revision' => (int) $member->billing_bexio_revision + 1])->saveOrFail();
            $db->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                'object_type' => 'members', 'object_id' => $member->id, 'after_value' => json_encode(['action' => 'synthetic_verified_bexio_contact', 'contact_id' => $remote['id']])]);
        }
    });
    $state['contact_id'] = $remote['id']; $state['phase'] = 'contact_ready'; $persist();
}

if ($phase === 'send') {
    abort_unless(($state['phase'] ?? '') === 'contact_ready', 409);
    $transfer = app(AssistantBexioTransfer::class);
    $prepared = $transfer->prepare($actor, $tenant, $state['invoice_id']);
    abort_unless($prepared['line_count'] === 2 && $prepared['total_cents'] === 2000
        && $prepared['contact_id'] === $state['contact_id'], 409);
    $state['phase'] = 'invoice_claiming'; $persist();
    $state['result'] = $transfer->transfer($actor, $tenant, $state['invoice_id'], $prepared['fingerprint']);
    $state['phase'] = 'invoice_checked'; $persist();
}
if ($phase === 'check') {
    abort_unless(isset($state['invoice_id']), 409);
    $state['result'] = app(AssistantBexioTransfer::class)->check($actor, $tenant, $state['invoice_id']);
    $state['phase'] = 'invoice_checked'; $persist();
}
$invoice = isset($state['invoice_id']) ? Invoice::where('tenant_id', $tenant->id)->find($state['invoice_id']) : null;
echo json_encode(['target' => 'stage', 'company' => 'SVS Api Test', 'phase' => $state['phase'] ?? null,
    'member_id' => $state['member_id'] ?? null, 'invoice_id' => $state['invoice_id'] ?? null,
    'contact_id' => $state['contact_id'] ?? null, 'remote_invoice_id' => $invoice?->bexio_invoice_id,
    'result' => $state['result'] ?? null, 'mail_sent' => 0, 'payments_created' => 0], JSON_THROW_ON_ERROR)."\n";
