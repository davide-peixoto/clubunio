<?php

/** Run on an installed DEV/Stage release only; no DDL, providers or committed fixtures. */
final class MaterialInventoryNativeQa
{
    private static function canonical(array $value): array
    {
        foreach ($value as &$item) if (is_array($item)) $item = self::canonical($item);
        unset($item);
        if (! array_is_list($value)) ksort($value);
        return $value;
    }

    public static function assertTarget(string $target, string $driver, string $database, string $role, string $tenantTable, string $url, bool $productionReview = false): void
    {
        $urls = ['dev' => 'https://dev.clubunio.ch', 'stage' => 'https://stage.clubunio.com', 'prod' => 'https://app.clubunio.com'];
        if (! isset($urls[$target]) || ($target === 'prod' && ! $productionReview) || $driver !== 'pgsql' || $database !== 'clubunio_'.$target
            || $role !== 'clubunio_'.$target.'_app' || $tenantTable !== 'clubunio.tenants'
            || rtrim($url, '/') !== $urls[$target]) {
            throw new LogicException('Native material QA target rejected');
        }
    }

    public static function main(array $arguments): int
    {
        $target = $arguments[1] ?? '';
        $productionReview = $target === 'prod' && ($arguments[2] ?? '') === '--reviewed-production-20261202';
        if (PHP_SAPI !== 'cli' || ! in_array($target, ['dev', 'stage', 'prod'], true) || count($arguments) !== ($productionReview ? 3 : 2) || ($target === 'prod' && ! $productionReview)) {
            fwrite(STDERR, "Usage: php tools/material-inventory-native-qa.php dev|stage\n");
            return 2;
        }
        $root = dirname(__DIR__);
        require $root.'/vendor/autoload.php';
        $app = require $root.'/bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $db = Illuminate\Support\Facades\DB::connection('clubunio');
        $checks = 0;
        $limited = 0;
        $failed = false;
        $rolledBack = false;
        $tenantIds = [];
        try {
            if ($db->getDriverName() !== 'pgsql' || $db->transactionLevel() !== 0) {
                throw new LogicException('Clean PostgreSQL connection required');
            }
            $identity = $db->selectOne('SELECT current_database() AS database, current_user AS role');
            self::assertTarget($target, $db->getDriverName(), $identity->database, $identity->role,
                (new App\ClubUnio\Models\Tenant)->getTable(), (string) config('app.url'), $productionReview);
            Illuminate\Support\Facades\Http::fake(fn () => throw new LogicException('Outbound HTTP forbidden'));
            Illuminate\Support\Facades\Http::preventStrayRequests();
            Illuminate\Support\Facades\Mail::fake();
            Illuminate\Support\Facades\Queue::fake();
            Illuminate\Support\Facades\Event::fake();
            Illuminate\Support\Facades\Notification::fake();
            config(['cache.default' => 'array', 'session.driver' => 'array',
                'clubunio-mobile-push.delivery_enabled' => false]);
            if (! class_exists(App\ClubUnio\Services\MaterialInventoryService::class)) {
                throw new LogicException('Material inventory not installed');
            }
            $db->beginTransaction();
            $db->statement("SET LOCAL statement_timeout = '25s'");
            $db->statement("SET LOCAL lock_timeout = '3s'");
            $assert = static function (bool $value) use (&$checks): void {
                if (! $value) throw new LogicException('Material inventory integration assertion failed');
                $checks++;
            };
            $tag = 'material-qa-'.bin2hex(random_bytes(12));
            $tenantId = $db->table('clubunio.tenants')->insertGetId(['name' => 'Synthetic material QA', 'slug' => $tag]);
            $otherId = $db->table('clubunio.tenants')->insertGetId(['name' => 'Synthetic foreign QA', 'slug' => $tag.'-other']);
            $tenantIds = [$tenantId, $otherId];
            $insert = static fn (string $table, array $data): int => $db->table('clubunio.'.$table)->insertGetId($data + ['tenant_id' => $tenantId]);
            $actors = [];
            foreach (['admin', 'office', 'trainer', 'member', 'outsider'] as $role) {
                $id = $db->table('clubunio.accounts')->insertGetId(['username' => $tag.'-'.$role.'@example.invalid',
                    'display_name' => 'Synthetic QA', 'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT),
                    'active' => true, 'api_only' => false]);
                $db->table('clubunio.tenant_accounts')->insert(['tenant_id' => $role === 'outsider' ? $otherId : $tenantId,
                    'account_id' => $id, 'role' => $role === 'outsider' ? 'admin' : $role, 'portal_enabled' => true]);
                $actors[$role] = App\ClubUnio\Models\Account::findOrFail($id);
            }
            $members = [];
            foreach (['trainer', 'member'] as $role) {
                $members[$role] = $insert('members', ['first_name' => 'Synthetic', 'last_name' => 'QA', 'birth_date' => '1990-01-01']);
                $insert('account_member_links', ['account_id' => $actors[$role]->id, 'member_id' => $members[$role],
                    'kind' => 'self', 'state' => 'approved', 'source' => 'native_material_qa']);
            }
            $unrelatedMember = $insert('members', ['first_name' => 'Synthetic', 'last_name' => 'Other', 'birth_date' => '1990-01-01']);
            $season = $insert('seasons', ['name' => 'Synthetic current', 'starts_on' => now()->subMonth()->toDateString(),
                'ends_on' => now()->addYear()->toDateString(), 'active' => true]);
            $nextSeason = $insert('seasons', ['name' => 'Synthetic next', 'active' => true]);
            $team = $insert('teams', ['name' => 'Synthetic team', 'active' => true]);
            $teamSeason = $insert('team_seasons', ['team_id' => $team, 'season_id' => $season, 'label' => 'Synthetic current team', 'active' => true]);
            $nextTeam = $insert('team_seasons', ['team_id' => $team, 'season_id' => $nextSeason, 'label' => 'Synthetic next team', 'active' => true]);
            $insert('team_staff', ['team_season_id' => $teamSeason, 'member_id' => $members['trainer'], 'active' => true]);
            $insert('team_players', ['team_season_id' => $teamSeason, 'member_id' => $members['member'], 'active' => true]);
            $insert('tenant_settings', ['area' => 'general', 'key' => 'SaisonID', 'label' => 'Synthetic current season',
                'value_type' => 'string', 'encrypted_value' => Illuminate\Support\Facades\Crypt::encryptString((string) $season),
                'enabled' => true, 'is_secret' => false]);
            foreach (['draft', 'issued', 'confirmed', 'cancelled'] as $code) {
                $insert('material_receipt_statuses', ['code' => $code, 'name' => 'Synthetic '.$code, 'active' => true]);
            }
            foreach (['kinds', 'groups', 'conditions', 'dress_variants'] as $kind) {
                $insert('inventory_lookups', ['kind' => $kind, 'code' => 'qa', 'name_de' => 'Synthetic', 'name_en' => 'Synthetic', 'active' => true]);
            }
            $db->table('clubunio.mobile_module_options')->insert(['tenant_id' => $tenantId,
                'key' => 'Material', 'name' => 'Synthetic material', 'sort_order' => 1, 'active' => true]);
            $db->table('clubunio.inventory_cutovers')->insert(['tenant_id' => $tenantId, 'enabled' => true]);
            $tenant = App\ClubUnio\Models\Tenant::findOrFail($tenantId);
            $other = App\ClubUnio\Models\Tenant::findOrFail($otherId);
            request()->setMethod('POST');
            request()->attributes->set('clubunioWorkspace', true);
            config(['clubunio-team-material.enabled' => true, 'clubunio-team-material.tenant_ids' => [$tenantId]]);
            $service = app(App\ClubUnio\Services\MaterialInventoryService::class);
            $command = static fn (array $payload = []): array => $payload + ['command_key' => (string) Illuminate\Support\Str::uuid(), 'revision' => 0];
            $workspace = $service->workspace($actors['admin'], $tenant);
            foreach (['capabilities', 'articles', 'dress_sets', 'locations', 'balances', 'movements', 'legacy_review', 'lookups', 'members', 'teams', 'pagination'] as $key) {
                $assert(array_key_exists($key, $workspace));
            }
            // Only synthetic tenant-local lookups, never borrowed from an existing club.
            $lookup = static function (string $key) use ($workspace): string {
                $rows = array_values(array_filter($workspace['lookups'][$key] ?? [], static fn ($row) => $row['active']));
                if ($rows === []) throw new LogicException('New tenant has no active material lookups');
                return $rows[0]['code'];
            };
            $condition = $lookup('conditions');
            $dress = $service->saveDressSet($actors['admin'], $tenant, null, $command(['name' => 'Synthetic home kit',
                'variant_code' => $lookup('dress_variants'), 'team_season_id' => $teamSeason,
                'prints' => ['front' => ['sponsor' => 'Synthetic sponsor', 'color' => 'red'], 'back' => ['text' => 'Synthetic team']]]));
            $articleInput = ['name' => 'Synthetic shirt', 'kind_code' => $lookup('kinds'), 'group_code' => $lookup('groups'),
                'size' => 'M', 'number' => '7', 'tracking' => 'quantity', 'dress_set_id' => $dress['id'],
                'print_overrides' => ['front' => ['text' => 'Synthetic override']], 'active' => true];
            $article = $service->saveArticle($actors['admin'], $tenant, null, $command($articleInput));
            $locations = [];
            foreach (['warehouse', 'team', 'member', 'unrelated', 'next'] as $kind) {
                $payload = ['name' => 'Synthetic '.$kind, 'kind' => match ($kind) {'next' => 'team', 'unrelated' => 'member', default => $kind}];
                if (in_array($kind, ['team', 'next'], true)) $payload += ['team_season_id' => $kind === 'team' ? $teamSeason : $nextTeam, 'accountable_member_id' => $members['trainer']];
                if (in_array($kind, ['member', 'unrelated'], true)) $payload['member_id'] = $kind === 'member' ? $members['member'] : $unrelatedMember;
                $locations[$kind] = $service->saveLocation($actors['admin'], $tenant, null, $command($payload));
            }
            $balances = static fn () => collect($service->workspace($actors['admin'], $tenant)['balances'])->where('article_id', $article['id']);
            $quantity = static fn (string $location): int => (int) $balances()->where('location_id', $locations[$location]['id'])->sum('quantity');
            $sum = static fn (): int => (int) $balances()->sum('quantity');
            $state = static function () use ($db, $tenantId): string {
                $rows = [];
                foreach (['inventory_commands', 'inventory_articles', 'inventory_dress_sets', 'inventory_locations',
                    'inventory_balances', 'inventory_movements', 'inventory_season_closures', 'material_receipts', 'material_returns'] as $table) {
                    $rows[$table] = $db->table('clubunio.'.$table)->where('tenant_id', $tenantId)->orderBy('id')->get()->all();
                }
                return hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
            };
            $reject = static function (callable $call, array $codes) use ($db, $assert, $state): void {
                $before = $state();
                $level = $db->transactionLevel();
                $db->beginTransaction();
                $denied = false;
                try {
                    $call();
                } catch (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
                    $assert(in_array($error->getStatusCode(), $codes, true));
                    $denied = true;
                } catch (Illuminate\Validation\ValidationException $error) {
                    $assert(in_array(422, $codes, true));
                    $denied = true;
                } catch (Illuminate\Database\RecordNotFoundException|Illuminate\Database\RecordsNotFoundException $error) {
                    $assert(in_array(404, $codes, true));
                    $denied = true;
                } finally {
                    // Check before our safety savepoint rolls back; otherwise partial writes could be hidden.
                    $after = $state();
                    while ($db->transactionLevel() > $level) $db->rollBack();
                }
                $assert($denied);
                $assert($before === $after);
            };
            $received = $command(['article_id' => $article['id'], 'to_location_id' => $locations['warehouse']['id'], 'quantity' => 12, 'condition_code' => $condition]);
            $receipt = $service->receive($actors['admin'], $tenant, $received);
            $assert($sum() === 12 && $quantity('warehouse') === 12);
            $assert(self::canonical($receipt) === self::canonical($service->receive($actors['admin'], $tenant, $received)));
            $assert($sum() === 12);
            $reject(fn () => $service->receive($actors['admin'], $tenant, array_replace($received, ['quantity' => 13])), [409]);
            $reject(fn () => $service->receive($actors['office'], $tenant, $received), [409]);
            $reject(fn () => $service->receive($actors['admin'], $tenant, $command(array_replace($received, [
                'command_key' => (string) Illuminate\Support\Str::uuid(), 'quantity' => 0]))), [422]);
            $reject(fn () => $service->saveArticle($actors['admin'], $tenant, $article['id'], $command($articleInput)), [409]);
            $foreignLocation = $db->table('clubunio.inventory_locations')->insertGetId(['tenant_id' => $otherId,
                'name' => 'Synthetic foreign warehouse', 'kind' => 'warehouse', 'active' => true]);
            $reject(fn () => $service->receive($actors['admin'], $tenant, $command(['article_id' => $article['id'],
                'to_location_id' => $foreignLocation, 'quantity' => 1, 'condition_code' => $condition])), [404]);
            $transfer = static fn (string $from, string $to, int $units): array => $command(['article_id' => $article['id'],
                'from_location_id' => $locations[$from]['id'], 'to_location_id' => $locations[$to]['id'], 'quantity' => $units, 'condition_code' => $condition]);
            $teamMove = $service->transfer($actors['admin'], $tenant, $transfer('warehouse', 'team', 8));
            $memberMove = $service->transfer($actors['admin'], $tenant, $transfer('team', 'member', 2));
            $assert($sum() === 12 && $quantity('warehouse') === 4 && $quantity('team') === 6 && $quantity('member') === 2);
            $assert($teamMove['receipt_id'] !== null && $memberMove['receipt_id'] !== null);
            $model = App\ClubUnio\Models\MaterialReceipt::where('tenant_id', $tenantId)->findOrFail($memberMove['receipt_id']);
            $assert($model->state === 'issued' && $model->confirmed_at === null && $model->confirmed_by === null);
            $snapshot = $model->snapshot;
            $hash = $model->snapshot_hash;
            $confirmation = $service->confirmReceipt($actors['member'], $tenant, $model->id,
                $command(['revision' => $model->revision, 'accepted' => true]));
            $assert($confirmation['state'] === 'confirmed');
            $confirmed = $model->fresh();
            $assert($confirmed->state === 'confirmed' && (int) $confirmed->confirmed_by === (int) $actors['member']->id);
            $assert($confirmed->snapshot === $snapshot && $confirmed->snapshot_hash === $hash);
            $pdf = $service->receiptPdf($actors['member'], $tenant, $confirmed->id);
            $assert($pdf->getStatusCode() === 200 && str_starts_with($pdf->getContent(), '%PDF-'));
            $assert(str_contains((string) $pdf->headers->get('Cache-Control'), 'private'));
            $reject(fn () => app(App\ClubUnio\Services\MaterialReceiptService::class)->transition($actors['admin'], $tenant,
                $confirmed->id, $confirmed->revision, 'cancel', ['reason' => 'Synthetic invalid cancellation']), [409]);
            $reject(fn () => app(App\ClubUnio\Services\MaterialReturnService::class)->book($actors['admin'], $tenant,
                $confirmed->id, 1, ['quantity' => 1, 'returned_on' => now('Europe/Zurich')->toDateString(), 'condition' => 'Synthetic'],
                (string) Illuminate\Support\Str::uuid()), [409]);
            $reject(fn () => app(App\ClubUnio\Services\TeamMaterialService::class)->save($actors['admin'], $tenant,
                $teamSeason, null, ['revision' => 0]), [409]);
            $reject(fn () => app(App\ClubUnio\Services\MaterialReceiptService::class)->save($actors['admin'], $tenant, null,
                ['revision' => 0, 'member_id' => $members['member'], 'title' => 'Synthetic duplicate custody',
                    'handover_on' => now('Europe/Zurich')->toDateString(), 'items' => [['description' => 'Synthetic', 'quantity' => 1]]]), [409]);
            $movement = collect($service->workspace($actors['admin'], $tenant)['movements'])->firstWhere('id', $memberMove['id']);
            $movementSnapshot = $movement['snapshot'];
            if (is_string($movementSnapshot)) $movementSnapshot = json_decode($movementSnapshot, true, flags: JSON_THROW_ON_ERROR);
            $assert(($movementSnapshot['effective_prints']['front']['sponsor'] ?? null) === 'Synthetic sponsor');
            $assert(($movementSnapshot['effective_prints']['front']['color'] ?? null) === 'red');
            $assert(($movementSnapshot['effective_prints']['front']['text'] ?? null) === 'Synthetic override');
            $assert(($movementSnapshot['effective_prints']['back']['text'] ?? null) === 'Synthetic team');
            $service->saveDressSet($actors['admin'], $tenant, $dress['id'], $command(['revision' => $dress['revision'],
                'name' => 'Synthetic changed kit', 'variant_code' => $lookup('dress_variants'),
                'team_season_id' => $teamSeason, 'prints' => ['front' => ['sponsor' => 'Changed sponsor']]]));
            $assert($model->fresh()->snapshot === $snapshot && $model->fresh()->snapshot_hash === $hash);
            $assert(collect($service->workspace($actors['admin'], $tenant)['movements'])->firstWhere('id', $memberMove['id'])['snapshot'] === $movement['snapshot']);
            $db->table('clubunio.inventory_lookups')->insert(['tenant_id' => $tenantId, 'kind' => 'conditions',
                'code' => 'qa_second', 'name_de' => 'Synthetic second', 'name_en' => 'Synthetic second', 'active' => true]);
            $mixed = $service->saveArticle($actors['admin'], $tenant, null, $command(array_replace($articleInput, ['name' => 'Synthetic mixed condition kit'])));
            foreach ([$condition, 'qa_second'] as $bucketCondition) {
                $service->receive($actors['admin'], $tenant, $command(['article_id' => $mixed['id'],
                    'to_location_id' => $locations['warehouse']['id'], 'quantity' => 1, 'condition_code' => $bucketCondition]));
            }
            $kitInput = ['dress_set_id' => $dress['id'], 'from_location_id' => $locations['warehouse']['id'],
                'to_location_id' => $locations['team']['id'], 'lines' => [
                    ['article_id' => $mixed['id'], 'quantity' => 1, 'condition_code' => $condition],
                    ['article_id' => $mixed['id'], 'quantity' => 1, 'condition_code' => 'qa_second'],
                ]];
            $duplicateKit = $kitInput;
            $duplicateKit['lines'][1] = $duplicateKit['lines'][0];
            $reject(fn () => $service->transferDressSet($actors['admin'], $tenant, $command($duplicateKit)), [422]);
            $kit = $service->transferDressSet($actors['admin'], $tenant, $command($kitInput));
            $assert(count($kit['movement_ids']) === 2 && $kit['receipt_id'] !== null);
            $kitReceipt = $service->receipt($actors['admin'], $tenant, $kit['receipt_id']);
            $assert(count($kitReceipt['snapshot']['inventory']['items']) === 2);
            $assert($db->table('clubunio.inventory_movements')->where('tenant_id', $tenantId)
                ->whereIn('id', $kit['movement_ids'])->where('receipt_id', $kit['receipt_id'])->count() === 2);
            $db->table('clubunio.mobile_module_options')->where('tenant_id', $tenantId)->where('key', 'Material')->update(['active' => false]);
            $reject(fn () => app(App\ClubUnio\Services\TeamMaterialService::class)->save($actors['admin'], $tenant,
                $teamSeason, null, ['revision' => 0]), [409]);
            $db->table('clubunio.mobile_module_options')->where('tenant_id', $tenantId)->where('key', 'Material')->update(['active' => true]);
            $service->returnMaterial($actors['admin'], $tenant, $transfer('member', 'warehouse', 2));
            $assert($sum() === 12 && $quantity('warehouse') === 6 && $quantity('member') === 0);
            $reject(fn () => $service->transfer($actors['admin'], $tenant, $transfer('team', 'member', 7)), [409, 422]);
            $reject(fn () => $service->transfer($actors['member'], $tenant, $transfer('warehouse', 'member', 1)), [403]);
            $reject(fn () => $service->workspace($actors['outsider'], $tenant), [403]);
            $reject(fn () => $service->workspace($actors['admin'], $other), [403]);
            $personal = $service->workspace($actors['member'], $tenant);
            $assert(collect($personal['locations'])->contains(fn ($row) => (int) $row['id'] === $locations['member']['id']));
            $assert(collect($personal['locations'])->every(fn ($row) => (int) ($row['member_id'] ?? 0) === $members['member']));
            $assert(collect($personal['members'])->every(fn ($row) => (int) $row['id'] === $members['member']));
            $trainer = $service->workspace($actors['trainer'], $tenant);
            $assert(collect($trainer['locations'])->contains(fn ($row) => (int) $row['id'] === $locations['team']['id']));
            $assert(! collect($trainer['locations'])->contains(fn ($row) => in_array($row['id'], [$locations['warehouse']['id'], $locations['unrelated']['id'], $locations['next']['id']], true)));
            $bucket = $balances()->first(fn ($row) => (int) $row['location_id'] === $locations['warehouse']['id'] && $row['condition_code'] === $condition);
            $count = $command(['article_id' => $article['id'], 'location_id' => $locations['warehouse']['id'], 'condition_code' => $condition,
                'counted_quantity' => 5, 'balance_revision' => $bucket['revision'], 'reason' => 'Synthetic counted difference']);
            $service->stocktake($actors['admin'], $tenant, $count);
            $assert($sum() === 11 && $quantity('warehouse') === 5);
            $reject(fn () => $service->stocktake($actors['admin'], $tenant, $command(array_replace($count, ['command_key' => (string) Illuminate\Support\Str::uuid()]))), [409]);
            $service->dispose($actors['admin'], $tenant, $command(['article_id' => $article['id'], 'from_location_id' => $locations['warehouse']['id'],
                'quantity' => 1, 'condition_code' => $condition, 'disposition' => 'destroy', 'reason' => 'Synthetic disposal']));
            $assert($sum() === 10 && $quantity('warehouse') === 4);
            $close = $command(['season_id' => $season, 'target_season_id' => $nextSeason,
                'transfers' => [['from_location_id' => $locations['team']['id'], 'to_location_id' => $locations['next']['id']]], 'reason' => 'Synthetic season transfer']);
            $closed = $service->closeSeason($actors['admin'], $tenant, $close);
            $assert($sum() === 10 && $quantity('team') === 0 && $quantity('next') === 6);
            $assert(self::canonical($closed) === self::canonical($service->closeSeason($actors['admin'], $tenant, $close)));
            $assert($sum() === 10);
            $level = $db->transactionLevel();
            $db->beginTransaction();
            try {
                $db->table('clubunio.accounts')->where('id', $actors['admin']->id)->update(['active' => false]);
                $denied = false;
                try {
                    $service->receive($actors['admin'], $tenant, $received);
                } catch (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
                    $assert($error->getStatusCode() === 403);
                    $denied = true;
                }
                $assert($denied);
            } finally {
                while ($db->transactionLevel() > $level) $db->rollBack();
            }

            // These assertions require the real Page and named registration, not a mocked workspace.
            $pageClass = App\ClubUnio\Pages\MaterialInventory::class;
            $componentClass = App\Livewire\ClubUnio\MaterialInventoryWorkspace::class;
            if (class_exists($pageClass) && class_exists($componentClass)) {
                $assert(Livewire\Livewire::new('clubunio.material-inventory-workspace') instanceof $componentClass);
                Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('clubunio'));
                Filament\Facades\Filament::auth()->setUser($actors['admin']);
                Filament\Facades\Filament::setTenant($tenant, isQuiet: true);
                $session = $app['session']->driver('array');
                $session->start();
                $request = Illuminate\Http\Request::create(config('app.url').'/material-inventory');
                $request->setLaravelSession($session);
                $request->setUserResolver(fn () => $actors['admin']);
                $request->setRouteResolver(fn () => (new Illuminate\Routing\Route('GET', '/material-inventory', fn () => null))->name('filament.clubunio.pages.material-inventory'));
                $app->instance('request', $request);
                Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);
                app(App\ClubUnio\Services\ActiveTenant::class)->select($request, $tenant);
                Filament\Facades\Filament::bootCurrentPanel();
                foreach (['de', 'en'] as $locale) {
                    $app->setLocale($locale);
                    $html = (string) Livewire\Livewire::mount($pageClass);
                    $assert(strlen($html) > 500 && str_contains($html, 'wire:id'));
                }
            } else {
                $limited++;
            }
            $assert($db->transactionLevel() === 1);
            $assert(Illuminate\Support\Facades\Http::recorded()->isEmpty());
            // Internal notification/queue intents are allowed; all transports/listeners must remain faked.
            $assert(Illuminate\Support\Facades\Mail::getFacadeRoot() instanceof Illuminate\Support\Testing\Fakes\MailFake);
            $assert(Illuminate\Support\Facades\Queue::getFacadeRoot() instanceof Illuminate\Support\Testing\Fakes\QueueFake);
            $assert(Illuminate\Support\Facades\Event::getFacadeRoot() instanceof Illuminate\Support\Testing\Fakes\EventFake);
            $assert(Illuminate\Support\Facades\Notification::getFacadeRoot() instanceof Illuminate\Support\Testing\Fakes\NotificationFake);
        } catch (Throwable $error) {
            $failed = true;
            $diagnostic = storage_path('app/private/material-inventory-qa-error.json');
            if (is_dir(dirname($diagnostic))) {
                file_put_contents($diagnostic, json_encode(['class' => $error::class,
                    'message' => $error->getMessage(), 'file' => $error->getFile(),
                    'line' => $error->getLine(), 'trace' => $error->getTraceAsString()], JSON_THROW_ON_ERROR));
                chmod($diagnostic, 0600);
            }
            // Never print exception messages, SQL, identifiers or fixture data.
            fwrite(STDERR, 'Material inventory QA failed: '.$error::class.PHP_EOL);
        } finally {
            while ($db->transactionLevel() > 0) $db->rollBack();
            $rolledBack = true;
        }
        if ($tenantIds !== [] && $db->table('clubunio.tenants')->whereIn('id', $tenantIds)->exists()) {
            $failed = true;
            $rolledBack = false;
        }
        echo json_encode(['checks' => $checks, 'failed' => (int) $failed, 'limitations' => $limited,
            'rolled_back' => $rolledBack, 'outbound' => 0], JSON_THROW_ON_ERROR).PHP_EOL;
        return $failed ? 4 : ($limited > 0 ? 5 : 0);
    }
}

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    exit(MaterialInventoryNativeQa::main($argv));
}
