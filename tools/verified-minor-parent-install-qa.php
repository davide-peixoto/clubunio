<?php

// Read-only runtime acceptance: no member lookup, synthetic grant or provider call.
chdir($argv[1]);
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$expected = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (! $ok) throw new LogicException($label);
    $checks++;
};
$check(class_exists(App\ClubUnio\Services\VerifiedMinorParentRepair::class), 'PSR-4 class loading');
$service = app(App\ClubUnio\Services\VerifiedMinorParentRepair::class);
$reflection = new ReflectionClass($service);
$check(hash_file('sha256', $reflection->getFileName()) === $expected['source_sha256'], 'Exact source');
$method = $reflection->getMethod('repair');
$check($method->isPublic() && $method->getNumberOfRequiredParameters() === 6 && (string) $method->getReturnType() === 'array', 'Operator service contract');
foreach ($expected['dependencies'] as $name => $hash) {
    $check(hash_file('sha256', 'app/ClubUnio/Services/'.$name.'.php') === $hash, 'Dependency identity');
}
$db = Illuminate\Support\Facades\DB::connection('clubunio');
$check($db->selectOne('select current_database() as name')->name === 'clubunio_'.$expected['target'], 'Target database');
$schema = Illuminate\Support\Facades\Schema::connection('clubunio');
foreach ([
    'accounts' => ['id', 'username', 'active', 'api_only'],
    'members' => ['id', 'tenant_id', 'birth_date', 'father_name', 'father_email', 'mother_name', 'mother_email'],
    'tenant_accounts' => ['id', 'tenant_id', 'account_id', 'role', 'portal_enabled', 'revision'],
    'member_representatives' => ['id', 'tenant_id', 'member_id', 'contact_id', 'state', 'revision', 'login_enabled', 'right_schedule'],
    'canonical_contacts' => ['id', 'tenant_id', 'kind', 'name', 'email', 'login_email'],
    'account_parent_email_proofs' => ['account_id', 'email', 'verified_at'],
    'account_member_links' => ['id', 'tenant_id', 'member_id', 'account_id', 'kind', 'state', 'representative_id'],
    'object_changes' => ['tenant_id', 'actor_id', 'object_type', 'object_id', 'before_value', 'after_value'],
] as $table => $columns) {
    $check($schema->hasColumns('clubunio.'.$table, $columns), 'Native schema contract');
}
$check(app(App\ClubUnio\Services\ParentAccessService::class)->enabled(), 'Parent policy enabled');
$check(app(App\ClubUnio\Services\RepresentativeService::class)->enabled(), 'Representative policy enabled');
$check(! app(App\ClubUnio\Services\MessageDeliveryGate::class)->allowed(), 'Delivery remains blocked');
echo json_encode(['target' => $expected['target'], 'checks' => $checks, 'source_sha256' => $expected['source_sha256'],
    'member_data_writes' => 0, 'provider_calls' => 0], JSON_THROW_ON_ERROR).PHP_EOL;
