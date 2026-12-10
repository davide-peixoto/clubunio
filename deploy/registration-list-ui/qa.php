<?php
// Read-only authorization and UI comparison on a fresh restored database, never on live.
if (PHP_SAPI !== 'cli') exit(2);
[$script, $root, $database, $mode] = $argv;
if (! preg_match('/^clubunio_registration_ui_qa_[a-f0-9]{12}$/D', $database)) exit(3);
$meta = json_decode(file_get_contents($root.'/qa-meta.json'), true, 32, JSON_THROW_ON_ERROR);
$loader = require $root.'/vendor/autoload.php';
$loader->setPsr4('App\\', [$root.'/app']);
foreach ($loader->getClassMap() as $class => $old) {
    if (str_starts_with($class, 'App\\')) {
        $path = $root.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($path)) $loader->addClassMap([$class => $path]);
    }
}
if ($mode === 'baseline') $loader->addClassMap(['App\\ClubUnio\\Resources\\RegistrationResource' => $root.'/storage/RegistrationResource.before.php']);
$app = require $root.'/bootstrap/app.php';
$app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class, function () use ($root, $database, $meta) {
    $connection = config('clubunio.connection');
    $connection['database'] = $database;
    if ($meta['target'] === 'dev') {
        $stage = require '/home/runcloud/webapps/ClubUnioStage/bootstrap/cache/config.php';
        foreach (['host', 'port', 'sslmode', 'sslrootcert'] as $key) $connection[$key] = $stage['clubunio']['connection'][$key] ?? null;
    }
    config(['clubunio.connection' => $connection, 'database.connections.clubunio' => $connection,
        'cache.default' => 'array', 'mail.default' => 'array', 'session.driver' => 'array',
        'view.compiled' => $root.'/storage/framework/views', 'logging.default' => 'null']);
});
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $error) use ($root) {
    file_put_contents($root.'/storage/private-qa-error.log', (string) $error);
    fwrite(STDERR, "Registration UI comparison failed; private diagnostic retained.\n");
    exit(1);
});

use App\ClubUnio\Models\{Account, Registration, Tenant};
use App\ClubUnio\Resources\RegistrationResource;
use App\ClubUnio\Resources\RegistrationResource\Pages\ListRegistrations;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Tables\Table;
use Illuminate\Support\Facades\{DB, Http, Mail, Notification, Queue};

$db = DB::connection('clubunio');
if ($db->selectOne('select current_database() n')->n !== $database) exit(4);
Http::preventStrayRequests();
Http::fake(fn () => throw new RuntimeException('Unexpected external request'));
Mail::fake(); Queue::fake(); Notification::fake();
$checks = 0;
$check = function ($condition) use (&$checks) {
    if (! $condition) throw new RuntimeException('Registration UI check '.($checks + 1).' failed');
    $checks++;
};
$db->beginTransaction();
$db->statement('SET TRANSACTION READ ONLY');
try {
    $tenant = Tenant::findOrFail($meta['tenant_id']);
    Filament::setCurrentPanel(Filament::getPanel('clubunio'));
    Filament::setTenant($tenant, isQuiet: true);
    $memberships = $db->table('clubunio.tenant_accounts')->where('tenant_id', $tenant->id)
        ->whereIn('role', ['admin', 'office', 'technical_lead', 'trainer', 'profile', 'member'])->orderBy('account_id')->get();
    $actors = [];
    foreach ($memberships as $membership) {
        if (isset($actors[$membership->role])) continue;
        $actor = Account::where('active', true)->where('api_only', false)->find($membership->account_id);
        if ($actor) $actors[$membership->role] = $actor;
    }
    $check(isset($actors['admin']));
    $matrix = [];
    foreach ($actors as $role => $actor) {
        $request = Illuminate\Http\Request::create('https://registration-ui.invalid/registrations');
        $request->setUserResolver(fn () => $actor);
        $app->instance('request', $request);
        $app->forgetInstance(App\ClubUnio\Services\BackofficeReadContext::class);
        Filament::auth()->setUser($actor);
        $allowed = RegistrationResource::canViewAny();
        $matrix[$role] = ['allowed' => $allowed];
        if (! $allowed) continue;
        $records = RegistrationResource::getEloquentQuery()->with('status')->orderByDesc('id')->limit(5)->get();
        $check($records->isNotEmpty() && $records->every(fn ($record) => (int) $record->tenant_id === (int) $tenant->id));
        foreach ($records as $record) {
            $table = RegistrationResource::table(Table::make(new ListRegistrations));
            $actions = [];
            foreach ($table->getRecordActions() as $item) {
                $item->record($record);
                if ($item instanceof ActionGroup) $actions += $item->getFlatActions();
                else $actions[$item->getName()] = $item;
            }
            foreach ($actions as $name => $action) $matrix[$role]['rows'][$record->id][$name] = $action->record($record)->isVisible();
            ksort($matrix[$role]['rows'][$record->id]);
        }
    }
    $path = $root.'/storage/baseline.json';
    if ($mode === 'baseline') {
        file_put_contents($path, json_encode($matrix, JSON_THROW_ON_ERROR));
        echo json_encode(['baseline' => true, 'roles' => count($matrix)]);
    } else {
        $check($matrix === json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR));
        Filament::auth()->setUser($actors['admin']);
        $app->instance('request', Illuminate\Http\Request::create('https://registration-ui.invalid/registrations'));
        foreach (['de', 'en'] as $language) {
            $app->setLocale($language);
            $table = RegistrationResource::table(Table::make(new ListRegistrations));
            $actions = $table->getRecordActions();
            $check(count($actions) === 2);
            $check($actions[0]->getName() === 'admissionOverview');
            $check($actions[1] instanceof ActionGroup);
            $check($actions[1]->getLabel() === trans('registration_ui.more_actions'));
            $check(count($table->getHeaderActions()) === 3);
            $check(count($table->getHeaderActions()[0]->getFlatActions()) === 2);
            $check($table->getFiltersLayout() === \Filament\Tables\Enums\FiltersLayout::AboveContent);
            $check($table->getFiltersFormColumns() === ['default' => 1, 'md' => 2, 'xl' => 4]);
            $record = RegistrationResource::getEloquentQuery()->orderByDesc('id')->firstOrFail();
            $page = new class {
                public array $mounted = [];
                public function mountTableAction($name, $key): void { $this->mounted[] = [$name, $key]; }
            };
            foreach (['first_name', 'last_name'] as $column) {
                $callback = $table->getColumn($column)->getAction();
                $check($callback instanceof Closure);
                $callback($record, $page);
            }
            $check($page->mounted === [['view', $record->id], ['view', $record->id]]);
            foreach (['view', 'applicant', 'applicantAccess', 'linkApplicantAccount', 'messages', 'documents', 'admission_reject', 'admission_license'] as $name) {
                $check(isset($actions[1]->getFlatActions()[$name]));
            }
            foreach (['stage', 'license'] as $category) {
                $options = RegistrationResource::processFilterOptions($category);
                $check($options !== []);
                foreach ($options as $code => $label) {
                    $column = $category === 'stage' ? 'stage' : 'license_state';
                    $count = $db->table('clubunio.registration_processes')->where('tenant_id', $tenant->id)->where($column, $code)->count();
                    $check(str_ends_with($label, ' ('.$count.')'));
                }
            }
        }
        $check(Http::recorded()->isEmpty());
        $mail = Mail::getFacadeRoot();
        $check((new ReflectionProperty($mail, 'mailables'))->getValue($mail) === []
            && (new ReflectionProperty($mail, 'queuedMailables'))->getValue($mail) === []);
        $check(Queue::pushedJobs() === []);
        echo json_encode(['checks' => $checks, 'roles_compared' => array_keys($matrix), 'visibility_preserved' => true,
            'provider_requests' => 0, 'business_writes' => 0, 'languages' => ['de', 'en']]);
    }
} finally {
    $db->rollBack();
}
