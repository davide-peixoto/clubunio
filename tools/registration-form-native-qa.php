<?php

// Synthetic native integration checks. Every fixture is enclosed in one rollback.
if (PHP_SAPI !== 'cli' || ! in_array($argv[2] ?? '', ['dev', 'stage', 'prod'], true)) exit(2);
$root = realpath($argv[1] ?? '');
if (! $root || ! is_file($root.'/vendor/autoload.php')) exit(2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\ClubUnio\Models\{Account, Registration, Tenant};
use App\ClubUnio\Resources\{RegistrationFields, RegistrationResource};
use App\ClubUnio\Services\RegistrationDataService;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\{Crypt, DB, Http, Mail, Notification, Queue};
use Illuminate\Validation\ValidationException;

class RegistrationFormQaHost extends Livewire\Component implements \Filament\Schemas\Contracts\HasSchemas
{
    use \Filament\Schemas\Concerns\InteractsWithSchemas;
    public array $data = [];
}

$target = $argv[2]; $db = DB::connection('clubunio');
if ($db->getDriverName() !== 'pgsql' || $db->getDatabaseName() !== 'clubunio_'.$target
    || $db->selectOne('SELECT current_user AS role')->role !== 'clubunio_'.$target.'_app'
    || (new Tenant)->getTable() !== 'clubunio.tenants') exit(2);
Http::preventStrayRequests(); Mail::fake(); Notification::fake(); Queue::fake();
config(['cache.default' => 'array']);
$checks = []; $failed = false;
$assert = function (bool $ok, string $name) use (&$checks) {
    if (! $ok) throw new LogicException($name);
    $checks[] = $name;
};
$db->beginTransaction();
try {
    $tenant = Tenant::create(['slug' => 'registration-form-qa-'.bin2hex(random_bytes(6)), 'name' => 'Synthetic registration form']);
    config(['clubunio-representatives.enabled' => true, 'clubunio-representatives.tenant_ids' => [$tenant->id]]);
    $actor = new Account;
    $actor->forceFill(['username' => bin2hex(random_bytes(8)).'@example.invalid', 'display_name' => 'Synthetic admin',
        'password' => bcrypt(bin2hex(random_bytes(20))), 'active' => true, 'api_only' => false])->save();
    $db->table('clubunio.tenant_accounts')->insert(['tenant_id' => $tenant->id, 'account_id' => $actor->id, 'role' => 'admin', 'portal_enabled' => true]);
    Filament::setCurrentPanel(Filament::getPanel('clubunio'));
    Filament::auth()->setUser($actor); Filament::setTenant($tenant, isQuiet: true);
    $insert = fn (string $table, array $values) => $db->table('clubunio.'.$table)->insertGetId(['tenant_id' => $tenant->id, 'active' => true] + $values);
    $country = $insert('countries', ['code' => 'CH', 'iso3' => 'CHE', 'name' => 'Schweiz']);
    $nationality = $insert('countries', ['code' => 'TR', 'iso3' => 'TUR', 'name' => 'Türkei']);
    $gender = $insert('genders', ['code' => 'qa', 'name' => 'Synthetic']);
    $review = $insert('registration_statuses', ['code' => 'review', 'name' => 'Synthetic review', 'workflow_key' => 'review']);
    $accepted = $insert('registration_statuses', ['code' => 'accepted', 'name' => 'Synthetic accepted', 'workflow_key' => 'accepted']);
    $values = ['first_name' => 'Synthetic', 'last_name' => 'Applicant', 'birth_date' => '1990-01-01', 'email' => 'synthetic@example.invalid',
        'street' => 'Fixture', 'postal_code' => '0000', 'city' => 'Fixture', 'country_id' => $country, 'nationality_id' => $nationality,
        'gender_id' => $gender, 'notes' => 'Preserve free text', 'ahv' => 'synthetic', 'representatives' => [], 'billing_recipient_key' => 'self'];
    $r = new Registration;
    $r->forceFill(['tenant_id' => $tenant->id, 'status_id' => $review, 'first_name' => 'Synthetic', 'last_name' => 'Applicant',
        'birth_date' => '1990-01-01', 'email' => 'synthetic@example.invalid', 'city' => 'Fixture', 'revision' => 1, 'active' => true,
        'applicant_encrypted' => Crypt::encryptString(json_encode($values, JSON_THROW_ON_ERROR))])->save();
    $service = app(RegistrationDataService::class);
    foreach (['de', 'en'] as $locale) {
        app()->setLocale($locale);
        $schema = Schema::make(new RegistrationFormQaHost)->model($r)->statePath('data')->components(RegistrationFields::applicant());
        $before = $r->applicant_encrypted; $schema->fill($service->formValues($r));
        foreach (['country_id' => $country, 'nationality_id' => $nationality] as $field => $id) {
            $select = $schema->getComponent(fn ($c) => $c instanceof Select && $c->getName() === $field, withHidden: true);
            $assert($select->isSearchable() && $select->isPreloaded() && $select->getOptionsLimit() >= 250, $locale.'_'.$field.'_search');
            $assert(isset($select->getOptions()[$id]) && (int) $select->getState() === $id, $locale.'_'.$field.'_label');
        }
        $assert($before === $r->fresh()->applicant_encrypted, $locale.'_opening_does_not_write');
        $table = RegistrationResource::table(\Filament\Tables\Table::make(new App\ClubUnio\Resources\RegistrationResource\Pages\ListRegistrations));
        $edit = $table->getFlatRecordActions()['applicant']->record($r);
        $assert($edit->getLabel() === __('Bearbeiten') && ! $edit->isIconButton() && $edit->isVisible(), $locale.'_visible_edit');
    }
    $updated = $service->save($actor, $tenant, $r->id, ['revision' => 1, 'city' => 'Updated fixture']);
    $assert($updated->revision === 2 && $updated->city === 'Updated fixture', 'update_persisted');
    $saved = $service->values($updated);
    $assert($saved['country_id'] === $country && $saved['nationality_id'] === $nationality && $saved['notes'] === $values['notes'] && $saved['ahv'] === 'synthetic', 'details_preserved');
    $assert($db->table('clubunio.object_changes')->where('tenant_id', $tenant->id)->where('object_type', 'registrations')->where('object_id', $r->id)->count() === 1, 'update_audited');
    try { $service->save($actor, $tenant, $r->id, ['revision' => 1]); $assert(false, 'stale_revision'); }
    catch (ValidationException $e) { $assert(isset($e->errors()['revision']), 'stale_revision'); }
    $updated->forceFill(['status_id' => $accepted])->save();
    try { $service->save($actor, $tenant, $r->id, ['revision' => 2]); $assert(false, 'accepted_locked'); }
    catch (ValidationException $e) { $assert(isset($e->errors()['first_name']), 'accepted_locked'); }
    $db->table('clubunio.tenant_accounts')->where('tenant_id', $tenant->id)->where('account_id', $actor->id)->update(['role' => 'member']);
    try { $service->save($actor, $tenant, $r->id, ['revision' => 2]); $assert(false, 'read_only_denied'); }
    catch (Symfony\Component\HttpKernel\Exception\HttpException $e) { $assert($e->getStatusCode() === 403, 'read_only_denied'); }
    $assert(Http::recorded()->isEmpty() && Queue::pushedJobs() === [] && Notification::sentNotifications() === [], 'no_outbound');
} catch (Throwable $e) {
    $failed = true;
    fwrite(STDERR, json_encode(['class' => $e::class, 'line' => $e->getLine(), 'check' => $e instanceof LogicException ? $e->getMessage() : null,
        'sqlstate' => $e instanceof Illuminate\Database\QueryException ? ($e->errorInfo[0] ?? null) : null]).PHP_EOL);
} finally {
    while ($db->transactionLevel()) $db->rollBack();
}
echo json_encode(['target' => $target, 'checks' => $checks, 'rollback' => true, 'failed' => $failed, 'outbound' => 0], JSON_THROW_ON_ERROR).PHP_EOL;
exit($failed ? 1 : 0);
