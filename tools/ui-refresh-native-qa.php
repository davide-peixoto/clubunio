<?php
// Synthetic edit/display regression; every database write is rolled back.
if (PHP_SAPI !== 'cli' || ! in_array($argv[2] ?? '', ['dev', 'stage', 'prod'], true)) exit(2);
$root = realpath($argv[1] ?? '');if (! $root || ! is_file($root.'/bootstrap/app.php')) exit(2);
require $root.'/vendor/autoload.php';$app = require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\ClubUnio\Models\{Account, Member, Tenant};
use App\ClubUnio\Resources\{MemberResource, MemberResource\Pages\ViewMember};
use App\ClubUnio\Services\MemberService;
use Filament\Facades\Filament;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\{DB, Http, Mail, Notification, Queue};
$target = $argv[2];$db = DB::connection('clubunio');
if ($db->getDriverName() !== 'pgsql' || $db->getDatabaseName() !== 'clubunio_'.$target
    || $db->selectOne('SELECT current_user AS role')->role !== 'clubunio_'.$target.'_app') exit(2);
Http::preventStrayRequests();Mail::fake();Notification::fake();Queue::fake();config(['cache.default' => 'array']);
$checks = [];$failed = false;$ok = function ($yes, $name) use (&$checks) { if (! $yes) throw new LogicException($name);$checks[] = $name; };
$db->beginTransaction();
try {
    $tenant = Tenant::create(['slug' => 'member-refresh-'.bin2hex(random_bytes(6)), 'name' => 'Synthetic member display']);
    config(['clubunio-representatives.enabled' => true, 'clubunio-representatives.tenant_ids' => [$tenant->id]]);
    $actor = new Account;$actor->forceFill(['username' => bin2hex(random_bytes(8)).'@example.invalid', 'display_name' => 'Synthetic office',
        'password' => bcrypt(bin2hex(random_bytes(20))), 'active' => true, 'api_only' => false])->save();
    $db->table('clubunio.tenant_accounts')->insert(['tenant_id' => $tenant->id, 'account_id' => $actor->id, 'role' => 'office', 'portal_enabled' => true]);
    Filament::setCurrentPanel(Filament::getPanel('clubunio'));Filament::auth()->setUser($actor);Filament::setTenant($tenant, isQuiet: true);
    $status = $db->table('clubunio.member_statuses')->insertGetId(['tenant_id' => $tenant->id, 'code' => 'qa_status', 'name' => 'Updated status', 'active' => true]);
    $type = $db->table('clubunio.member_types')->insertGetId(['tenant_id' => $tenant->id, 'code' => 'qa_type', 'name' => 'Updated type', 'active' => true]);
    foreach (['de', 'en'] as $locale) {
        app()->setLocale($locale);
        $id = $db->table('clubunio.members')->insertGetId(['tenant_id' => $tenant->id, 'first_name' => 'Synthetic', 'last_name' => 'Display',
            'email' => 'before@example.invalid', 'birth_date' => '1980-01-01']);
        $display = Member::findOrFail($id)->load(['status', 'type']);$page = new ViewMember;$page->record = $display;
        $schema = MemberResource::infolist(Schema::make($page)->record($display));
        $birth = $schema->getComponent(fn ($c) => $c instanceof TextEntry && $c->getName() === 'birth_date', withHidden: true);
        $before = $birth->getState();
        $edit = collect((new ReflectionMethod($page, 'getHeaderActions'))->invoke($page))->first(fn ($a) => $a instanceof \Filament\Actions\EditAction);
        $edit->livewire($page)->record($display);
        $updated = app(MemberService::class)->update($actor, $tenant, $id, ['_version' => MemberService::version($display),
            'birth_date' => '1990-02-02', 'first_name' => 'Updated', 'email' => 'after@example.invalid', 'status_id' => $status, 'type_id' => $type, 'billing_recipient_key' => 'self']);
        $ok($updated !== $display, $locale.'_service_returns_separate_instance');
        (new ReflectionMethod($page, 'afterActionCalled'))->invoke($page, $edit);
        $ok(true, $locale.'_shared_action_hook');
        $ok($page->getRecord() === $display, $locale.'_same_display_instance');
        $ok($display->birth_date->toDateString() === '1990-02-02' && $before != $birth->getState(), $locale.'_date_entry_refreshed');
        $ok($display->status?->name === 'Updated status' && $display->type?->name === 'Updated type', $locale.'_loaded_relations_refreshed');
        $ok(str_contains($page->getTitle(), 'Updated') && $display->email === 'after@example.invalid', $locale.'_header_and_contact_refreshed');
        $ok(MemberService::version($display) === MemberService::version($updated->fresh()), $locale.'_fresh_edit_version');
        app(MemberService::class)->update($actor, $tenant, $id, ['_version' => MemberService::version($display), 'city' => 'Second edit', 'billing_recipient_key' => 'self']);
        (new ReflectionMethod($page, 'afterActionCalled'))->invoke($page, $edit);$ok($page->getRecord()->city === 'Second edit', $locale.'_second_edit_without_reload');
    }
    $pages = glob($root.'/app/ClubUnio/Resources/*/Pages/View*.php');$count = 0;
    foreach ($pages as $file) {
        $source = file_get_contents($file);preg_match('/namespace\s+([^;]+);/', $source, $ns);preg_match('/class\s+(\w+)/', $source, $class);
        $name = $ns[1].'\\'.$class[1];
        if (! is_subclass_of($name, \Filament\Resources\Pages\ViewRecord::class)) continue;
        $ok(is_subclass_of($name, \App\ClubUnio\Resources\DossierViewRecord::class), 'shared_page_'.(++$count));
    }
    $ok($count >= 11, 'all_detail_pages');
    $ok(Http::recorded()->isEmpty(), 'zero_provider_http');
} catch (Throwable $e) {
    $failed = true;fwrite(STDERR, json_encode(['type' => $e::class, 'line' => $e->getLine(), 'check' => $e instanceof LogicException ? $e->getMessage() : null]).PHP_EOL);
} finally { while ($db->transactionLevel()) $db->rollBack(); }
echo json_encode(['target' => $target, 'checks' => count($checks), 'failed' => $failed, 'rollback' => true, 'outbound' => 0]).PHP_EOL;exit($failed ? 1 : 0);
