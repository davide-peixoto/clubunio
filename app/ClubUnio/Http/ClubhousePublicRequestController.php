<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\ClubhouseRequestService;
use App\ClubUnio\Services\ClubhouseReservationService;
use App\ClubUnio\Services\LanguagePreferences;
use App\ClubUnio\Services\TenantDomainService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ClubhousePublicRequestController
{
    private function authorizePublic(Request $request, Tenant $tenant): void
    {
        $bound = app(TenantDomainService::class)->resolve($request);
        abort_if($bound && ! $bound->is($tenant), 404);
        abort_unless(app(ClubhouseReservationService::class)->publicAllowed($tenant), 404);
        $locale = $request->query('lang');
        abort_if($locale !== null && (! is_string($locale) || ! array_key_exists($locale, config('clubunio-languages.enabled'))), 422);
        app()->setLocale(app(LanguagePreferences::class)->resolve($locale, $tenant->default_locale));
    }

    public function form(Request $request, Tenant $tenant)
    {
        $this->authorizePublic($request, $tenant);
        $nonce = (string) Str::uuid();
        $entries = $request->session()->get('clubhouse.public_forms', []);
        $entries = array_filter($entries, fn ($entry) => $entry['issued'] >= time() - 7200);
        $entries[$nonce] = ['tenant' => (int) $tenant->id, 'issued' => time()];
        $request->session()->put('clubhouse.public_forms', array_slice($entries, -5, null, true));

        return response()->view('clubunio.clubhouse.public-request', [
            'tenant' => $tenant, 'nonce' => $nonce,
            'options' => app(ClubhouseReservationService::class)->publicResources($tenant),
        ])->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }

    /** Reject nonexistent and ambiguous local times instead of silently shifting a booking. */
    public function localInstant(string $value, string $timezone): string
    {
        $wall = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $value, 'UTC');
        $zone = new \DateTimeZone($timezone);
        $transitions = $zone->getTransitions($wall->subDay()->getTimestamp(), $wall->addDay()->getTimestamp());
        $offsets = array_unique(array_column($transitions ?: [], 'offset'));
        $matches = [];
        foreach ($offsets as $offset) {
            $candidate = $wall->subSeconds($offset)->setTimezone($zone);
            if ($candidate->format('Y-m-d\TH:i') === $value) {
                $matches[] = $candidate;
            }
        }
        if (count($matches) !== 1) {
            throw ValidationException::withMessages(['starts_at' => trans('clubhouse_public.invalid_local_time')]);
        }

        return $matches[0]->toIso8601String();
    }

    public function submit(Request $request, Tenant $tenant)
    {
        $this->authorizePublic($request, $tenant);
        $data = $request->validate([
            'form_key' => 'required|uuid', 'website' => 'nullable|size:0', 'privacy_confirmed' => 'accepted',
            'kind' => 'required|in:inquiry,reservation', 'resource_id' => 'nullable|integer|min:1',
            'starts_at' => 'nullable|required_if:kind,reservation|required_with:ends_at|date_format:Y-m-d\TH:i',
            'ends_at' => 'nullable|required_if:kind,reservation|required_with:starts_at|date_format:Y-m-d\TH:i',
            'people' => 'required|integer|min:1|max:10000', 'subject' => 'required|string|max:160',
            'message' => 'required|string|max:4000', 'contact_name' => 'required|string|max:160',
            'contact_email' => 'required|email:rfc|max:255', 'contact_phone' => 'nullable|string|max:40',
            'special_opening_requested' => 'sometimes|boolean',
        ]);
        $forms = $request->session()->get('clubhouse.public_forms', []);
        $entry = $forms[$data['form_key']] ?? null;
        abort_unless($entry && $entry['tenant'] === (int) $tenant->id && $entry['issued'] >= time() - 7200, 419);
        $input = collect($data)->except(['form_key', 'website', 'privacy_confirmed'])->all();
        $input['request_key'] = $data['form_key'];
        $zone = app(ClubhouseReservationService::class)->settings($tenant)['timezone'];
        foreach (['starts_at', 'ends_at'] as $field) {
            if (! empty($input[$field])) {
                $input[$field] = $this->localInstant($input[$field], $zone);
            }
        }
        $fingerprint = hash('sha256', json_encode($input, JSON_THROW_ON_ERROR));
        if (isset($entry['completed'])) {
            abort_unless(hash_equals($entry['fingerprint'], $fingerprint), 409);
            $id = $entry['completed'];
        } else {
            $result = app(ClubhouseRequestService::class)->createPublic($tenant, $input);
            $id = (int) $result['id'];
            $forms[$data['form_key']]['completed'] = $id;
            $forms[$data['form_key']]['fingerprint'] = $fingerprint;
            $request->session()->put('clubhouse.public_forms', $forms);
        }
        $request->session()->flash('clubhouse.public_completed', ['tenant' => (int) $tenant->id, 'id' => $id]);

        return redirect()->route('clubunio.clubhouse.request.thanks', ['tenant' => $tenant->slug, 'lang' => app()->getLocale()]);
    }

    public function thanks(Request $request, Tenant $tenant)
    {
        $this->authorizePublic($request, $tenant);
        $confirmation = $request->session()->get('clubhouse.public_completed');
        abort_unless(is_array($confirmation) && ($confirmation['tenant'] ?? null) === (int) $tenant->id, 404);

        return response()->view('clubunio.clubhouse.public-request', ['tenant' => $tenant, 'confirmation' => $confirmation])
            ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }
}
