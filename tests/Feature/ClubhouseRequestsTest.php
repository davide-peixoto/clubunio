<?php

namespace Tests\Feature;

use App\ClubUnio\Events\ClubhouseRequestChanged;
use App\ClubUnio\Services\{ClubhouseHours, ClubhouseRequestService, ClubhouseReservationAccess, ClubhouseReservationService};
use Illuminate\Support\Facades\{Date, DB, Event};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\ClubhouseRequestsFixture;
use Tests\TestCase;

class ClubhouseRequestsTest extends TestCase
{
    use ClubhouseRequestsFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requestsFixture();
        Event::fake([ClubhouseRequestChanged::class]);
    }

    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    private function denied(callable $operation, int $code): void
    {
        try {
            $operation();
            $this->fail('Operation unexpectedly succeeded');
        } catch (HttpException $e) {
            $this->assertSame($code, $e->getStatusCode());
        }
    }

    private function invalid(callable $operation, string $field): void
    {
        try {
            $operation();
            $this->fail('Invalid operation unexpectedly succeeded');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    public function test_members_only_read_create_reply_and_cancel_their_own_requests(): void
    {
        $service = app(ClubhouseRequestService::class);
        $record = $this->createRequestRecord();
        $this->assertSame('submitted', $record['status']);
        $this->assertSame(['reply', 'cancel'], $record['allowed_operations']);
        $this->assertCount(0, $service->listing($this->trainer, $this->club)['items']);
        $this->denied(fn () => $service->listing($this->reader, $this->club, ['scope' => 'all']), 403);
        $this->denied(fn () => $service->action($this->reader, $this->club, $record['id'], 'confirm', ['revision' => 1]), 403);
        $cancel = $service->action($this->reader, $this->club, $record['id'], 'cancel', ['revision' => 1]);
        $this->assertSame('cancelled', $cancel['status']);
        $this->assertSame([], $cancel['allowed_operations']);
        $this->assertCount(2, $cancel['history']);
    }

    public function test_idempotency_canonicalizes_time_and_rejects_different_payload_or_actor(): void
    {
        $service = app(ClubhouseRequestService::class);
        $input = $this->requestInput();
        $record = $service->create($this->reader, $this->club, $input);
        $replay = $service->create($this->reader, $this->club, array_replace($input, ['starts_at' => '2026-11-26T17:00:00Z']));
        $this->assertSame($record['id'], $replay['id']);
        $this->assertSame(1, $service->query($this->club)->count());
        $this->denied(fn () => $service->create($this->reader, $this->club, array_replace($input, ['subject' => 'Different'])), 409);
        $this->denied(fn () => $service->create($this->trainer, $this->club, $input), 409);
    }

    public function test_inquiry_with_no_resource_and_no_dates_can_be_confirmed_without_occupancy(): void
    {
        $service = app(ClubhouseRequestService::class);
        $record = $this->createRequestRecord(['kind' => 'inquiry', 'resource_id' => null, 'starts_at' => null, 'ends_at' => null]);
        $this->assertNull($record['resource_id']);
        $this->assertNull($record['starts_at']);
        $this->assertNull($record['conflicts']);
        $confirmed = $service->action($this->admin, $this->club, $record['id'], 'confirm', ['revision' => 1]);
        $this->assertSame('confirmed', $confirmed['status']);
        $this->assertCount(0, $service->calendar($this->reader, $this->club, '2026-11-26', '2026-11-26')[0]['items']);
        $this->invalid(fn () => $this->createRequestRecord(['kind' => 'inquiry', 'starts_at' => null]), 'starts_at');
        $this->invalid(fn () => $this->createRequestRecord(['resource_id' => null]), 'resource_id');
    }

    public function test_only_confirmed_reservations_consume_capacity_and_cancellation_releases_it(): void
    {
        $service = app(ClubhouseRequestService::class);
        $a = $this->createRequestRecord();
        $b = $this->createRequestRecord();
        $this->assertTrue($b['conflicts']['capacity_available']);
        $a = $service->action($this->admin, $this->club, $a['id'], 'confirm', ['revision' => 1]);
        $this->invalid(fn () => $service->action($this->admin, $this->club, $b['id'], 'confirm', ['revision' => 1]), 'people');
        $this->assertSame(1, $service->query($this->club)->where('status', 'confirmed')->count());
        $service->action($this->reader, $this->club, $a['id'], 'cancel', ['revision' => 2]);
        $this->assertSame('confirmed', $service->action($this->admin, $this->club, $b['id'], 'confirm', ['revision' => 1])['status']);
    }

    public function test_capacity_uses_peak_not_sum_and_half_open_endpoints(): void
    {
        $service = app(ClubhouseRequestService::class);
        foreach ([['18:00', '19:00'], ['19:00', '20:00']] as [$start, $end]) {
            $record = $this->createRequestRecord(['people' => 5, 'starts_at' => '2026-11-26T'.$start.':00+01:00', 'ends_at' => '2026-11-26T'.$end.':00+01:00']);
            $service->action($this->admin, $this->club, $record['id'], 'confirm', ['revision' => 1]);
        }
        $record = $this->createRequestRecord(['people' => 5]);
        $this->assertTrue($record['conflicts']['capacity_available']);
        $this->assertSame('confirmed', $service->action($this->admin, $this->club, $record['id'], 'confirm', ['revision' => 1])['status']);
    }

    public function test_exclusive_resource_never_allows_parallel_confirmations_even_with_capacity(): void
    {
        DB::connection('clubunio')->table('clubora.clubhouse_reservation_resources')->update(['exclusive' => true]);
        $service = app(ClubhouseRequestService::class);
        $a = $this->createRequestRecord(['people' => 1]);
        $b = $this->createRequestRecord(['people' => 1]);
        $service->action($this->admin, $this->club, $a['id'], 'confirm', ['revision' => 1]);
        $this->invalid(fn () => $service->action($this->admin, $this->club, $b['id'], 'confirm', ['revision' => 1]), 'people');
    }

    public function test_ownership_revisions_claim_and_conversation_are_audited(): void
    {
        $service = app(ClubhouseRequestService::class);
        $record = $this->createRequestRecord();
        $record = $service->action($this->admin, $this->club, $record['id'], 'claim', ['revision' => 1]);
        $this->assertSame(1, $record['assigned_account_id']);
        $this->assertSame('processing', $record['status']);
        $this->denied(fn () => $service->action($this->admin, $this->club, $record['id'], 'confirm', ['revision' => 1]), 409);
        $record = $service->action($this->admin, $this->club, $record['id'], 'request_information', ['revision' => 2, 'reply' => 'Please clarify']);
        $this->assertSame('needs_information', $record['status']);
        $record = $service->action($this->reader, $this->club, $record['id'], 'reply', ['revision' => 3, 'reply' => '<script>text</script>']);
        $this->assertSame('submitted', $record['status']);
        $this->assertSame('<script>text</script>', $record['history'][3]['reply']);
        Event::assertDispatchedTimes(ClubhouseRequestChanged::class, 4);
    }

    public function test_openings_closures_blocks_and_explicit_special_approval_are_enforced(): void
    {
        $service = app(ClubhouseRequestService::class);
        $planner = app(ClubhouseReservationService::class);
        app(ClubhouseHours::class)->saveException($this->admin, $this->club, ['date' => '2026-11-26', 'closed' => true, 'intervals' => [], 'revision' => 0]);
        $this->invalid(fn () => $this->createRequestRecord(), 'starts_at');
        $planner->saveSettings($this->admin, $this->club, ['revision' => 0, 'requests_public_enabled' => false, 'allow_special_opening_requests' => true, 'max_people' => 500, 'max_duration_hours' => 24, 'horizon_days' => 365]);
        $record = $this->createRequestRecord(['special_opening_requested' => true]);
        $this->invalid(fn () => $service->action($this->admin, $this->club, $record['id'], 'confirm', ['revision' => 1]), 'approve_special_opening');
        $planner->saveBlock($this->admin, $this->club, null, ['revision' => 0, 'resource_id' => $this->resourceId, 'starts_at' => '2026-11-26T18:00:00+01:00', 'ends_at' => '2026-11-26T19:00:00+01:00', 'reason' => 'Synthetic block', 'active' => true]);
        $this->invalid(fn () => $service->action($this->admin, $this->club, $record['id'], 'confirm', ['revision' => 1, 'approve_special_opening' => true, 'special_opening_reason' => 'Explicit approval']), 'resource_id');
        DB::connection('clubunio')->table('clubora.clubhouse_reservation_blocks')->update(['active' => false]);
        $record = $service->action($this->admin, $this->club, $record['id'], 'confirm', ['revision' => 1, 'approve_special_opening' => true, 'special_opening_reason' => 'Explicit approval']);
        $this->assertTrue($record['special_opening_approved']);
    }

    public function test_request_grants_are_fresh_and_do_not_expose_old_menu_management(): void
    {
        $db = DB::connection('clubunio');
        $db->table('clubora.clubhouse_grants')->insert(['tenant_id' => 71, 'account_id' => 2, 'active' => true, 'requests_write' => true, 'requests_approve' => false]);
        $access = app(ClubhouseReservationAccess::class);
        $caps = $access->capabilities($this->trainer, $this->club);
        $this->assertSame(['request_create' => true, 'request_manage' => true, 'request_approve' => false], $caps);
        $this->assertFalse(app(\App\ClubUnio\Services\ClubhouseAccess::class)->allows($this->trainer, $this->club, 'view'));
        $record = $this->createRequestRecord();
        $service = app(ClubhouseRequestService::class);
        $service->action($this->trainer, $this->club, $record['id'], 'claim', ['revision' => 1]);
        $db->table('clubora.clubhouse_grants')->update(['active' => false]);
        $this->assertFalse($access->capabilities($this->trainer, $this->club)['request_manage']);
        $this->expectException(\Illuminate\Database\RecordNotFoundException::class);
        $service->show($this->trainer, $this->club, $record['id']);
    }

    public function test_public_create_requires_both_flags_and_never_returns_details_or_grants(): void
    {
        $service = app(ClubhouseRequestService::class);
        $input = $this->requestInput(['kind' => 'inquiry', 'resource_id' => null, 'starts_at' => null, 'ends_at' => null]);
        $this->denied(fn () => $service->createPublic($this->club, $input), 404);
        app(ClubhouseReservationService::class)->saveSettings($this->admin, $this->club, ['revision' => 0, 'requests_public_enabled' => true, 'allow_special_opening_requests' => false, 'max_people' => 500, 'max_duration_hours' => 24, 'horizon_days' => 365]);
        $this->assertFalse($service->publicAllowed($this->club));
        DB::connection('clubunio')->table('clubora.clubhouse_settings')->update(['public_enabled' => true]);
        $receipt = $service->createPublic($this->club, $input);
        $this->assertSame(['id', 'request_key', 'status', 'revision'], array_keys($receipt));
        $this->assertSame($receipt, $service->createPublic($this->club, $input));
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.clubhouse_grants')->count());
        $this->assertNull(DB::connection('clubunio')->table('clubora.clubhouse_request_events')->where('request_id', $receipt['id'])->value('actor_id'));
        $this->assertArrayNotHasKey('items', $service->publicResources($this->club));
        DB::connection('clubunio')->table('clubora.clubhouse_settings')->update(['public_enabled' => false]);
        $this->denied(fn () => $service->createPublic($this->club, $input), 404);
    }

    public function test_tenant_isolation_inactive_accounts_and_simulation_never_allow_writes(): void
    {
        $this->denied(fn () => app(ClubhouseRequestService::class)->create($this->reader, $this->otherClub, $this->requestInput()), 403);
        DB::connection('clubunio')->table('clubora.accounts')->where('id', 3)->update(['active' => false]);
        $this->denied(fn () => $this->createRequestRecord(), 403);
        DB::connection('clubunio')->table('clubora.accounts')->where('id', 3)->update(['active' => true]);
        request()->attributes->set('clubunio_impersonation', (object) ['tenant_id' => 71, 'target_id' => 3]);
        $this->denied(fn () => $this->createRequestRecord(), 403);
    }

    public function test_gets_do_not_seed_statuses_and_translation_fallback_is_explicit(): void
    {
        $planner = app(ClubhouseReservationService::class);
        app()->setLocale('en');
        $data = $planner->resources($this->reader, $this->club);
        $this->assertTrue($data['resources'][0]['translation_fallback']);
        $this->assertSame([], $data['statuses']);
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.clubhouse_request_statuses')->count());
        $this->createRequestRecord();
        $statuses = $planner->resources($this->reader, $this->club)['statuses'];
        $this->assertSame(['submitted' => 'info', 'processing' => 'primary', 'needs_information' => 'warning',
            'confirmed' => 'success', 'rejected' => 'danger', 'cancelled' => 'gray'], array_column($statuses, 'color', 'code'));
        DB::connection('clubunio')->table('clubora.clubhouse_request_statuses')->where('code', 'submitted')->update(['color' => 'warning']);
        $this->assertSame('warning', $planner->resources($this->reader, $this->club)['statuses'][0]['color']);
    }

    public function test_list_and_calendar_query_counts_do_not_grow_with_record_count(): void
    {
        $service = app(ClubhouseRequestService::class);
        $record = $this->createRequestRecord();
        $db = DB::connection('clubunio');
        $db->enableQueryLog();
        $db->flushQueryLog();
        $service->listing($this->reader, $this->club);
        $single = count($db->getQueryLog());
        $values = (array) $service->query($this->club)->where('id', $record['id'])->first();
        unset($values['id']);
        for ($i = 0; $i < 30; $i++) {
            $service->query($this->club)->insert(array_replace($values, ['request_key' => (string) \Illuminate\Support\Str::uuid()]));
        }
        $db->flushQueryLog();
        $listing = $service->listing($this->reader, $this->club);
        $this->assertLessThanOrEqual($single + 1, count($db->getQueryLog()));
        $this->assertCount(25, $listing['items']);
        $this->assertTrue($listing['pagination']['has_more']);
        $db->flushQueryLog();
        $calendar = $service->calendar($this->reader, $this->club, '2026-11-26', '2026-11-26');
        $this->assertLessThanOrEqual($single + 2, count($db->getQueryLog()));
        $this->assertCount(31, $calendar[0]['items']);
        $db->disableQueryLog();
    }

    public function test_mobile_read_envelopes_and_nullable_inquiry_contract(): void
    {
        $record = $this->createRequestRecord(['kind' => 'inquiry', 'resource_id' => null, 'starts_at' => null, 'ends_at' => null]);
        $request = \Illuminate\Http\Request::create('/clubhouse/requests');
        $request->attributes->set('mobile.actor', $this->reader);
        $request->attributes->set('mobile.tenant', $this->club);
        $route = new \Illuminate\Routing\Route('GET', 'clubhouse/requests/{request}', fn () => null);
        $route->bind(\Illuminate\Http\Request::create('/clubhouse/requests/'.$record['id']));
        $request->setRouteResolver(fn () => $route);
        $controller = new \App\ClubUnio\Mobile\MobileClubhouseRequestsController;
        $data = $controller->index($request)->getData(true)['data'];
        $this->assertSame(['has_more' => false, 'page' => 1], $data['pagination']);
        $this->assertCount(1, $data['items']);
        $detail = $controller->show($request)->getData(true)['data'];
        $this->assertNull($detail['starts_at']);
        $this->assertNull($detail['resource_id']);
        $this->assertSame(['reply', 'cancel'], $detail['allowed_operations']);
        $this->assertArrayHasKey('history', $detail);
        $resources = $controller->resources($request)->getData(true)['data'];
        $this->assertSame(['request_create' => true, 'request_manage' => false, 'request_approve' => false], $resources['capabilities']);
    }
}
