<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Pages\BexioReconciliation;
use App\ClubUnio\Resources\InvoiceResource\Pages\ViewInvoice;
use App\ClubUnio\Services\BackofficeReadContext;
use App\ClubUnio\Services\BexioInvoiceImportWorkService;
use App\ClubUnio\Services\InvoiceWorkflowService;
use App\ClubUnio\Services\ModulePermissionService;
use App\ClubUnio\Services\StatusStyleService;
use Filament\Facades\Filament;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class BexioInvoiceImportUiTest extends TestCase
{
    private $work;

    private bool $available = true;

    private array $requestedPages = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake();
        Filament::setCurrentPanel(Filament::getPanel('clubunio'));
        $this->actingAs((new Account)->forceFill(['id' => 12, 'active' => true]), 'clubunio');
        Filament::setTenant((new Tenant)->forceFill(['id' => 42, 'slug' => 'import-ui-fixture']));
        $this->app->instance(ModulePermissionService::class, new class
        {
            public function isProfile(...$arguments): bool
            {
                return false;
            }
        });
        $this->mock(StatusStyleService::class)->shouldReceive('colors')->andReturn([]);
        $readContext = $this->mock(BackofficeReadContext::class);
        $readContext->shouldReceive('withoutSnapshot', 'duringRender')->andReturnUsing(fn ($callback) => $callback());
        // The parent backend may not be installed in this UI-only checkout.
        $this->work = Mockery::mock();
        $this->app->instance(BexioInvoiceImportWorkService::class, $this->work);
        $this->work->shouldReceive('available')->andReturnUsing(fn () => $this->available);
        $this->work->shouldReceive('attention')->andReturnUsing(function ($actor, $tenant, $page) {
            $this->assertSame(12, $actor->id);
            $this->assertSame(42, $tenant->id);
            $this->requestedPages[] = $page;

            return new LengthAwarePaginator(collect(range(($page - 1) * 20 + 1, min($page * 20, 41)))->map(fn ($id) => (object) [
                'id' => $id, 'document_nr' => 'SOURCE-'.str_pad((string) $id, 4, '0', STR_PAD_LEFT),
                'attention_code' => $id === 1 ? 'unmatched_contact' : 'new_provider_code',
            ]), 41, 20, $page);
        });
    }

    public static function locales(): array
    {
        return [['de'], ['en']];
    }

    #[DataProvider('locales')]
    public function test_queue_action_is_native_confirmed_and_never_imports_during_render(string $locale): void
    {
        app()->setLocale($locale);
        $this->work->shouldNotReceive('request');
        $page = new BexioImportReconciliationFixture;
        $actions = (new \ReflectionMethod(BexioReconciliation::class, 'getHeaderActions'))->invoke($page);
        $this->assertCount(1, $actions);
        $this->assertSame('import', $actions[0]->getName());
        $this->assertSame(trans('bexio_invoice_import.import'), $actions[0]->getLabel());
        $this->assertTrue($actions[0]->isConfirmationRequired());
        Livewire::test(BexioImportReconciliationFixture::class)
            ->assertSee(trans('bexio_invoice_import.import'))
            ->assertSee(trans('bexio_invoice_import.attention'))
            ->assertSee(trans('bexio_invoice_import.codes.unmatched_contact'))
            ->assertSee(trans('bexio_invoice_import.review_required'))
            ->assertSee('SOURCE-0001')->assertSee('SOURCE-0020')->assertDontSee('SOURCE-0021');
        Http::assertNothingSent();
    }

    public function test_attention_uses_independent_twenty_row_pagination(): void
    {
        $this->work->shouldNotReceive('request');
        Livewire::test(BexioImportReconciliationFixture::class)
            ->call('setPage', 2, 'importPage')
            ->assertSet('paginators.importPage', 2)
            ->assertSee('SOURCE-0021')->assertSee('SOURCE-0040')->assertDontSee('SOURCE-0001')
            ->assertSeeHtml('wire:click="nextPage(&#039;importPage&#039;)"')
            ->call('nextPage', 'importPage')
            ->assertSet('paginators.importPage', 3)
            ->assertSee('SOURCE-0041')->assertDontSee('SOURCE-0021')
            ->call('previousPage', 'importPage')
            ->call('setPage', 2, 'page')
            ->assertSet('paginators.importPage', 2);
        $this->assertContains(2, $this->requestedPages);
        Http::assertNothingSent();
    }

    public function test_confirmation_submission_only_queues_and_sends_success(): void
    {
        $this->work->shouldReceive('request')->once()->withArgs(fn ($actor, $tenant) => $actor->id === 12 && $tenant->id === 42)->andReturn(731);
        Livewire::test(BexioImportReconciliationFixture::class)->callAction('import')
            ->assertNotified(trans('bexio_invoice_import.queued'));
        Http::assertNothingSent();
    }

    public function test_unavailable_import_hides_action_and_attention_and_rechecks_direct_calls(): void
    {
        $this->available = false;
        $this->work->shouldNotReceive('request');
        Livewire::test(BexioImportReconciliationFixture::class)
            ->assertDontSee(trans('bexio_invoice_import.import'))
            ->assertDontSee(trans('bexio_invoice_import.attention'))
            ->call('requestInvoiceImport')->assertForbidden();
        $this->assertSame([], $this->requestedPages);
    }

    #[DataProvider('locales')]
    public function test_original_source_rows_preserve_decimal_strings_and_escape_all_provider_content(string $locale): void
    {
        app()->setLocale($locale);
        $source = (object) ['document_nr' => '<img src=x onerror=alert(1)>SOURCE-7',
            'issued_on' => '2026-11-28', 'due_on' => '2026-12-28', 'total_cents' => 10810,
            'remaining_cents' => 10810, 'currency' => 'CHF', 'state' => '8', 'provider_owned' => true,
            'positions' => json_encode([
                ['id' => 71, 'type' => 'KbPositionCustom', 'text' => '<b>Original</b><script>alert(1)</script>',
                    'amount' => '2.000000', 'unit_price' => '50.000000', 'tax_id' => 17,
                    'tax_value' => '8.100000', 'discount_in_percent' => '0.000000',
                    'unknown_source_field' => ['exact_value' => '1.234567']],
                ['type' => 'KbPositionText', 'text' => '<a href="javascript:alert(1)">Note</a> & "quoted"'],
            ])];
        $html = view('clubunio.invoices.import-source', compact('source'))->render();
        $this->assertStringContainsString(trans('bexio_invoice_import.original_positions'), $html);
        foreach (['SOURCE-7', '2.000000', '50.000000', '8.100000', 'unknown_source_field', '1.234567', 'KbPositionText'] as $value) {
            $this->assertStringContainsString($value, $html);
        }
        $this->assertStringContainsString('&amp; &quot;quoted&quot;', $html);
        foreach (['<script', '<img', '<b>Original', 'javascript:', '<form', '<input', 'wire:click'] as $unsafe) {
            $this->assertStringNotContainsString($unsafe, $html);
        }
        $this->assertStringContainsString('CHF 108.10', $html);
        $this->assertStringNotContainsString('minor currency units', $html);
        $this->assertStringNotContainsString('kleinste Währungseinheit', $html);
        Http::assertNothingSent();
    }

    public function test_invalid_positions_fail_closed_without_inventing_local_lines(): void
    {
        foreach (['invalid-json', '{"unexpected":"shape"}', json_encode([17]), str_repeat(' ', 2097153)] as $positions) {
            $html = view('clubunio.invoices.import-source', ['source' => (object) ['positions' => $positions]])->render();
            $this->assertStringContainsString(trans('bexio_invoice_import.positions_unavailable'), $html);
            $this->assertStringNotContainsString('<tbody>', $html);
        }
    }

    public function test_imported_invoice_has_source_slideover_and_all_local_mutations_are_hidden(): void
    {
        $source = (object) ['provider_owned' => true, 'positions' => []];
        $this->work->shouldReceive('providerOwned')->once()->withArgs(fn ($actor, $tenant, $id) => $actor->id === 12 && $tenant->id === 42 && $id === 77)->andReturnTrue();
        $this->work->shouldReceive('source')->once()->withArgs(fn ($actor, $tenant, $id) => $actor->id === 12 && $tenant->id === 42 && $id === 77)->andReturn($source);
        $page = $this->invoicePage();
        $actions = collect((new \ReflectionMethod(ViewInvoice::class, 'getHeaderActions'))->invoke($page))->keyBy(fn ($action) => $action->getName());
        $this->assertTrue($actions['document']->isVisible());
        $this->assertTrue($actions['document']->isModalSlideOver());
        foreach (['exportErpNext', 'sendBexio', 'bexio_issue', 'bexio_cancel', 'createCredit', 'createRefund',
            'archive', 'restore', 'editHeader', 'release', 'cancel'] as $name) {
            $this->assertTrue($actions[$name]->isHidden(), $name);
        }
        Http::assertNothingSent();
    }

    public function test_source_opening_reauthorizes_instead_of_trusting_cached_visibility(): void
    {
        $this->work->shouldReceive('source')->once()->andReturn((object) ['provider_owned' => true]);
        $this->work->shouldReceive('source')->once()->andReturnUsing(fn () => abort(403));
        $actions = collect((new \ReflectionMethod(ViewInvoice::class, 'getHeaderActions'))->invoke($this->invoicePage()));
        $action = $actions->first(fn ($action) => $action->getName() === 'document');
        $this->assertTrue($action->isVisible());
        $this->expectException(HttpException::class);
        $action->getModalContent();
    }

    public function test_owned_invoice_blocks_mutations_independently_of_source_download_denial(): void
    {
        $this->work->shouldReceive('providerOwned')->once()->andReturnTrue();
        $this->work->shouldReceive('source')->once()->andReturnUsing(fn () => abort(403));
        $actions = collect((new \ReflectionMethod(ViewInvoice::class, 'getHeaderActions'))->invoke($this->invoicePage()))->keyBy(fn ($action) => $action->getName());
        $this->assertTrue($actions['document']->isHidden());
        $this->assertTrue($actions['createRefund']->isHidden());
        $this->assertTrue($actions['editHeader']->isHidden());
    }

    public function test_owned_attention_invoice_blocks_all_mutations_even_without_source(): void
    {
        $this->work->shouldReceive('providerOwned')->once()->andReturnTrue();
        $this->work->shouldReceive('source')->once()->andReturnNull();
        $page = $this->invoicePage();
        // Attention metadata remains owned, but the source contract returns null.
        $actions = collect((new \ReflectionMethod(ViewInvoice::class, 'getHeaderActions'))->invoke($page))->keyBy(fn ($action) => $action->getName());
        $this->assertTrue($actions['document']->isHidden());
        foreach (['exportErpNext', 'sendBexio', 'bexio_issue', 'bexio_cancel', 'createCredit', 'createRefund',
            'archive', 'restore', 'editHeader', 'release', 'cancel'] as $name) {
            $this->assertTrue($actions[$name]->isHidden(), $name);
        }
    }

    public function test_native_editing_does_not_require_source_download_permission(): void
    {
        $this->work->shouldReceive('providerOwned')->once()->andReturnFalse();
        $this->work->shouldReceive('source')->once()->andReturnUsing(fn () => abort(403));
        $this->mock(InvoiceWorkflowService::class)->shouldReceive('editable')->andReturnTrue();
        $actions = collect((new \ReflectionMethod(ViewInvoice::class, 'getHeaderActions'))->invoke($this->invoicePage()))->keyBy(fn ($action) => $action->getName());
        $this->assertTrue($actions['document']->isHidden());
        $this->assertTrue($actions['editHeader']->isVisible());
        $this->assertTrue($actions['release']->isVisible());
    }

    public function test_mutation_visibility_never_calls_source_to_determine_ownership(): void
    {
        $this->work->shouldReceive('providerOwned')->once()->andReturnFalse();
        $this->work->shouldNotReceive('source');
        $this->mock(InvoiceWorkflowService::class)->shouldReceive('editable')->andReturnTrue();
        $actions = collect((new \ReflectionMethod(ViewInvoice::class, 'getHeaderActions'))->invoke($this->invoicePage()))->keyBy(fn ($action) => $action->getName());
        $this->assertTrue($actions['editHeader']->isVisible());
    }

    public function test_archived_native_invoice_keeps_restore_without_requesting_an_active_source(): void
    {
        $this->work->shouldReceive('providerOwned')->once()->andReturnFalse();
        $this->work->shouldNotReceive('source');
        $page = $this->invoicePage();
        $page->record->forceFill(['active' => false, 'bexio_invoice_id' => null, 'legacy_id' => null]);
        $page->record->setRelation('workflowStatus', (new \App\ClubUnio\Models\InvoiceWorkflowStatus)->forceFill(['code' => 'cancelled']));
        $actions = collect((new \ReflectionMethod(ViewInvoice::class, 'getHeaderActions'))->invoke($page))->keyBy(fn ($action) => $action->getName());
        $this->assertTrue($actions['document']->isHidden());
        $this->assertTrue($actions['restore']->isVisible());
    }

    public static function amounts(): array
    {
        return [[10810, 'CHF 108.10'], ['5', 'CHF 0.05'], [0, 'CHF 0.00'], [-5, 'CHF -0.05'],
            ['900719925474099301', 'CHF 9007199254740993.01']];
    }

    #[DataProvider('amounts')]
    public function test_source_header_formats_exact_cents_without_float_rounding(int|string $cents, string $expected): void
    {
        $html = view('clubunio.invoices.import-source', ['source' => (object) [
            'currency' => 'CHF', 'total_cents' => $cents, 'remaining_cents' => $cents, 'positions' => [],
        ]])->render();
        $this->assertSame(2, substr_count($html, $expected));
    }

    public function test_source_header_never_guesses_currency_or_formats_invalid_amounts(): void
    {
        foreach ([[null, 10810], ['EUR', 10810], ['CHF', '108.10'], ['CHF', 108.1], ['CHF', null]] as [$currency, $cents]) {
            $html = view('clubunio.invoices.import-source', ['source' => (object) [
                'currency' => $currency, 'total_cents' => $cents, 'remaining_cents' => $cents, 'positions' => [],
            ]])->render();
            $this->assertStringNotContainsString('CHF 108.10', $html);
            $this->assertStringNotContainsString('10810', $html);
            $this->assertStringContainsString(trans('bexio_invoice_import.not_available'), $html);
        }
    }

    public function test_local_invoice_does_not_offer_provider_source(): void
    {
        $this->work->shouldReceive('source')->once()->andReturnNull();
        $actions = collect((new \ReflectionMethod(ViewInvoice::class, 'getHeaderActions'))->invoke($this->invoicePage()));
        $this->assertTrue($actions->first(fn ($action) => $action->getName() === 'document')->isHidden());
    }

    public function test_changed_blade_templates_compile_and_new_translations_have_matching_placeholders(): void
    {
        foreach (['clubunio/bexio-reconciliation', 'clubunio/invoices/import-source'] as $view) {
            $compiled = Blade::compileString(file_get_contents(resource_path('views/'.$view.'.blade.php')));
            $this->assertStringNotContainsString('{!!', $compiled);
            $this->assertNotEmpty($compiled);
        }
        $de = Arr::dot(require lang_path('de/bexio_invoice_import.php'));
        $en = Arr::dot(require lang_path('en/bexio_invoice_import.php'));
        $this->assertSame(array_keys($de), array_keys($en));
        foreach ($de as $key => $value) {
            preg_match_all('/:[a-z_]+/', $value, $dePlaceholders);
            preg_match_all('/:[a-z_]+/', $en[$key], $enPlaceholders);
            $this->assertSame($dePlaceholders[0], $enPlaceholders[0], $key);
        }
    }

    private function invoicePage(): ViewInvoice
    {
        $page = new ViewInvoice;
        $page->record = (new Invoice)->forceFill(['id' => 77, 'tenant_id' => 42, 'active' => true, 'bexio_invoice_id' => '71']);

        return $page;
    }
}

class BexioImportReconciliationFixture extends BexioReconciliation
{
    public static function canAccess(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return parent::table($table)->query(null)->filters([])
            ->records(fn (int $page, int $recordsPerPage) => new LengthAwarePaginator([], 0, $recordsPerPage, $page));
    }

    protected function getViewData(): array
    {
        return ['sandbox' => false, 'enabled' => true, 'documentTypes' => [], 'checks' => collect(),
            'importAttention' => $this->importAttention()];
    }
}
