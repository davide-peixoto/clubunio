<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\PublicWebService;
use App\ClubUnio\Services\WebsiteEmbedData;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class WebsiteEmbedController
{
    public function __invoke(Request $request, WebsiteEmbedData $data, string $embed, string $locale = 'de'): Response
    {
        abort_unless(config('clubunio-website-embeds.enabled') === true, 404);
        abort_unless($request->query() === [], 404);

        $publications = config('clubunio-website-embeds.publications');
        $publication = is_array($publications) ? ($publications[$embed] ?? null) : null;
        abort_unless(is_array($publication) && is_int($publication['tenant_id'] ?? null)
            && ($publication['tenant_id'] > 0) && is_string($publication['feed'] ?? null)
            && in_array($publication['feed'], WebsiteEmbedData::FEEDS, true), 404);

        $origins = $publication['frame_origins'] ?? null;
        abort_unless(is_array($origins) && array_is_list($origins) && count($origins) >= 1 && count($origins) <= 10, 404);
        foreach ($origins as $origin) {
            abort_unless(is_string($origin) && filter_var($origin, FILTER_VALIDATE_URL)
                && preg_match('~^https://[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$~D', $origin), 404);
        }

        $teamId = $publication['team_id'] ?? null;
        $feed = $publication['feed'];
        abort_unless($teamId === null || (is_int($teamId) && $teamId > 0
            && in_array($feed, ['teams', 'training-times', 'team-detail', 'trainers'], true)), 404);
        abort_unless($feed !== 'team-detail' || $teamId !== null, 404);
        $accent = $publication['accent'] ?? '#164b8a';
        abort_unless(is_string($accent) && preg_match('/^#[0-9a-fA-F]{6}$/D', $accent), 404);

        $tenant = Tenant::findOrFail($publication['tenant_id']);
        $nonce = base64_encode(random_bytes(18));
        $options = [
            'event_ids' => $this->ids($publication['event_ids'] ?? []),
            'fixture_ids' => $this->ids($publication['fixture_ids'] ?? []),
            'result_ids' => $this->ids($publication['result_ids'] ?? []),
            'staff_assignment_ids' => $this->ids($publication['staff_assignment_ids'] ?? []),
            'player_assignment_ids' => $this->ids($publication['player_assignment_ids'] ?? []),
            'function_assignment_ids' => $this->ids($publication['function_assignment_ids'] ?? []),
            'sponsors' => $this->sponsors($publication['sponsors'] ?? []),
            'team_photo' => $this->image($publication['team_photo'] ?? null),
            'team_links' => $feed === 'teams' ? $this->teamLinks(
                $publication['team_links'] ?? [], $publications, $publication['tenant_id'], $locale
            ) : [],
        ];
        $registration = null;
        if ($feed === 'membership') {
            app(PublicWebService::class)->authorize($tenant, 'registration');
            $registration = route('clubunio.public.registration', ['tenant' => $tenant->slug], absolute: false);
        }

        return response()->view('clubunio.website-embed.index', [
            'accent' => $accent,
            'feed' => $feed,
            'locale' => $locale,
            'nonce' => $nonce,
            'registration' => $registration,
            'sections' => $data->sections($tenant, $feed, $teamId, $options),
        ])->withHeaders([
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'nonce-{$nonce}'; base-uri 'none'; form-action 'none'; frame-ancestors ".implode(' ', $origins),
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private function ids(mixed $ids): array
    {
        abort_unless(is_array($ids) && array_is_list($ids) && count($ids) <= 50, 404);
        foreach ($ids as $id) {
            abort_unless(is_int($id) && $id > 0, 404);
        }

        return $ids;
    }

    private function teamLinks(mixed $links, array $publications, int $tenantId, string $locale): array
    {
        abort_unless(is_array($links) && count($links) <= 50, 404);
        $paths = [];
        foreach ($links as $teamId => $key) {
            abort_unless(is_int($teamId) && $teamId > 0 && is_string($key) && preg_match('/^[a-f0-9]{32}$/D', $key), 404);
            $target = $publications[$key] ?? null;
            if (is_array($target) && ($target['tenant_id'] ?? null) === $tenantId
                && ($target['feed'] ?? null) === 'team-detail' && ($target['team_id'] ?? null) === $teamId) {
                $paths[$teamId] = route('clubunio.website.embed', ['embed' => $key, 'locale' => $locale], absolute: false);
            }
        }

        return $paths;
    }

    private function image(mixed $image): ?string
    {
        abort_unless($image === null || (is_string($image) && strlen($image) <= 512
            && preg_match('~^/(?:images|brand)/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_.-]+\.(?:png|jpe?g|webp)$~D', $image)
            && ! str_contains($image, '..')), 404);

        return $image;
    }

    private function sponsors(mixed $sponsors): array
    {
        abort_unless(is_array($sponsors) && array_is_list($sponsors) && count($sponsors) <= 50, 404);

        return array_map(function (mixed $item): array {
            $item = is_string($item) ? ['name' => $item] : $item;
            abort_unless(is_array($item) && array_diff(array_keys($item), ['name', 'logo']) === [], 404);
            $name = $item['name'] ?? null;
            abort_unless(is_string($name) && trim($name) !== '' && mb_strlen($name) <= 150, 404);

            return ['title' => $name, 'logo' => $this->image($item['logo'] ?? null)];
        }, $sponsors);
    }
}
