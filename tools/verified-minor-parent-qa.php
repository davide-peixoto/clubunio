<?php

// Sealed operator input on STDIN. No passwords, email addresses or names in output.
chdir($argv[1]);
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
if ($input['database'] !== 'clubunio_prod') {
    if (! preg_match('/\Aclubunio_minor_parent_[a-f0-9]{12}\z/D', $input['database'])) throw new LogicException('Untrusted copy database');
    foreach (config('database.connections') as $name => $connection) {
        if (($connection['driver'] ?? '') !== 'pgsql') continue;
        config(['database.connections.'.$name => array_replace($connection, ['database' => $input['database'],
            'host' => '127.0.0.1', 'port' => 5432, 'url' => null, 'sslmode' => 'disable',
            'username' => $input['copy_user'], 'password' => $input['copy_password']])]);
        Illuminate\Support\Facades\DB::purge($name);
    }
    config(['clubunio.connection' => config('database.connections.clubunio')]);
}
require $argv[2];
$db = Illuminate\Support\Facades\DB::connection('clubunio');
if ($db->selectOne('select current_database() as name')->name !== $input['database']) throw new LogicException('Wrong target');
$check = static function ($ok, $name) use (&$checks): void { if (! $ok) throw new LogicException($name); $checks = ($checks ?? 0) + 1; };
$db->beginTransaction();
try {
    $tenant = App\ClubUnio\Models\Tenant::findOrFail($input['tenant']);
    $parent = App\ClubUnio\Models\Account::findOrFail($input['parent']);
    $operator = App\ClubUnio\Models\Account::findOrFail($input['operator']);
    $member = App\ClubUnio\Models\Member::withoutGlobalScopes()->where('tenant_id', $tenant->id)->findOrFail($input['member']);
    $rep = App\ClubUnio\Models\MemberRepresentative::where('tenant_id', $tenant->id)->findOrFail($input['representative']);
    $originalContact = $rep->contact()->first()->getAttributes();
    $billing = [$member->billing_recipient_mode, $member->billing_representative_id, $member->billing_recipient_revision];
    $beforeRole = $db->table('clubunio.tenant_accounts')->where('tenant_id', $tenant->id)->where('account_id', $parent->id)->value('role');
    $protected = [];
    foreach (['right_billing', 'right_documents', 'right_update'] as $field) $protected[$field] = $rep->$field;
    $self = $db->table('clubunio.account_member_links')->where('tenant_id', $tenant->id)->where('account_id', $parent->id)->where('kind', 'self')->get()->toJson();
    $proof = $db->table('clubunio.account_parent_email_proofs')->where('account_id', $parent->id)->first();
    $check($proof && $proof->verified_at !== null, 'Verified email required');
    $repair = app(App\ClubUnio\Services\VerifiedMinorParentRepair::class);
    $first = $repair->repair($operator, $tenant, $parent, $member, $rep->id, $input['revision']);
    $access = app(App\ClubUnio\Services\MemberAccessService::class);
    $check($access->represented($parent, $tenant, false, 'view')->whereKey($member->id)->exists(), 'Child view');
    $check($access->represented($parent, $tenant, false, 'schedule')->whereKey($member->id)->exists(), 'Child schedule');
    $check($db->table('clubunio.account_member_links')->where('tenant_id', $tenant->id)->where('account_id', $parent->id)
        ->where('member_id', $member->id)->where('kind', 'parent')->where('state', 'approved')->where('representative_id', $first['representative'])->count() === 1, 'Single canonical parent link');
    foreach ($protected as $field => $value) $check($rep->fresh()->$field === $value, 'Other right preserved');
    if ($first['representative'] !== $rep->id) $check($rep->contact()->first()->getAttributes() === $originalContact, 'Business contact preserved');
    $freshMember = $member->fresh();
    $check([$freshMember->billing_recipient_mode, $freshMember->billing_representative_id, $freshMember->billing_recipient_revision] === $billing, 'Invoice recipient preserved');
    $check($db->table('clubunio.tenant_accounts')->where('tenant_id', $tenant->id)->where('account_id', $parent->id)->value('role') === $beforeRole, 'Role preserved');
    $check($db->table('clubunio.account_member_links')->where('tenant_id', $tenant->id)->where('account_id', $parent->id)->where('kind', 'self')->get()->toJson() === $self, 'Own member links preserved');
    $logs = $db->table('clubunio.object_changes')->count();
    $check(! $repair->repair($operator, $tenant, $parent, $member, $rep->id, $input['revision'])['changed'], 'Idempotent repeat');
    $check($db->table('clubunio.object_changes')->count() === $logs, 'No duplicate audit');
    $check($db->table('clubunio.account_parent_email_proofs')->where('account_id', $parent->id)->first() == $proof, 'Proof unchanged');
    $check(! app(App\ClubUnio\Services\MessageDeliveryGate::class)->allowed(), 'Delivery remains blocked');
    $check(app(App\ClubUnio\Services\TeamPlanningService::class)->teams($parent, $tenant)->where('clubunio.team_seasons.id', $input['team'])->exists(), 'Child team visible');
    if ($input['commit']) $db->commit(); else $db->rollBack();
    echo json_encode(['checks' => $checks, 'changed' => $first['changed'], 'committed' => $input['commit'], 'delivery' => 0], JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    if ($db->transactionLevel()) $db->rollBack();
    fwrite(STDERR, json_encode(['class' => get_class($e), 'status' => method_exists($e, 'getStatusCode') ? $e->getStatusCode() : null,
        'trace' => array_map(fn ($frame) => ['file' => basename($frame['file'] ?? ''), 'line' => $frame['line'] ?? null], array_slice($e->getTrace(), 0, 8))]).PHP_EOL);
    exit(1);
}
