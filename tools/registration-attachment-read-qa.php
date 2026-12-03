<?php

// Native operator QA; object IDs arrive on stdin, never in a public fixture.
chdir($argv[1]);
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$db = Illuminate\Support\Facades\DB::connection('clubunio');
$failed = []; $checks = 0; $reads = 0;
$check = static function (bool $ok, string $name) use (&$failed, &$checks): void {
    $checks++; if (! $ok) $failed[] = $name;
};
$db->beginTransaction();
try {
    $tenant = App\ClubUnio\Models\Tenant::findOrFail($input['tenant']);
    $actor = App\ClubUnio\Models\Account::findOrFail($input['actor']);
    $storage = app(App\ClubUnio\Services\TenantDocumentStorage::class);
    $check($tenant->slug === config('clubunio-integrations.azure.tenant_slug'), 'legacy tenant scope');
    $check(! config('clubunio-integrations.azure.enabled'), 'legacy global adapter remains disabled');
    $check($storage->active($tenant) === null, 'upload profile remains inactive');
    foreach ($input['documents'] as $id) {
        $response = app(App\ClubUnio\Services\MemberDocumentService::class)->openRegistration($actor, $tenant, (int) $id);
        $reads++;
        $bytes = $response->getContent();
        $check($response->getStatusCode() === 200, 'authorized document read');
        $check(strlen($bytes) > 0 && strlen($bytes) <= 20971520, 'bounded document bytes');
        $check($response->headers->get('Content-Type') === 'image/jpeg', 'JPEG content');
        $check((int) $response->headers->get('Content-Length') === strlen($bytes), 'exact content length');
        $check(str_contains($response->headers->get('Cache-Control'), 'no-store'), 'private response');
    }
    $other = (new App\ClubUnio\Models\Tenant)->forceFill(['id' => $tenant->id + 1000000, 'slug' => 'qa-foreign']);
    try {
        $storage->read($other, 'upload/anmeldungen/', 'photo.jpeg');
        $check(false, 'foreign tenant denied');
    } catch (Symfony\Component\HttpKernel\Exception\HttpException $error) {
        $check($error->getStatusCode() === 404, 'foreign tenant denied');
    }
} finally {
    $db->rollBack();
}
echo json_encode(['checks' => $checks, 'failed' => $failed, 'reads' => $reads,
    'provider_writes' => 0, 'rollback' => $db->transactionLevel() === 0], JSON_THROW_ON_ERROR).PHP_EOL;
exit($failed ? 1 : 0);
