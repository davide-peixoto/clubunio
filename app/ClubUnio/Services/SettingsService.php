<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Setting;
use App\ClubUnio\Models\Tenant;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SettingsService
{
    public function enableInstagram(Account $actor, Tenant $tenant, int $id, bool $enabled, bool $expected): void
    {
        abort_unless(BexioConnectionService::canManage($actor->fresh(), $tenant), 403);
        DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $enabled, $expected) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            abort_unless(BexioConnectionService::canManage($actor->fresh(), $tenant), 403);
            $setting = Setting::where('tenant_id', $tenant->id)->where('area', 'integrations')->where('key', 'INSTAGRAM_ACCESS_TOKEN')->lockForUpdate()->findOrFail($id);
            if ((bool) $setting->enabled !== $expected) {
                throw ValidationException::withMessages(['enabled' => __('Einstellung wurde geändert. Bitte neu laden.')]);
            }
            if ($enabled && trim(Crypt::decryptString($setting->encrypted_value)) === '') {
                throw ValidationException::withMessages(['enabled' => __('Instagram-Zugang fehlt.')]);
            }
            $setting->forceFill(['enabled' => $enabled])->save();
            DB::connection('clubunio')->table('clubora.setting_changes')->insert(['tenant_id' => $tenant->id, 'setting_id' => $id, 'actor_id' => $actor->id]);
        });
    }

    public function update(Account $actor, Tenant $tenant, int $id, string $value): void
    {
        abort_unless($actor->hasUnrestrictedBackofficeAccess($tenant), 403);
        DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $value) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $setting = Setting::where('tenant_id', $tenant->id)->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_if(in_array($setting->area, ['mail', 'erpnext'], true), 403);
            abort_if(config('clubunio-tenant-ai.enabled') && in_array($setting->key,
                ['OPENAI_API_KEY','OPENAI_TRAINING_MODEL','OPENAI_TRAINING_VECTOR_STORE_ID'],true),403);
            app(SettingOptions::class)->validate($setting, $value);
            if (in_array($setting->area, ['public', 'signage'], true) || $setting->key === ActiveTrainingPlan::KEY) {
                abort_unless(BexioConnectionService::canManage($actor->fresh(), $tenant), 403);
            }
            abort_if(in_array($setting->key, [BexioConnectionService::CONNECTION_KEY, TeamOrderSettings::KEY], true), 403);
            if ($setting->area === 'bexio' && in_array($setting->key, ['BEXIO_CLIENT_ID', 'BEXIO_CLIENT_SECRET', 'BEXIO_AUTHORIZE_SCOPES'], true)) {
                abort_unless(BexioConnectionService::canManage($actor, $tenant), 403);
            }
            $rule = match ($setting->value_type) {
                'integer' => 'integer','boolean' => 'in:0,1',default => 'string'
            };
            Validator::make(['value' => $value], ['value' => ['required', $rule, 'max:65535']])->validate();
            $setting->forceFill(['encrypted_value' => Crypt::encryptString($value)])->save();
            if ($setting->key === ReactUi::KEY) { app(ReactUi::class)->forget((int) $tenant->id); }
            DB::connection('clubunio')->table('clubora.setting_changes')->insert([
                'tenant_id' => $tenant->id, 'setting_id' => $setting->id, 'actor_id' => $actor->id,
            ]);
        });
    }
}
