<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Member, Setting, Tenant};
use Illuminate\Support\Facades\{Crypt, Http};

/** Explicit read-only club lookup. No provider payload, photo or credential is persisted/logged. */
class SfvMemberService
{
    public function allowed(?Account $actor, ?Tenant $tenant): bool
    {
        if (! $actor || ! $tenant || app(OwnerSupport::class)->active()) return false;
        return app(BackofficeReadContext::class)->withoutSnapshot(function () use ($actor, $tenant) {
            $fresh = $actor->fresh();
            return $fresh && ! $fresh->api_only && $fresh->hasUnrestrictedBackofficeAccess($tenant)
                && app(ModulePermissionService::class)->allows($fresh, $tenant, 'members', 'view');
        });
    }

    protected function authorizeMember(Account $actor, Tenant $tenant, int $id): Member
    {
        abort_unless($this->allowed($actor, $tenant), 403);
        $member = Member::where('tenant_id', $tenant->id)->whereNull('archived_at')->findOrFail($id);
        abort_unless(preg_match('/^[0-9]{1,30}$/D', (string) $member->sfv_person_id), 404);
        return $member;
    }

    protected function setting(Tenant $tenant, string $key, string $default = ''): string
    {
        $row = Setting::where('tenant_id', $tenant->id)->where('key', $key)->where('enabled', true)->first();
        return $row ? trim(Crypt::decryptString($row->encrypted_value)) : $default;
    }

    private function client()
    {
        return Http::acceptJson()->connectTimeout(4)->timeout(12)->withoutRedirecting()
            ->withOptions(['on_headers' => function ($response) {
                if ((int) $response->getHeaderLine('Content-Length') > 8 * 1024 * 1024) throw new \RuntimeException('Provider response too large');
            }, 'progress' => function ($total, $downloaded) {
                if ($downloaded > 8 * 1024 * 1024) throw new \RuntimeException('Provider response too large');
            }]);
    }

    public static function resolvePlayer(array $players, string $personId): ?array
    {
        if (! array_is_list($players) || count($players) > 5000) throw new \RuntimeException('Invalid club response');
        $found = array_values(array_filter($players, fn ($r) => is_array($r) && (string) ($r['personId'] ?? '') === $personId));
        if (count($found) !== 1 || ! preg_match('/^[1-9][0-9]{0,18}$/D', (string) ($found[0]['playerId'] ?? ''))) return null;
        return $found[0];
    }

    public static function decodePhoto(mixed $value): ?array
    {
        if ($value === null || $value === '') return null;
        if (! is_string($value) || strlen($value) > 7 * 1024 * 1024) throw new \RuntimeException('Invalid photo');
        $bytes = base64_decode($value, true);
        if ($bytes === false || strlen($bytes) > 5 * 1024 * 1024) throw new \RuntimeException('Invalid photo');
        $image = @getimagesizefromstring($bytes);
        if (! $image || ! in_array($image['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)
            || $image[0] > 10000 || $image[1] > 10000) throw new \RuntimeException('Invalid photo');
        return ['bytes' => $bytes, 'mime' => $image['mime']];
    }

    public function read(Account $actor, Tenant $tenant, int $id, bool $photo = false): array
    {
        $member = $this->authorizeMember($actor, $tenant, $id);
        $personId = (string) $member->sfv_person_id;
        try {
            $base = rtrim($this->setting($tenant, 'SFV_API_BASE_URL', 'https://stg-club-api-services.football.ch'), '/');
            if (! in_array($base, ['https://stg-club-api-services.football.ch', 'https://club-api-services.football.ch'], true)) throw new \RuntimeException('Invalid provider configuration');
            $key = $this->setting($tenant, 'SFV_APPLICATION_KEY');
            $pass = $this->setting($tenant, 'SFV_APPLICATION_PASS');
            $club = $this->setting($tenant, 'SFV_CLUB_ID');
            if (! $key || ! $pass || ! preg_match('/^[1-9][0-9]{0,12}$/D', $club)) throw new \RuntimeException('Missing provider configuration');
            $auth = $this->client()->post($base.'/api/token', ['applicationKey' => $key, 'applicationPass' => $pass]);
            if (! $auth->successful()) throw new \RuntimeException('Provider authentication failed');
            $body = $auth->json();
            $token = is_string($body) ? $body : ($body['token'] ?? $body['userToken'] ?? $body['access_token'] ?? null);
            if (! is_string($token) || $token === '') throw new \RuntimeException('Invalid authentication response');
            // Provider supports de/fr/it only; English UI deliberately falls back to German provider labels.
            $language = '1';
            $client = fn () => $this->client()->withHeaders(['X-User-Token' => $token, 'X-User-Language' => $language]);
            $response = $client()->get($base.'/api/club/'.$club.'/players');
            if (! $response->successful() || ! is_array($response->json())) throw new \RuntimeException('Club lookup failed');
            $player = self::resolvePlayer($response->json(), $personId);
            $result = ['found' => $player !== null];
            if ($player) {
                foreach (['qualificationTypeText', 'licenceTypeText', 'playerStateText', 'clubOwnerName'] as $field) {
                    $result[$field] = is_string($player[$field] ?? null) ? mb_substr($player[$field], 0, 255) : '';
                }
                if ($photo) {
                    $image = $client()->get($base.'/api/club/'.$club.'/picture/'.$player['playerId']);
                    if ($image->status() === 204 || $image->status() === 404) $result['photo'] = null;
                    elseif ($image->successful()) $result['photo'] = self::decodePhoto($image->json());
                    else throw new \RuntimeException('Photo lookup failed');
                }
            }
        } catch (\Throwable $e) {
            // Never propagate request exceptions: they can contain credentials or personal response bodies.
            throw \Illuminate\Validation\ValidationException::withMessages(['sfv' => trans('association.unavailable')]);
        }
        $fresh = $this->authorizeMember($actor, $tenant, $id);
        abort_unless(hash_equals($personId, (string) $fresh->sfv_person_id), 409);
        return $result;
    }
}
