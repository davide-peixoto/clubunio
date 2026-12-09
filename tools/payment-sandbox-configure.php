<?php
/** Root-operated DEV/Stage provisioning; credentials arrive on stdin, never argv or output. */
if (PHP_SAPI !== 'cli') exit(2);
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
    if (!app(App\ClubUnio\Integrations\Payments\Sandbox\SandboxGate::class)->enabled()
        || !in_array(config('clubunio-payment-sandbox.deployment'), ['dev', 'stage'], true)) throw new LogicException('sandbox_unavailable');
    $input = json_decode(stream_get_contents(STDIN, 16384), true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($input) || array_diff(array_keys($input), ['tenant_id', 'actor_id', 'provider', 'credentials', 'status'])
        || !is_int($input['tenant_id'] ?? null) || !is_int($input['actor_id'] ?? null)) throw new LogicException('invalid_configuration');
    $actor = App\ClubUnio\Models\Account::findOrFail($input['actor_id']);
    $connection = App\ClubUnio\Integrations\IntegrationConnection::where('tenant_id', $input['tenant_id'])
        ->where('provider', $input['provider'])->where('mode', 'sandbox')->first();
    $result = app(App\ClubUnio\Integrations\Payments\Sandbox\SandboxConnectionService::class)->save($actor, $input['tenant_id'], [
        'provider' => $input['provider'], 'status' => $input['status'], 'revision' => (int) ($connection?->revision ?? 0),
        'reason' => 'Authorized ClubUnio sandbox integration verification on DEV/Stage.', 'credentials' => $input['credentials'],
    ]);
    echo json_encode(['configured' => true, 'connection_id' => (int) $result->id, 'revision' => (int) $result->revision,
        'provider' => $result->provider, 'status' => $result->status,
        'webhook_url' => $result->provider === 'stripe' ? app(App\ClubUnio\Integrations\Payments\Sandbox\SandboxGate::class)->url('/payments/sandbox/stripe/'.$result->id) : null], JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable) {
    fwrite(STDERR, "sandbox_configuration_rejected\n");
    exit(1);
}
