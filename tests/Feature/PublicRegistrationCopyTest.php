<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\TenantDomainService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PublicRegistrationCopyTest extends TestCase
{
    public static function onboardingStates(): array
    {
        return [
            'disabled' => [false, [1], false],
            'enabled for this club' => [true, [1], true],
            'enabled for another club' => [true, [2], false],
        ];
    }

    #[DataProvider('onboardingStates')]
    public function test_membership_application_copy_is_rendered_in_both_languages(bool $enabled, array $tenantIds, bool $showsHelp): void
    {
        config(['clubunio-registration-onboarding.enabled' => $enabled,
            'clubunio-registration-onboarding.tenant_ids' => $tenantIds]);
        $this->mock(TenantDomainService::class)->shouldReceive('brand')->andReturnNull();
        $data = [
            'tenant' => (new Tenant)->forceFill(['id' => 1, 'slug' => 'synthetic', 'name' => 'Synthetic Club']),
            'form' => ['id' => 'synthetic'],
            'errors' => new \Illuminate\Support\ViewErrorBag,
            'choices' => array_fill_keys(['gender_id', 'nationality_id', 'country_id', 'billing_recipient_id'], []),
        ];
        foreach ([
            'de' => ['Mitgliedsantrag absenden', 'zur Bearbeitung meines Mitgliedsantrags', 'Mitgliedsantrag eingegangen',
                'Bitte verwende erfundene Angaben und Testdokumente.', 'Das Formular ersetzt keine offizielle Anmeldung beim Verein.'],
            'en' => ['Submit membership application', 'to process my membership application', 'Membership application received',
                'Please use fictitious details and test documents.', 'This form does not replace the club’s official application process.'],
        ] as $locale => [$submit, $consent, $received, $testNotice, $officialNotice]) {
            app()->setLocale($locale);
            session()->forget('submitted');
            $form = $this->view('clubunio.public.registration', $data);
            $form->assertSee($submit)->assertSee($consent)->assertDontSee('Testanmeldung');
            $form->assertSee($testNotice)->assertSee($officialNotice)->assertDontSee('Testumgebung: Diese Anmeldung');
            $form->assertSee('name="consent" value="1" required', false);
            $form->assertDontSee(trans('registration_onboarding.received_help'));
            session()->put('submitted', true);
            $confirmation = $this->view('clubunio.public.registration', $data)->assertSee($received);
            if ($showsHelp) {
                $confirmation->assertSee(trans('registration_onboarding.received_help'));
            } else {
                $confirmation->assertDontSee(trans('registration_onboarding.received_help'));
            }
        }
    }
}
