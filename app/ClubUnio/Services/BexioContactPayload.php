<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\Setting;
use App\ClubUnio\Models\Tenant;
use Illuminate\Support\Facades\Crypt;

class BexioContactPayload
{
    public function __construct(private BexioContactClient $client) {}

    /** Only ClubUnio-owned fields; the caller must merge provider-owned fields. */
    public function build(Tenant $tenant, Member $member): array
    {
        try {
            return $this->mapped($tenant, $member);
        } catch (\Throwable $exception) {
            $code = (int) $exception->getCode();
            throw new \RuntimeException('Bexio contact mapping failed', $code >= 400 && $code <= 599 ? $code : 422);
        }
    }

    private function mapped(Tenant $tenant, Member $member): array
    {
        if (! $tenant->id || (string) $member->tenant_id !== (string) $tenant->id || $member->archived_at !== null) {
            throw new \RuntimeException('Invalid member scope', 422);
        }
        $billing = app(BexioBillingRecipientService::class);
        $identity = $billing->identity($member);
        $legacy = trim((string) $member->legacy_id);
        $nr = preg_match('/^[0-9]+$/D', $legacy) && ltrim($legacy, '0') !== ''
            ? $legacy : trim((string) $member->member_number);
        if (strlen($nr) > 255 || ! preg_match('/^[0-9]+$/D', $nr) || ltrim($nr, '0') === '') {
            throw new \RuntimeException('Invalid member number', 422);
        }
        $company = trim((string) $member->company);
        $name = $company !== '' ? $company : trim((string) $member->last_name);
        if ($name === '') {
            throw new \RuntimeException('Missing member name', 422);
        }
        $mail = trim((string) $identity['email']);
        if ($mail !== '' && ! filter_var($mail, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Invalid member email', 422);
        }
        $payload = [
            'nr' => $nr, 'contact_type_id' => $company !== '' ? 1 : 2,
            'name_1' => $name, 'name_2' => $company !== '' ? null : trim((string) $member->first_name),
            'country_id' => $this->countryId($tenant, $member),
            // A selected empty address explicitly clears the previous remote email.
            'mail' => $mail === '' ? null : $mail,
        ];
        if ($billing->canonicalEnabled($member)) {
            // Delivery line only: the member remains contact owner and name_1/name_2.
            $payload['address_addition'] = $identity['field'] === 'representative' ? $identity['name'] : null;
        }
        foreach (['street_name' => 'street', 'house_number' => 'house_number', 'postcode' => 'postal_code',
            'city' => 'city', 'phone_fixed' => 'phone_private', 'phone_fixed_second' => 'phone_business',
            'phone_mobile' => 'mobile', 'url' => 'website'] as $remote => $local) {
            $value = trim((string) $member->$local);
            $payload[$remote] = $value === '' ? null : $value;
        }
        if ($payload['street_name'] === null && $payload['house_number'] !== null) {
            throw new \RuntimeException('Missing member street', 422);
        }

        $settings = Setting::where('tenant_id', $tenant->id)->where('area', 'bexio')->where('enabled', true)
            ->whereIn('key', ['BEXIO_USER_ID', 'BEXIO_OWNER_ID', 'BEXIO_LANGUAGE_ID', 'BEXIO_SALUTATION_FORM'])->get();
        $values = [];
        foreach ($settings as $setting) {
            if (array_key_exists($setting->key, $values)) {
                throw new \RuntimeException('Ambiguous contact configuration', 422);
            }
            $values[$setting->key] = trim(Crypt::decryptString($setting->encrypted_value));
        }
        foreach (['BEXIO_USER_ID' => 'user_id', 'BEXIO_OWNER_ID' => 'owner_id',
            'BEXIO_LANGUAGE_ID' => 'language_id', 'BEXIO_SALUTATION_FORM' => 'salutation_form'] as $key => $field) {
            $value = $values[$key] ?? '';
            if ($value === '' && in_array($key, ['BEXIO_LANGUAGE_ID', 'BEXIO_SALUTATION_FORM'], true)) {
                continue;
            }
            if (! preg_match('/^[0-9]{1,10}$/D', $value) || (int) $value > 2147483647
                || ($field !== 'salutation_form' && (int) $value < 1)) {
                throw new \RuntimeException('Invalid contact configuration', 422);
            }
            $payload[$field] = (int) $value;
        }

        return $payload;
    }

    private function countryId(Tenant $tenant, Member $member): ?int
    {
        $country = $member->country;
        if (! $country && $member->country_id === null) {
            return null;
        }
        if (! $country || ! $country->active || (string) $country->tenant_id !== (string) $tenant->id) {
            throw new \RuntimeException('Invalid member country', 422);
        }
        $code = strtoupper(trim((string) $country->code));
        if (! preg_match('/^[A-Z]{2}$/D', $code)) {
            throw new \RuntimeException('Invalid country ISO code', 422);
        }
        $ids = [];
        // Provider country names and name_short are not authoritative ISO mappings.
        foreach ($this->client->countries($tenant) as $row) {
            // The live catalog and published reference use different ISO key spellings.
            $iso = $row['iso_3166_alpha2'] ?? $row['iso3166_alpha2'] ?? null;
            if (isset($row['iso_3166_alpha2'], $row['iso3166_alpha2'])
                && (! is_string($row['iso_3166_alpha2']) || ! is_string($row['iso3166_alpha2'])
                    || strtoupper(trim($row['iso_3166_alpha2'])) !== strtoupper(trim($row['iso3166_alpha2'])))) {
                throw new \RuntimeException('Conflicting provider country ISO codes', 422);
            }
            if (! is_string($iso) || strtoupper(trim($iso)) !== $code) {
                continue;
            }
            $id = $row['id'] ?? null;
            if ((! is_int($id) && ! is_string($id)) || ! preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id)
                || (int) $id > 2147483647) {
                throw new \RuntimeException('Invalid provider country ID', 502);
            }
            $ids[(int) $id] = true;
        }
        if (count($ids) !== 1) {
            throw new \RuntimeException('Unresolved provider country', 422);
        }

        return array_key_first($ids);
    }
}
