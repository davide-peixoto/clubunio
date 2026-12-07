<?php

// Explicit native service checks; synthetic records, outer rollback, no delivery.
if (PHP_SAPI !== 'cli' || ! in_array($argv[2] ?? '', ['dev', 'stage', 'prod'], true)) exit(2);
$environment = $argv[2];
$root = realpath($argv[1] ?? '');
$expected = $environment === 'dev' ? realpath('/var/www/svs-laravel/current') : '/home/runcloud/webapps/ClubUnio'.ucfirst($environment);
if (! $root || $root !== $expected) exit(2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\ClubUnio\Assistant\{AssistantActionTools, AssistantReadTools, BackofficeAssistantService};
use App\ClubUnio\Models\{Account, Invoice, Member, Setting, Tenant};
use App\ClubUnio\Services\BexioDocumentClient;
use Illuminate\Support\Facades\{Crypt, DB, Http, Mail, Notification, Queue};
use Illuminate\Validation\ValidationException;

$db = DB::connection('clubunio');
if ($db->getDriverName() !== 'pgsql' || $db->getDatabaseName() !== 'clubunio_'.$environment
    || $db->selectOne('SELECT current_user AS name')->name !== 'clubunio_'.$environment.'_app'
    || (new Tenant)->getTable() !== 'clubunio.tenants') exit(2);
Http::preventStrayRequests(); Mail::fake(); Notification::fake(); Queue::fake();
config(['cache.default' => 'array', 'clubunio-assistant.enabled' => true, 'clubunio-assistant.provider_enabled' => false]);
$checks = []; $failed = false; $tenantIds = []; $accountIds = [];
$assert = function ($ok, $name) use (&$checks) { if (! $ok) throw new LogicException($name); $checks[] = $name; };
$reject = function (callable $operation, $name) use ($assert) {
    try { $operation(); } catch (ValidationException|Symfony\Component\HttpKernel\Exception\HttpException|Illuminate\Database\Eloquent\ModelNotFoundException $e) { $assert(true, $name); return; }
    $assert(false, $name);
};
$db->beginTransaction();
try {
    $db->statement("SET LOCAL statement_timeout='30s'");
    if ($environment === 'prod') {
        $assert(! app(\App\ClubUnio\Assistant\AssistantBexioEnvironment::class)->allows((new Tenant)->forceFill(['id' => 0])), 'real_prod_unapproved_tenant_remains_blocked');
        // Only this CLI process substitutes the environment boundary. All provider
        // clients below are deterministic fakes; real PROD configuration is retained.
        app()->instance(\App\ClubUnio\Assistant\AssistantBexioEnvironment::class,
            new class extends \App\ClubUnio\Assistant\AssistantBexioEnvironment {
                public function enabled(): bool { return true; }
                public function authorize(?Tenant $tenant = null): void {}
                public function client(Tenant $tenant): \App\ClubUnio\Services\BexioSandboxClient { return app(\App\ClubUnio\Services\BexioSandboxClient::class); }
            });
    }
    $tenant = Tenant::create(['slug' => 'agent-billing-qa-'.bin2hex(random_bytes(6)), 'name' => 'Synthetic billing agent QA']);
    $foreign = Tenant::create(['slug' => 'agent-billing-other-'.bin2hex(random_bytes(6)), 'name' => 'Synthetic foreign club']);
    $tenantIds = [$tenant->id, $foreign->id];
    $account = function ($role) use ($db, $tenant, &$accountIds) {
        $a = new Account;
        $a->forceFill(['username' => bin2hex(random_bytes(8)).'@example.invalid', 'display_name' => 'Synthetic '.$role,
            'password' => bcrypt(bin2hex(random_bytes(16))), 'active' => true, 'api_only' => false])->save();
        $accountIds[] = $a->id;
        $db->table('clubunio.tenant_accounts')->insert(['tenant_id' => $tenant->id, 'account_id' => $a->id, 'role' => $role, 'portal_enabled' => true]);
        return $a;
    };
    $admin = $account('admin'); $office = $account('office'); $trainer = $account('trainer');
    $insert = fn ($table, $data) => $db->table('clubunio.'.$table)->insertGetId(['tenant_id' => $tenant->id, 'active' => true] + $data);
    $gender = $insert('genders', ['code' => 'QA', 'name' => 'Synthetic gender']);
    $status = $insert('member_statuses', ['code' => 'QA', 'name' => 'Synthetic active']);
    $season = $insert('seasons', ['name' => 'Synthetic billing season', 'starts_on' => '2026-07-01', 'ends_on' => '2027-06-30']);
    $foreignSeason = $db->table('clubunio.seasons')->insertGetId(['tenant_id' => $foreign->id, 'active' => true, 'name' => 'Synthetic foreign season', 'starts_on' => '2026-07-01', 'ends_on' => '2027-06-30']);
    $team = $insert('team_seasons', ['team_id' => $insert('teams', ['name' => 'Synthetic team']), 'season_id' => $season, 'label' => 'Synthetic team season']);
    $price = $insert('contribution_prices', ['name' => 'Synthetic annual fee', 'amount' => '300.00']);
    $insert('contribution_rules', ['season_id' => $season, 'price_id' => $price, 'gender_id' => $gender, 'year_from' => 1990, 'year_to' => 2010]);
    $insert('invoice_categories', ['code' => 'contribution', 'name' => 'Synthetic contribution']);
    $insert('invoice_line_statuses', ['code' => 'P', 'name' => 'Synthetic pending']);
    $insert('invoice_workflow_statuses', ['code' => 'draft', 'name' => 'Synthetic draft']);
    $members = [];
    foreach (range(0, 28) as $index) {
        $m = new Member;
        $m->forceFill(['tenant_id' => $tenant->id, 'first_name' => 'Synthetic', 'last_name' => 'Player '.$index,
            'birth_date' => '2000-01-01', 'gender_id' => $index === 2 ? null : $gender, 'status_id' => $status,
            'free_membership' => $index === 1, 'email' => 'fixture@example.invalid'])->save();
        $insert('team_players', ['member_id' => $m->id, 'team_season_id' => $team]); $members[] = $m;
    }
    $reads = app(AssistantReadTools::class); $writes = app(AssistantActionTools::class);
    foreach (['de', 'en'] as $locale) {
        app()->setLocale($locale);
        $seasons = $reads->execute($admin, $tenant, 'read_contribution_seasons', ['after' => 0]);
        $assert(array_column($seasons['rows'], 'id') === [$season], $locale.'_season_tenant_scope');
        $audit = $reads->execute($office, $tenant, 'read_contribution_audit', ['season_id' => $season, 'after' => 0]);
        $assert($audit['returned'] === 25 && $audit['has_more'] && $audit['next_after'] === $members[24]->id, $locale.'_audit_pagination');
        $assert($audit['counts'] === ['existing' => 0, 'exception' => 1, 'exempt' => 1, 'missing' => 23], $locale.'_audit_exceptions_exemptions');
        $assert(! $audit['coverage']['complete'] && ! $audit['coverage']['bexio_verified'], $locale.'_partial_coverage');
        $assert(! str_contains(json_encode($audit), 'fixture@example.invalid') && ! str_contains(json_encode($audit), 'fingerprint'), $locale.'_minimal_data');
        $assert(! str_starts_with($audit['title'], 'assistant_billing.'), $locale.'_translated_results');
        $last = $reads->execute($admin, $tenant, 'read_contribution_audit', ['season_id' => $season, 'after' => $audit['next_after']]);
        $assert($last['returned'] === 4 && $last['next_after'] === null, $locale.'_last_page');
        $proposal = $writes->prepare($admin, $tenant, 'prepare_contribution_draft', ['id' => $members[0]->id, 'season_id' => $season]);
        $assert(! str_starts_with($proposal['preview']['title'], 'assistant.action.'), $locale.'_translated_proposal');
    }
    $assert($db->table('clubunio.invoices')->where('tenant_id', $tenant->id)->count() === 0, 'preview_does_not_create_invoice');
    $reject(fn () => $reads->execute($trainer, $tenant, 'read_contribution_audit', ['season_id' => $season, 'after' => 0]), 'trainer_denied');
    $reject(fn () => $reads->execute($admin, $tenant, 'read_contribution_audit', ['season_id' => $foreignSeason, 'after' => 0]), 'foreign_season_denied');
    $reject(fn () => $reads->execute($admin, $tenant, 'read_contribution_audit', ['season_id' => $season, 'after' => -1]), 'negative_cursor_denied');
    $reject(fn () => $writes->prepare($admin, $tenant, 'prepare_contribution_draft', ['id' => $members[1]->id, 'season_id' => $season]), 'exempt_draft_denied');
    $reject(fn () => $writes->prepare($admin, $tenant, 'prepare_contribution_draft', ['id' => $members[2]->id, 'season_id' => $season]), 'exception_draft_denied');
    $proposal = $writes->prepare($admin, $tenant, 'prepare_contribution_draft', ['id' => $members[0]->id, 'season_id' => $season]);
    $db->table('clubunio.contribution_prices')->where('id', $price)->update(['amount' => '350.00']);
    $reject(fn () => $writes->execute($admin, $tenant, 'prepare_contribution_draft', $proposal['arguments']), 'stale_calculation_denied');
    $db->table('clubunio.contribution_prices')->where('id', $price)->update(['amount' => '300.00']);
    $proposal = $writes->prepare($admin, $tenant, 'prepare_contribution_draft', ['id' => $members[0]->id, 'season_id' => $season]);
    $encrypt = fn ($value) => Crypt::encryptString(json_encode($value, JSON_THROW_ON_ERROR));
    $conversation = $db->table('clubunio.assistant_conversations')->insertGetId(['tenant_id' => $tenant->id, 'account_id' => $admin->id, 'transcript_encrypted' => $encrypt([])]);
    $action = $db->table('clubunio.assistant_actions')->insertGetId(['tenant_id' => $tenant->id, 'account_id' => $admin->id, 'conversation_id' => $conversation,
        'operation' => $proposal['operation'], 'arguments_encrypted' => $encrypt($proposal['arguments']), 'preview_encrypted' => $encrypt($proposal['preview']),
        'state' => 'pending', 'locale' => app()->getLocale(), 'expires_at' => now()->addMinutes(10)->toIso8601String()]);
    $assistant = app(BackofficeAssistantService::class);
    $reject(fn () => $assistant->confirm($office, $tenant, $action), 'other_owner_cannot_confirm');
    $assistant->confirm($admin, $tenant, $action);
    $saved = $db->table('clubunio.assistant_actions')->find($action);
    $result = json_decode(Crypt::decryptString($saved->result_encrypted), true, flags: JSON_THROW_ON_ERROR);
    $invoice = Invoice::where('tenant_id', $tenant->id)->findOrFail($result['invoice_id']);
    $assert($saved->state === 'succeeded' && $result['stage'] === 'draft' && $result['bexio_verified'] === false, 'confirmed_action_draft_only');
    $assert($invoice->workflowStatus->code === 'draft' && ! $invoice->bexio_invoice_id, 'invoice_not_released_or_transferred');
    $assert((string) $invoice->activeLines()->sole()->net_amount === '300.0000' || (float) $invoice->activeLines()->sole()->net_amount === 300.0, 'exact_domain_amount');
    $assistant->confirm($admin, $tenant, $action);
    $assert($db->table('clubunio.invoices')->where('tenant_id', $tenant->id)->count() === 1, 'repeat_confirmation_one_invoice');
    $reject(fn () => $writes->prepare($admin, $tenant, 'prepare_contribution_draft', ['id' => $members[0]->id, 'season_id' => $season]), 'existing_invoice_not_proposed_twice');
    $audit = $reads->execute($admin, $tenant, 'read_contribution_audit', ['season_id' => $season, 'after' => 0]);
    $assert($audit['counts']['existing'] === 1 && $audit['counts']['missing'] === 22, 'audit_after_creation');
    $check = $reads->execute($admin, $tenant, 'read_invoice_bexio_check', ['invoice_id' => $invoice->id]);
    $assert($check['rows'][0]['state'] === 'not_linked', 'unlinked_invoice_not_retried');
    $db->table('clubunio.invoices')->where('id', $invoice->id)->update(['bexio_invoice_id' => '999999999']);
    $check = $reads->execute($admin, $tenant, 'read_invoice_bexio_check', ['invoice_id' => $invoice->id]);
    $assert($check['rows'][0]['state'] === 'disabled', 'disabled_provider_reported');
    $db->table('clubunio.tenants')->where('id', $tenant->id)->update(['accounting_provider' => 'bexio']);
    $setting = new Setting;
    $setting->forceFill(['tenant_id' => $tenant->id, 'area' => 'bexio', 'key' => 'BEXIO_ACTIVE',
        'label' => 'Synthetic Bexio toggle', 'value_type' => 'boolean', 'encrypted_value' => Crypt::encryptString('1')])->save();
    $insert('invoice_statuses', ['code' => '7', 'name' => 'Synthetic Bexio draft', 'position_code' => 'P']);
    $client = new class extends BexioDocumentClient {
        public int $calls = 0;
        public string $amount = '300.00';
        public function read(Tenant $tenant, string $type, string $id): array {
            $this->calls++;
            return ['id' => $id, 'kb_item_status_id' => 7, 'total' => $this->amount, 'total_received_payments' => '0.00', 'total_credit_vouchers' => '0.00', 'total_remaining_payments' => $this->amount];
        }
    };
    app()->instance(BexioDocumentClient::class, $client);
    $check = $reads->execute($admin, $tenant, 'read_invoice_bexio_check', ['invoice_id' => $invoice->id]);
    $assert($check['rows'][0]['state'] === 'status_checked' && $client->calls === 1, 'simulated_bexio_status_amount_check');
    $assert(! $check['coverage']['full_transfer_verified'] && ! $check['coverage']['changes_applied'], 'no_full_transfer_claim_or_apply');
    $assert(Invoice::findOrFail($invoice->id)->status_id === null, 'remote_status_not_auto_applied');
    $client->amount = '301.00';
    $check = $reads->execute($admin, $tenant, 'read_invoice_bexio_check', ['invoice_id' => $invoice->id]);
    $assert($check['rows'][0]['state'] === 'failed', 'simulated_bexio_amount_mismatch_reported');
    // Full transfer read-back on the real native ledger, with deterministic provider responses.
    $transfer = app(\App\ClubUnio\Assistant\AssistantBexioTransfer::class);
    $assert(app(\App\ClubUnio\Assistant\AssistantBexioEnvironment::class)->enabled(), 'transfer_exact_dev_stage_gate');
    $db->table('clubunio.invoices')->where('id', $invoice->id)->update(['bexio_invoice_id' => null]);
    $invoice->refresh();
    $local = (new ReflectionMethod($transfer, 'local'))->invoke($transfer, $invoice);
    $contact = ['name_1' => 'Synthetic', 'name_2' => 'Player', 'mail' => 'fixture@example.invalid', 'postcode' => '4450'];
    $payload = ['api_reference' => 'clubunio:'.$tenant->id.':invoice:'.$invoice->id, 'contact_id' => 40, 'currency_id' => 1,
        'contact_sub_id' => null,
        'contact_address_manual' => "Synthetic Player\n4450 Sissach", 'mwst_type' => 2, 'mwst_is_net' => true,
        'is_valid_from' => '2026-12-04', 'is_valid_to' => '2026-12-24',
        'positions' => [['type' => 'KbPositionCustom', 'unit_id' => 1, 'tax_id' => 2, 'text' => 'Synthetic annual contribution', 'amount' => '1', 'unit_price' => '300.00']]];
    $expected = ['payload' => $payload, 'contact' => $contact, 'total' => '300.00', 'tax' => '0.000000', 'rounding' => '0', 'local_fingerprint' => $local];
    app()->instance(\App\ClubUnio\Services\BexioConnectionService::class, new class extends \App\ClubUnio\Services\BexioConnectionService {
        public function connection(Tenant $tenant): array { return ['fingerprint' => 'synthetic-connection', 'connected_at' => 'synthetic-date']; }
        public function accessToken(Tenant $tenant, ?string $rejectedToken = null): string { return 'synthetic-token'; }
    });
    $fullClient = new class extends \App\ClubUnio\Services\BexioSandboxClient {
        public array $invoice; public array $contact; public array $items;
        public function verify(string $token): void {}
        public function get(string $token, string $path, array $query = []): array {
            return match ($path) { '/2.0/kb_invoice/123' => $this->invoice, '/2.0/contact/40' => $this->contact, '/2.0/kb_invoice' => $this->items, default => throw new LogicException('Unexpected synthetic read') };
        }
        public function send(string $token, string $kind, array $payload = [], ?string $pdf = null, string $filename = 'clubora-sandbox-receipt.pdf', string $mime = 'application/pdf'): array { throw new LogicException('Native rollback test must never POST'); }
    };
    $fullClient->contact = ['id' => 40] + $contact;
    $fullClient->invoice = $payload + ['id' => 123, 'contact_address' => $payload['contact_address_manual'], 'kb_item_status_id' => 7,
        'total' => '300.00', 'total_taxes' => '0', 'total_rounding_difference' => 0.0];
    $fullClient->invoice['positions'][0] += ['discount_in_percent' => '0', 'position_total' => '300.000000'];
    $fullClient->items = [['id' => 123, 'api_reference' => $payload['api_reference']]];
    app()->instance(\App\ClubUnio\Services\BexioSandboxClient::class, $fullClient);
    $claim = $db->table('clubunio.assistant_bexio_transfers')->insertGetId(['tenant_id' => $tenant->id, 'invoice_id' => $invoice->id, 'actor_id' => $admin->id,
        'fingerprint' => str_repeat('a', 64), 'connection_hash' => hash('sha256', "synthetic-connection\0synthetic-date"), 'expected_encrypted' => $encrypt($expected), 'state' => 'uncertain']);
    $reject(fn () => $transfer->transfer($admin, $tenant, $invoice->id, str_repeat('a', 64)), 'external_transfer_rejects_outer_test_transaction');
    foreach (['de', 'en'] as $locale) {
        app()->setLocale($locale);
        $full = $reads->execute($admin, $tenant, 'read_bexio_transfer', ['invoice_id' => $invoice->id]);
        $assert($full['full_transfer_verified'] && $full['rows'][0]['state'] === 'verified', $locale.'_full_recipient_positions_amount_check');
        $assert(! str_starts_with($full['rows'][0]['status_label'], 'assistant_bexio.'), $locale.'_full_check_translated');
    }
    $assert((string) Invoice::findOrFail($invoice->id)->bexio_invoice_id === '123', 'full_readback_links_once');
    $assert($db->table('clubunio.object_changes')->where('tenant_id', $tenant->id)->where('object_type', 'invoices')
        ->where('object_id', $invoice->id)->where('after_value', 'like', '%assistant_bexio_verification%')->exists(), 'full_verification_audited');
    $assert(! $db->selectOne("SELECT has_table_privilege(current_user,'clubunio.assistant_bexio_transfers','DELETE') AS allowed")->allowed, 'runtime_cannot_delete_transfer_claim');
    $assert($db->table('clubunio.assistant_bexio_transfers')->where('id', $claim)->value('remote_id') === '123', 'uncertain_claim_recovers_by_reading');
    $fullClient->invoice['contact_sub_id'] = 99;
    $full = $reads->execute($admin, $tenant, 'read_bexio_transfer', ['invoice_id' => $invoice->id]);
    $assert(! $full['full_transfer_verified'] && in_array('recipient', $full['mismatches'], true), 'unexpected_invoice_subcontact_blocked');
    $fullClient->invoice['contact_sub_id'] = null;
    $fullClient->invoice['positions'][0]['text'] = 'Wrong service with same total';
    $full = $reads->execute($admin, $tenant, 'read_bexio_transfer', ['invoice_id' => $invoice->id]);
    $assert(! $full['full_transfer_verified'] && in_array('positions', $full['mismatches'], true), 'same_total_changed_position_blocked');
    $fullClient->invoice['positions'][0]['text'] = 'Synthetic annual contribution';
    $fullClient->contact['mail'] = 'wrong@example.invalid';
    $full = $reads->execute($admin, $tenant, 'read_bexio_transfer', ['invoice_id' => $invoice->id]);
    $assert(! $full['full_transfer_verified'] && in_array('recipient', $full['mismatches'], true), 'same_contact_id_changed_email_blocked');
    $fullClient->contact['mail'] = $contact['mail'];
    $db->table('clubunio.invoices')->where('id', $invoice->id)->increment('revision');
    $full = $reads->execute($admin, $tenant, 'read_bexio_transfer', ['invoice_id' => $invoice->id]);
    $assert(! $full['full_transfer_verified'] && $full['rows'][0]['state'] === 'local_changed', 'full_verification_invalidated_by_local_change');
    $db->table('clubunio.accounts')->where('id', $admin->id)->update(['active' => false]);
    $reject(fn () => $reads->execute($admin, $tenant, 'read_contribution_audit', ['season_id' => $season, 'after' => 0]), 'stale_actor_revoked');
    $assert(Http::recorded()->isEmpty() && Queue::pushedJobs() === [] && Notification::sentNotifications() === [], 'no_outbound_delivery');
    $assert(Mail::sent(Illuminate\Contracts\Mail\Mailable::class)->isEmpty()
        && Mail::queued(Illuminate\Contracts\Mail\Mailable::class)->isEmpty(), 'no_test_mail_sent_or_queued');
} catch (Throwable $e) {
    $failed = true;
    fwrite(STDERR, json_encode(['class' => $e::class, 'line' => $e->getLine(), 'check' => $e instanceof LogicException ? $e->getMessage() : null,
        'fields' => $e instanceof ValidationException ? array_keys($e->errors()) : null,
        'sqlstate' => $e instanceof Illuminate\Database\QueryException ? ($e->errorInfo[0] ?? null) : null,
        'trace' => array_map(fn ($f) => [basename($f['file'] ?? ''), $f['line'] ?? 0], array_slice($e->getTrace(), 0, 5))]).PHP_EOL);
} finally { while ($db->transactionLevel()) $db->rollBack(); }
$persistent = $tenantIds ? $db->table('clubunio.tenants')->whereIn('id', $tenantIds)->count() : 0;
foreach (['members', 'invoices', 'invoice_lines', 'assistant_conversations', 'assistant_actions', 'assistant_bexio_transfers', 'bexio_checks', 'tenant_settings', 'object_changes'] as $table) {
    $persistent += $tenantIds ? $db->table('clubunio.'.$table)->whereIn('tenant_id', $tenantIds)->count() : 0;
}
$persistent += $accountIds ? $db->table('clubunio.accounts')->whereIn('id', $accountIds)->count() : 0;
if ($persistent) $failed = true; else $checks[] = 'rollback_no_persistent_fixtures';
echo json_encode(['target' => $environment, 'failed' => $failed, 'checks' => $checks, 'rollback' => true,
    'persistent_fixture_rows' => $persistent, 'outbound' => 0, 'bexio_mode' => 'simulated_responses'], JSON_THROW_ON_ERROR).PHP_EOL;
exit($failed ? 1 : 0);
