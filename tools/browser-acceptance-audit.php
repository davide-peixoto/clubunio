<?php

// Read-only verification of the explicitly isolated browser acceptance fixture.
if (PHP_SAPI !== 'cli' || !in_array($argv[2] ?? '', ['stage', 'prod'], true)) exit(2);
$environment = $argv[2];
$root = realpath($argv[1] ?? '');
if ($root !== '/home/runcloud/webapps/ClubUnio'.ucfirst($environment)) exit(2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = Illuminate\Support\Facades\DB::connection('clubunio');
if ($db->getDatabaseName() !== 'clubunio_'.$environment) exit(2);
$tenant = $environment === 'stage' ? 99412041 : 99412042;
$table = fn ($name) => $db->table('clubunio.'.$name);
$accounts = $table('accounts')->where('username', 'like', 'qa-browser-'.$environment.'-%-20261204@example.invalid')->get(['id', 'active']);
$ids = $accounts->pluck('id')->all();
$counts = [];
foreach (['mobile_push_outbox', 'mobile_push_commands', 'test_mail_attempts', 'notifications', 'campaign_recipients'] as $name) {
    $counts[$name] = $table($name)->where('tenant_id', $tenant)->count();
}
$counts['active_templates'] = $table('message_templates')->where('tenant_id', $tenant)->where('active', true)->count();
$counts['ready_events'] = $table('registration_events')->where('tenant_id', $tenant)->where('delivery_state', 'ready')->count();
$counts['active_accounts'] = $accounts->where('active', true)->count();
$counts['portal_enabled'] = $table('tenant_accounts')->where('tenant_id', $tenant)->whereIn('account_id', $ids)->where('portal_enabled', true)->count();
$counts['platform_admins'] = $table('platform_admins')->whereIn('account_id', $ids)->count();
$counts['foreign_memberships'] = $table('tenant_accounts')->whereIn('account_id', $ids)->where('tenant_id', '<>', $tenant)->count();
$counts['remaining_qa_subjects'] = count(array_intersect((array) config('clubunio-verein-oidc.subjects'), $ids));
$counts['remaining_qa_representative_flag'] = in_array($tenant, config('clubunio-representatives.tenant_ids', []), true) ? 1 : 0;
$states = $table('registrations as r')->join('clubunio.registration_statuses as s', 's.id', '=', 'r.status_id')->where('r.tenant_id', $tenant)->groupBy('s.workflow_key')->selectRaw('s.workflow_key, count(*) AS count')->pluck('count', 'workflow_key')->all();
$passed = $accounts->count() === 5 && !array_filter($counts) && ($states['accepted'] ?? 0) === 1 && ($states['pool'] ?? 0) === 1;
echo json_encode(['target' => $environment, 'tenant_id' => $tenant, 'accounts' => $accounts->count(), 'registrations' => $states, 'counts' => $counts, 'passed' => $passed], JSON_THROW_ON_ERROR).PHP_EOL;
exit($passed ? 0 : 1);
