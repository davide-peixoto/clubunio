<?php
// Synthetic schema/save regression on the exact native application; always rolled back.
if (PHP_SAPI !== 'cli' || ! in_array($argv[2] ?? '', ['dev', 'stage', 'prod'], true)) exit(2);
$root = realpath($argv[1] ?? ''); if (! $root || ! is_file($root.'/bootstrap/app.php')) exit(2);
require $root.'/vendor/autoload.php';$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\ClubUnio\Models\{Account, Member, Tenant};
use App\ClubUnio\Resources\MemberResource;
use App\ClubUnio\Services\MemberService;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\{DB, Http, Mail, Notification, Queue};
class MemberBillingDraftQaHost extends Livewire\Component implements \Filament\Schemas\Contracts\HasSchemas
{
    use \Filament\Schemas\Concerns\InteractsWithSchemas;
    public array $data = [];
}
$target = $argv[2];$db = DB::connection('clubunio');
if ($db->getDriverName() !== 'pgsql' || $db->getDatabaseName() !== 'clubunio_'.$target
    || $db->selectOne('SELECT current_user AS role')->role !== 'clubunio_'.$target.'_app') exit(2);
Http::preventStrayRequests();Mail::fake();Notification::fake();Queue::fake();config(['cache.default' => 'array']);
$checks = [];$failed = false;$ok = function ($yes, $name) use (&$checks) { if (! $yes) throw new LogicException($name);$checks[] = $name; };
$db->beginTransaction();
try {
    $tenant = Tenant::create(['slug' => 'billing-draft-'.bin2hex(random_bytes(6)), 'name' => 'Synthetic billing draft']);
    config(['clubunio-representatives.enabled' => true, 'clubunio-representatives.tenant_ids' => [$tenant->id]]);
    $actor = new Account;$actor->forceFill(['username' => bin2hex(random_bytes(8)).'@example.invalid', 'display_name' => 'Synthetic office',
        'password' => bcrypt(bin2hex(random_bytes(20))), 'active' => true, 'api_only' => false])->save();
    $db->table('clubunio.tenant_accounts')->insert(['tenant_id' => $tenant->id, 'account_id' => $actor->id, 'role' => 'office', 'portal_enabled' => true]);
    Filament::setCurrentPanel(Filament::getPanel('clubunio'));Filament::auth()->setUser($actor);Filament::setTenant($tenant, isQuiet: true);
    $id = $db->table('clubunio.members')->insertGetId(['tenant_id' => $tenant->id, 'first_name' => 'Synthetic', 'last_name' => 'Draft',
        'email' => 'synthetic@example.invalid', 'birth_date' => '2028-02-02']);
    $member = Member::findOrFail($id);$version = MemberService::version($member);
    foreach (['de', 'en'] as $locale) {
        app()->setLocale($locale);$host = new MemberBillingDraftQaHost;
        $schema = MemberResource::form(Schema::make($host)->model($member)->statePath('data'));$schema->fill($member->getAttributes());
        $select = $schema->getComponent(fn ($c) => $c instanceof Select && $c->getName() === 'billing_recipient_key', withHidden: true);
        $ok(! isset($select->getOptions()['self']), $locale.'_future_not_self');
        $host->data['birth_date'] = '1980-02-02';
        $ok(($select->getOptions()['self'] ?? null) === trans('billing_recipients.self'), $locale.'_draft_adult_self');
        $ok($select->getState() === null, $locale.'_no_automatic_nomination');
        $host->data['birth_date'] = now('Europe/Zurich')->subYears(10)->toDateString();
        $ok(! isset($select->getOptions()['self']), $locale.'_minor_not_self');
        $host->data['birth_date'] = null;
        $ok(! isset($select->getOptions()['self']), $locale.'_unknown_not_self');
        $host->data['company'] = 'Synthetic organisation';
        $ok(isset($select->getOptions()['self']), $locale.'_draft_company_self');
        $ok(! $member->isDirty() && MemberService::version($member) === $version && $member->fresh()->birth_date->toDateString() === '2028-02-02', $locale.'_render_preserves_record_and_version');
    }
    $updated = app(MemberService::class)->update($actor, $tenant, $id, ['_version' => $version, 'birth_date' => '1980-02-02', 'billing_recipient_key' => 'self']);
    $ok($updated->fresh()->birth_date->toDateString() === '1980-02-02' && $updated->fresh()->billing_recipient_mode === 'self', 'corrected_date_and_explicit_self_save');
    try { app(MemberService::class)->update($actor, $tenant, $id, ['_version' => MemberService::version($updated), 'birth_date' => now('Europe/Zurich')->subYears(10)->toDateString(), 'billing_recipient_key' => 'self']);$ok(false, 'minor_save_rejected'); }
    catch (Illuminate\Validation\ValidationException $e) { $ok(true, 'minor_save_rejected'); }
    $ok($updated->fresh()->birth_date->toDateString() === '1980-02-02', 'invalid_save_rolled_back');
    $ok(Http::recorded()->isEmpty(), 'zero_provider_http');
} catch (Throwable $e) {
    $failed = true;fwrite(STDERR, json_encode(['type' => $e::class, 'line' => $e->getLine(), 'check' => $e instanceof LogicException ? $e->getMessage() : null]).PHP_EOL);
} finally { while ($db->transactionLevel()) $db->rollBack(); }
echo json_encode(['target' => $target, 'checks' => count($checks), 'failed' => $failed, 'rollback' => true, 'outbound' => 0]).PHP_EOL;exit($failed ? 1 : 0);
