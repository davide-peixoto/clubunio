<?php

namespace Tests\Unit;

use App\ClubUnio\Models\BillingRecipient;
use App\ClubUnio\Models\Country;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\Setting;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioConnectionService;
use App\ClubUnio\Services\BexioContactClient;
use App\ClubUnio\Services\BexioContactPayload;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BexioContactPayloadTest extends TestCase
{
    private Tenant $tenant;

    private Member $member;

    private BexioContactPayload $payload;

    protected function setUp(): void
    {
        parent::setUp();
        // Replace only this test application's connection; never access a real DB.
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('clubunio');
        DB::connection('clubunio')->statement("ATTACH DATABASE ':memory:' AS clubora");
        DB::connection('clubunio')->getSchemaBuilder()->create('clubora.tenant_settings', function (Blueprint $table) {
            $table->id();
            $table->integer('tenant_id');
            $table->string('area');
            $table->string('key');
            $table->boolean('enabled');
            $table->text('encrypted_value');
            $table->timestamps();
        });
        $this->tenant = (new Tenant)->forceFill(['id' => 17]);
        $this->member = (new Member)->forceFill([
            'id' => 9999, 'tenant_id' => 17, 'legacy_id' => 42, 'member_number' => '84',
            'first_name' => 'Synthetic', 'last_name' => 'Member', 'company' => '',
            'street' => 'Fixture Street', 'house_number' => '7a', 'postal_code' => '1234', 'city' => 'Fixture City',
            'email' => 'member@example.invalid', 'mother_email' => 'mother@example.invalid',
            'father_email' => 'father@example.invalid', 'mother_name' => 'DO-NOT-EXPORT-MOTHER',
            'father_name' => 'DO-NOT-EXPORT-FATHER', 'phone_private' => '111', 'phone_business' => '222',
            'mobile' => '333', 'website' => 'https://example.invalid', 'country_id' => 7,
            'nationality_id' => 900, 'pass_number' => 'DO-NOT-EXPORT-PASS', 'iban' => 'DO-NOT-EXPORT-IBAN',
            'legacy_photo' => 'DO-NOT-EXPORT-PHOTO',
        ]);
        $this->member->setRelation('billingRecipient', (new BillingRecipient)->forceFill([
            'id' => 3, 'tenant_id' => 17, 'active' => true, 'email_field' => 'email',
        ]));
        $this->member->setRelation('country', (new Country)->forceFill([
            'id' => 7, 'tenant_id' => 17, 'active' => true, 'code' => 'CH',
        ]));
        $this->setting('BEXIO_USER_ID', '21');
        $this->setting('BEXIO_OWNER_ID', '22');
        $this->setting('BEXIO_LANGUAGE_ID', '3');
        $this->setting('BEXIO_SALUTATION_FORM', '1');
        $connection = \Mockery::mock(BexioConnectionService::class);
        $connection->shouldReceive('accessToken')->with($this->tenant)->andReturn('synthetic-token');
        $this->payload = new BexioContactPayload(new BexioContactClient($connection));
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response([
            ['id' => 91, 'iso3166_alpha2' => 'CH'], ['id' => 92, 'iso3166_alpha2' => 'DE'],
        ])]);
    }

    private function setting(string $key, string $value, int $tenant = 17, bool $enabled = true): void
    {
        $setting = new Setting;
        $setting->timestamps = false;
        $setting->forceFill(['tenant_id' => $tenant, 'area' => 'bexio', 'key' => $key,
            'enabled' => $enabled, 'encrypted_value' => Crypt::encryptString($value)])->save();
    }

    private function build(): array
    {
        return $this->payload->build($this->tenant, $this->member);
    }

    public function test_exact_owned_fieldset_and_mapping_uses_decrypted_tenant_settings(): void
    {
        $this->setting('BEXIO_USER_ID', '999', 18);
        $this->assertSame([
            'nr' => '42', 'contact_type_id' => 2, 'name_1' => 'Member', 'name_2' => 'Synthetic',
            'country_id' => 91, 'mail' => 'member@example.invalid', 'street_name' => 'Fixture Street',
            'house_number' => '7a', 'postcode' => '1234', 'city' => 'Fixture City',
            'phone_fixed' => '111', 'phone_fixed_second' => '222', 'phone_mobile' => '333',
            'url' => 'https://example.invalid', 'user_id' => 21, 'owner_id' => 22,
            'language_id' => 3, 'salutation_form' => 1,
        ], $this->build());
    }

    public function test_guardian_email_never_replaces_the_member_identity(): void
    {
        foreach (['mother_email', 'father_email', 'email'] as $field) {
            $this->member->billingRecipient->email_field = $field;
            $data = $this->build();
            $this->assertSame($this->member->$field, $data['mail']);
            $this->assertSame('Member', $data['name_1']);
            $this->assertSame('Synthetic', $data['name_2']);
            $this->assertStringNotContainsString('DO-NOT-EXPORT', json_encode($data));
        }
    }

    public function test_company_is_member_company_not_guardian_name(): void
    {
        $this->member->company = 'Synthetic Club';
        $this->member->billingRecipient->email_field = 'father_email';
        $data = $this->build();
        $this->assertSame(1, $data['contact_type_id']);
        $this->assertSame('Synthetic Club', $data['name_1']);
        $this->assertNull($data['name_2']);
    }

    public function test_selected_blank_email_clears_instead_of_falling_back_or_omitting(): void
    {
        $this->member->billingRecipient->email_field = 'mother_email';
        $this->member->mother_email = '  ';
        $data = $this->build();
        $this->assertArrayHasKey('mail', $data);
        $this->assertNull($data['mail']);
    }

    public function test_number_uses_positive_legacy_then_member_number_never_internal_id(): void
    {
        foreach ([null, 0, -1, ''] as $legacy) {
            $this->member->legacy_id = $legacy;
            $this->assertSame('84', $this->build()['nr']);
        }
        $this->member->member_number = null;
        $this->expectException(\RuntimeException::class);
        $this->build();
    }

    public function test_foreign_member_is_rejected_before_any_http(): void
    {
        $this->member->tenant_id = 18;
        try {
            $this->build();
            $this->fail('Expected scope failure');
        } catch (\RuntimeException $e) {
            $this->assertSame(422, $e->getCode());
        }
        Http::assertNothingSent();
    }

    public function test_inactive_foreign_unknown_and_missing_billing_lookups_fail_closed(): void
    {
        foreach ([['active' => false], ['tenant_id' => 18], ['email_field' => 'mother_name']] as $changes) {
            $original = $this->member->billingRecipient->getAttributes();
            $this->member->billingRecipient->forceFill($changes);
            try {
                $this->build();
                $this->fail('Expected lookup rejection');
            } catch (\RuntimeException $e) {
                $this->assertSame(422, $e->getCode());
            }
            $this->member->billingRecipient->setRawAttributes($original);
        }
        Http::assertNothingSent();
        $this->member->setRelation('billingRecipient', null);
        $this->expectException(\RuntimeException::class);
        $this->build();
    }

    public function test_country_uses_iso_not_local_id_name_or_nationality(): void
    {
        $this->member->country->code = ' de ';
        $this->assertSame(92, $this->build()['country_id']);
    }

    public function test_country_without_exact_provider_iso_or_with_ambiguity_fails_closed(): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fakeSequence()->push([['id' => 91, 'name_short' => 'CH', 'name' => 'Switzerland']])
            ->push([['id' => 91, 'iso3166_alpha2' => 'CH'], ['id' => 92, 'iso3166_alpha2' => 'CH']]);
        for ($i = 0; $i < 2; $i++) {
            try {
                $this->build();
                $this->fail('Expected country rejection');
            } catch (\RuntimeException $e) {
                $this->assertSame(422, $e->getCode());
            }
        }
    }

    public function test_live_country_iso_spelling_is_supported_but_conflicting_aliases_are_rejected(): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fakeSequence()->push([['id' => 91, 'iso_3166_alpha2' => 'CH', 'name_short' => 'not-used']])
            ->push([['id' => 91, 'iso_3166_alpha2' => 'CH', 'iso3166_alpha2' => 'DE']]);
        $this->assertSame(91, $this->build()['country_id']);
        try {
            $this->build();
            $this->fail('Conflicting ISO fields accepted');
        } catch (\RuntimeException $error) {
            $this->assertSame(422, $error->getCode());
        }
    }

    public function test_invalid_country_lookup_is_not_sent_to_provider(): void
    {
        foreach ([['active' => false], ['tenant_id' => 18], ['code' => 'CHE']] as $changes) {
            $original = $this->member->country->getAttributes();
            $this->member->country->forceFill($changes);
            try {
                $this->build();
                $this->fail('Expected country lookup rejection');
            } catch (\RuntimeException $e) {
                $this->assertSame(422, $e->getCode());
            }
            $this->member->country->setRawAttributes($original);
        }
        Http::assertNothingSent();
    }

    public function test_missing_country_is_explicit_null_without_provider_request(): void
    {
        $this->member->country_id = null;
        $this->member->setRelation('country', null);
        $this->assertNull($this->build()['country_id']);
        Http::assertNothingSent();
    }

    public function test_disabled_required_setting_is_not_replaced_with_hardcoded_id(): void
    {
        Setting::where('key', 'BEXIO_OWNER_ID')->update(['enabled' => false]);
        $this->expectException(\RuntimeException::class);
        $this->build();
    }

    public function test_invalid_configured_ids_fail_closed(): void
    {
        foreach (['0', '-1', '1.5', '2147483648', 'arbitrary'] as $value) {
            Setting::where('key', 'BEXIO_USER_ID')->update(['encrypted_value' => Crypt::encryptString($value)]);
            try {
                $this->build();
                $this->fail('Expected configuration rejection');
            } catch (\RuntimeException $e) {
                $this->assertSame(422, $e->getCode());
            }
        }
    }

    public function test_archived_member_cannot_build_a_mutation(): void
    {
        $this->member->archived_at = now();
        try {
            $this->build();
            $this->fail('Expected archived member rejection');
        } catch (\RuntimeException $e) {
            $this->assertSame(422, $e->getCode());
        }
        Http::assertNothingSent();
    }

    public function test_blank_mapped_fields_clear_old_remote_values_without_owning_remarks_or_groups(): void
    {
        $this->member->forceFill(['street' => null, 'house_number' => null, 'postal_code' => '', 'city' => '',
            'phone_private' => '', 'phone_business' => '', 'mobile' => '', 'website' => '']);
        $data = $this->build();
        foreach (['street_name', 'house_number', 'postcode', 'city', 'phone_fixed', 'phone_fixed_second', 'phone_mobile', 'url'] as $field) {
            $this->assertArrayHasKey($field, $data);
            $this->assertNull($data[$field]);
        }
        $this->assertArrayNotHasKey('remarks', $data);
        $this->assertArrayNotHasKey('contact_group_ids', $data);
    }

    public function test_optional_language_and_salutation_are_not_owned_without_configuration(): void
    {
        Setting::whereIn('key', ['BEXIO_LANGUAGE_ID', 'BEXIO_SALUTATION_FORM'])->delete();
        $data = $this->build();
        $this->assertArrayNotHasKey('language_id', $data);
        $this->assertArrayNotHasKey('salutation_form', $data);
    }

    public function test_encryption_failure_is_sanitized(): void
    {
        Setting::where('key', 'BEXIO_OWNER_ID')->update(['encrypted_value' => 'private-invalid-ciphertext']);
        try {
            $this->build();
            $this->fail('Expected encryption rejection');
        } catch (\RuntimeException $e) {
            $this->assertNull($e->getPrevious());
            $this->assertStringNotContainsString('private-invalid-ciphertext', (string) $e);
        }
    }
}
