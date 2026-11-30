<?php

namespace Tests\Feature;

use App\ClubUnio\Http\ClubhousePublicRequestController;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\{ClubhouseRequestService, ClubhouseReservationService, TenantDomainService};
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ClubhousePublicRequestBoundaryTest extends TestCase
{
    private function tenant(int $id): Tenant
    {
        $tenant = new Tenant;
        $tenant->forceFill(['id' => $id, 'slug' => 'synthetic-'.$id, 'default_locale' => 'de']);
        return $tenant;
    }

    public function test_another_club_domain_cannot_open_the_public_form(): void
    {
        $this->mock(TenantDomainService::class)->shouldReceive('resolve')->once()->andReturn($this->tenant(72));
        $this->mock(ClubhouseReservationService::class)->shouldNotReceive('publicAllowed');
        $this->expectException(HttpException::class);
        try {
            (new ClubhousePublicRequestController)->form(Request::create('/'), $this->tenant(71));
        } catch (HttpException $error) {
            $this->assertSame(404, $error->getStatusCode());
            throw $error;
        }
    }

    public function test_public_opt_in_is_required_even_on_the_canonical_host(): void
    {
        $this->mock(TenantDomainService::class)->shouldReceive('resolve')->once()->andReturn(null);
        $this->mock(ClubhouseReservationService::class)->shouldReceive('publicAllowed')->once()->andReturn(false);
        $this->expectException(HttpException::class);
        (new ClubhousePublicRequestController)->form(Request::create('/'), $this->tenant(71));
    }

    public function test_daylight_saving_gaps_and_duplicate_hours_are_rejected(): void
    {
        foreach (['2026-03-29T02:30', '2026-10-25T02:30'] as $time) {
            try {
                (new ClubhousePublicRequestController)->localInstant($time, 'Europe/Zurich');
                $this->fail('Ambiguous or missing wall clock time accepted');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('starts_at', $error->errors());
            }
        }
    }

    public function test_confirmation_cannot_be_read_without_a_same_tenant_session_receipt(): void
    {
        $this->mock(TenantDomainService::class)->shouldReceive('resolve')->once()->andReturn(null);
        $this->mock(ClubhouseReservationService::class)->shouldReceive('publicAllowed')->once()->andReturn(true);
        $request = Request::create('/');
        $request->setLaravelSession(app('session')->driver());
        $request->session()->put('clubhouse.public_completed', ['tenant' => 72, 'id' => 1]);
        $this->mock(ClubhouseRequestService::class)->shouldNotReceive('createPublic');
        $this->expectException(HttpException::class);
        (new ClubhousePublicRequestController)->thanks($request, $this->tenant(71));
    }
}
