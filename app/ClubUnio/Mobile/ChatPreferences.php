<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Models\{Account, Tenant};
use Illuminate\Support\Facades\Validator;

final class ChatPreferences
{
    public function get(Account $actor, Tenant $tenant): array
    {
        app(ChatAccess::class)->enter($actor, $tenant);
        $available=app(\App\ClubUnio\Services\MobileModuleReleases::class)->allows($actor,$tenant,'ChatUebersetzung');
        $row = app(ChatService::class)->table($tenant, 'chat_preferences')->where('account_id', $actor->id)->first();
        $language = app(ChatTranslationLanguages::class)->effective($row->target_language ?? null);
        return ['revision' => (int) ($row->revision ?? 0),
            'translation_available'=>$available,
            'translation_enabled' => $available && (bool)($row->translation_enabled ?? false) && !$language['language_fallback'] && $language['language'] !== null,
            'target_language' => $language['language'], 'language_policy' => $language['language_policy'], 'language_fallback' => $language['language_fallback']];
    }

    // The controller holds the tenant/session lock, also used by every chat write.
    public function save(Account $actor, Tenant $tenant, array $input): array
    {
        app(ChatAccess::class)->authorize($actor, $tenant, 'send');
        abort_unless(app(\App\ClubUnio\Services\MobileModuleReleases::class)->allows($actor,$tenant,'ChatUebersetzung'),403);
        $data = Validator::make($input, ['revision' => 'required|integer|min:0', 'translation_enabled' => 'required|boolean',
            'target_language' => app(ChatTranslationLanguages::class)->rules()])->validate();
        $data['target_language'] = app(ChatTranslationLanguages::class)->normalize($data['target_language']);
        $old = $this->get($actor, $tenant);
        abort_unless($old['revision'] === (int) $data['revision'], 409);
        app(ChatService::class)->table($tenant, 'chat_preferences')->updateOrInsert(['tenant_id' => $tenant->id, 'account_id' => $actor->id],
            ['translation_enabled' => $data['translation_enabled'], 'target_language' => $data['target_language'],
                'revision' => $old['revision'] + 1, 'updated_at' => now()->toIso8601String()]);
        return $this->get($actor, $tenant);
    }

    public function allowTranslation(Account $actor, Tenant $tenant, string $language): void
    {
        $language = app(ChatTranslationLanguages::class)->validateLanguage($language);
        $preference = $this->get($actor, $tenant);
        abort_unless($preference['translation_enabled'], 403);
        abort_unless($preference['target_language'] === $language, 409);
    }
}
