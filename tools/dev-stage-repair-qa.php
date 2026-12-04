<?php
// Read-only native acceptance; no member data or credentials are emitted.
use App\ClubUnio\Models\{Account, Member, Tenant};
use App\ClubUnio\Resources\Relations\RepresentativesRelationManager;
use App\ClubUnio\Resources\MemberResource\Pages\ViewMember;
use App\ClubUnio\Services\{ModulePermissionService, TenantDocumentStorage};
use Filament\Facades\Filament;
use Filament\Tables\Table;
use Illuminate\Support\Facades\{DB, Http, Mail, Queue};

try {
    [$script, $root, $env, $private] = $argv;
    if (! in_array($env, ['dev', 'stage'], true)) throw new LogicException('DEV/Stage only');
    chdir($root); require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    config(['logging.default' => 'null', 'cache.default' => 'array', 'session.driver' => 'array', 'view.compiled' => $private.'/views']);
    if (! is_dir($private.'/views')) mkdir($private.'/views', 0700);
    (new ReflectionProperty(Illuminate\View\Compilers\Compiler::class, 'cachePath'))->setValue(app('blade.compiler'), $private.'/views');
    Http::preventStrayRequests(); Mail::fake(); Queue::fake();
    $db = DB::connection('clubunio');
    if ($db->selectOne('SELECT current_database() d')->d !== 'clubunio_'.$env) throw new LogicException('Database mismatch');
    $db->beginTransaction(); $db->statement('SET TRANSACTION READ ONLY');
    $tenant = Tenant::whereIn('id', config('clubunio-representatives.tenant_ids', []))
        ->whereHas('members', fn ($q) => $q->whereHas('representatives'))->firstOrFail();
    $actor = Account::where('active', true)->where('api_only', false)->whereHas('tenants', fn ($q) => $q->where('clubora.tenants.id', $tenant->id)->whereIn('clubora.tenant_accounts.role', ModulePermissionService::FULL_BACKOFFICE_ROLES))->firstOrFail();
    Filament::setCurrentPanel(Filament::getPanel('clubunio')); Filament::auth()->setUser($actor); Filament::setTenant($tenant, isQuiet: true);
    $request = Illuminate\Http\Request::create(config('app.url').'/members');
    $request->setLaravelSession(app('session')->driver()); $app->instance('request', $request);
    $with = Member::where('tenant_id', $tenant->id)->whereHas('representatives')->firstOrFail();
    $empty = Member::where('tenant_id', $tenant->id)->whereDoesntHave('representatives')->firstOrFail();
    $checks = 0;
    foreach (['de', 'en'] as $locale) {
        app()->setLocale($locale);
        foreach ([$with, $empty] as $member) {
            $manager = new RepresentativesRelationManager; $manager->ownerRecord = $member; $manager->pageClass = ViewMember::class;
            $table = $manager->table(Table::make($manager)->relationship(fn () => $member->representatives()));
            $rows = $table->getQuery()->orderBy('id')->get();
            if ($rows->pluck('id')->all() !== $member->representatives()->where('tenant_id', $tenant->id)->orderBy('id')->pluck('id')->all()) throw new LogicException('Query mismatch');
            foreach ($rows as $row) if ((int) $row->tenant_id !== (int) $tenant->id || (int) $row->member_id !== (int) $member->id || ! $row->relationLoaded('contact') || ! $row->relationLoaded('relationType')) throw new LogicException('Relationship isolation mismatch');
            $html = Livewire\Livewire::withoutLazyLoading()->mount(RepresentativesRelationManager::class, ['ownerRecord' => $member, 'pageClass' => ViewMember::class]);
            if (! str_contains($html, trans('representatives.add'))) throw new LogicException('Render failed');
            $checks += 3;
        }
    }
    $foreign = clone $empty; $foreign->tenant_id = 99999999;
    if (RepresentativesRelationManager::canViewForRecord($foreign, ViewMember::class)) throw new LogicException('Cross tenant access');
    $checks++;
    try {
        app(TenantDocumentStorage::class)->read((new Tenant)->forceFill(['id' => 99999999, 'slug' => 'qa-foreign']), 'upload/anmeldungen/', 'photo.jpeg');
        throw new LogicException('Foreign storage access');
    } catch (Symfony\Component\HttpKernel\Exception\HttpException $error) {
        if ($error->getStatusCode() !== 404) throw $error;
        $checks++;
    }
    $db->rollBack();
    echo json_encode(['passed' => true, 'checks' => $checks, 'read_only' => true, 'full_livewire_render_de_en' => true, 'populated_and_empty' => true, 'cross_tenant_denied' => true, 'provider_writes' => 0, 'real_attachment_reads_tested' => false]), PHP_EOL;
} catch (Throwable $error) {
    if (isset($private)) file_put_contents($private.'/qa-error-private.txt', (string) $error);
    fwrite(STDERR, "Native DEV/Stage QA stopped; private diagnostic retained\n"); exit(1);
}
