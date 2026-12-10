<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Registration, RegistrationProcess, RegistrationStatus, Tenant};
use App\ClubUnio\Resources\RegistrationResource;
use App\ClubUnio\Resources\RegistrationResource\Pages\ListRegistrations;
use App\ClubUnio\Services\RegistrationProcessService;
use Filament\Actions\{Action, ActionGroup};
use Filament\Facades\Filament;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Illuminate\Support\Facades\{DB, Http, Mail, Queue};
use Tests\TestCase;

class RegistrationListActionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'clubunio', 'database.connections.clubunio' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        DB::purge('clubunio');
        DB::connection('clubunio')->statement("ATTACH DATABASE ':memory:' AS clubora");
        Filament::setCurrentPanel(Filament::getPanel('clubunio'));
        Filament::setTenant((new Tenant)->forceFill(['id' => 1, 'slug' => 'synthetic', 'name' => 'Synthetic']), isQuiet: true);
        Http::preventStrayRequests();
        Mail::fake();
        Queue::fake();
    }

    protected function tearDown(): void
    {
        Http::assertNothingSent();
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        Queue::assertNothingPushed();
        DB::purge('clubunio');
        parent::tearDown();
    }

    public function test_only_primary_action_and_more_menu_remain_in_each_row(): void
    {
        $table = RegistrationResource::table(Table::make(new ListRegistrations));
        $actions = $table->getRecordActions();
        $this->assertCount(2, $actions);
        $this->assertSame('admissionOverview', $actions[0]->getName());
        $this->assertInstanceOf(ActionGroup::class, $actions[1]);
        $flat = $actions[1]->getFlatActions();
        foreach (['view', 'applicant', 'review', 'duplicates', 'applicantAccess', 'approveApplicantAccess',
            'linkApplicantAccount', 'revokeApplicantAccess', 'documents', 'upload', 'removeDocument',
            'messages', 'testMail', 'admission_start', 'admission_accept', 'admission_reject', 'admission_license'] as $name) {
            $this->assertArrayHasKey($name, $flat);
        }
        foreach (['removeDocument', 'revokeApplicantAccess', 'admission_reject', 'admission_withdraw'] as $name) {
            $this->assertSame('danger', $flat[$name]->getColor());
            $this->assertTrue($flat[$name]->isConfirmationRequired());
        }
        $this->assertSame(Action::GROUPED_VIEW, $flat['applicant']->getView());
        $this->assertSame(FiltersLayout::AboveContent, $table->getFiltersLayout());
        $this->assertCount(3, $table->getHeaderActions());
        $this->assertInstanceOf(ActionGroup::class, $table->getHeaderActions()[0]);
        $this->assertSame(['admissionPolicy', 'admissionContributionPolicy'], array_keys($table->getHeaderActions()[0]->getFlatActions()));
    }

    public function test_primary_label_distinguishes_closed_and_open_records_in_both_languages(): void
    {
        foreach (['de', 'en'] as $language) {
            app()->setLocale($language);
            foreach ([false, true] as $closed) {
                $record = (new Registration)->forceFill(['id' => 1, 'tenant_id' => 1]);
                $record->setRelation('process', (new RegistrationProcess)->forceFill(['stage' => $closed ? 'accepted' : 'sport_review']));
                $record->setRelation('status', (new RegistrationStatus)->forceFill(['workflow_key' => $closed ? 'accepted' : 'review']));
                $primary = RegistrationResource::table(Table::make(new ListRegistrations))->getRecordActions()[0]->record($record);
                $this->assertSame(trans('registration_ui.'.($closed ? 'view_process' : 'edit_process')), $primary->getLabel());
            }
        }
    }

    public function test_name_clicks_mount_the_existing_view_action(): void
    {
        $record = (new Registration)->forceFill(['id' => 7, 'tenant_id' => 1]);
        $table = RegistrationResource::table(Table::make(new ListRegistrations));
        $page = \Mockery::mock(ListRegistrations::class)->makePartial();
        $page->shouldReceive('mountTableAction')->twice()->with('view', 7);
        foreach (['first_name', 'last_name'] as $column) {
            $callback = $table->getColumn($column)->getAction();
            $this->assertInstanceOf(\Closure::class, $callback);
            $callback($record, $page);
        }
    }

    public function test_details_without_a_bound_row_does_not_authorize_a_missing_record(): void
    {
        $actions = RegistrationResource::table(Table::make(new ListRegistrations))->getFlatRecordActions();
        $this->assertTrue($actions['view']->isHiddenInGroup());
        $this->assertSame(__('Anmeldedaten bearbeiten'), $actions['applicant']->getModalHeading());
    }

    public function test_group_and_action_visibility_guards_are_preserved_after_regrouping(): void
    {
        foreach ([false, true] as $allowed) {
            $step = Action::make('admission_assign')->visible(true);
            $reject = Action::make('admission_reject')->visible(true);
            $access = Action::make('applicantAccess')->visible(false);
            $group = ActionGroup::make([$step, $reject])->visible(fn () => $allowed);
            $organize = new \ReflectionMethod(RegistrationResource::class, 'organizeRecordActions');
            $menu = $organize->invoke(null, [$group, $access])[0];
            $flat = $menu->getFlatActions();
            $this->assertSame($allowed, $flat['admission_assign']->isVisible());
            $this->assertSame($allowed, $flat['admission_reject']->isVisible());
            $this->assertFalse($flat['applicantAccess']->isVisible());
        }
    }

    public function test_process_filters_do_not_query_uninstalled_workflow_tables(): void
    {
        $this->mock(RegistrationProcessService::class)->shouldReceive('installed')->andReturn(false);
        $this->assertSame([], RegistrationResource::processFilterOptions('stage'));
        $this->assertSame([], RegistrationResource::processFilterOptions('license'));
    }

    public function test_process_filter_counts_are_tenant_scoped_and_include_in_use_inactive_lookups(): void
    {
        $this->mock(RegistrationProcessService::class)->shouldReceive('installed')->andReturn(true);
        $db = DB::connection('clubunio');
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.registrations (id integer PRIMARY KEY, tenant_id integer);
CREATE TABLE clubora.registration_processes (id integer PRIMARY KEY, registration_id integer, tenant_id integer, stage text, license_state text);
CREATE TABLE clubora.registration_process_options (tenant_id integer, category text, code text, name_de text, name_en text, sort_order integer, active boolean);
INSERT INTO clubora.registrations VALUES (1, 1), (2, 1), (3, 2);
INSERT INTO clubora.registration_processes VALUES (1, 1, 1, 'recommended', 'needs_info'), (2, 2, 1, 'withdrawn', 'not_started'), (3, 3, 2, 'recommended', 'needs_info'), (4, 3, 1, 'recommended', 'needs_info');
INSERT INTO clubora.registration_process_options VALUES
(1, 'stage', 'recommended', 'Zusage', 'Recommended', 1, 1),
(1, 'stage', 'withdrawn', 'Zurueckgezogen', 'Withdrawn', 2, 0),
(1, 'stage', 'pool', 'Warteliste', 'Waitlist', 3, 1),
(1, 'stage', 'unused', 'Alt', 'Old', 4, 0),
(1, 'license', 'needs_info', 'Unterlagen fehlen', 'Missing documents', 1, 1),
(2, 'stage', 'foreign', 'Fremd', 'Foreign', 1, 1);
SQL);
        app()->setLocale('de');
        $this->assertSame(['recommended' => 'Zusage (1)', 'withdrawn' => 'Zurueckgezogen (1)', 'pool' => 'Warteliste (0)'], RegistrationResource::processFilterOptions('stage'));
        app()->setLocale('en');
        $this->assertSame(['recommended' => 'Recommended (1)', 'withdrawn' => 'Withdrawn (1)', 'pool' => 'Waitlist (0)'], RegistrationResource::processFilterOptions('stage'));
        $this->assertSame(['needs_info' => 'Missing documents (1)'], RegistrationResource::processFilterOptions('license'));
    }
}
