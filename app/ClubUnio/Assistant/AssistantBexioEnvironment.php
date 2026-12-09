<?php

namespace App\ClubUnio\Assistant;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioSandboxClient;
use App\ClubUnio\Services\BexioSandboxFixtureService;
use Illuminate\Support\Facades\DB;

class AssistantBexioEnvironment
{
    public function production(): bool
    {
        return rtrim((string) config('app.url'), '/') === 'https://app.clubunio.com';
    }

    public function enabled(): bool
    {
        if ($this->production() && config('clubunio-assistant-bexio.production_enabled') !== true) return false;
        $database = match (rtrim((string) config('app.url'), '/')) {
            'https://dev.clubunio.ch' => 'clubunio_dev',
            'https://stage.clubunio.com' => 'clubunio_stage',
            'https://app.clubunio.com' => 'clubunio_prod',
            default => null,
        };

        return $database !== null && DB::connection('clubunio')->getDriverName() === 'pgsql'
            && DB::connection('clubunio')->getDatabaseName() === $database;
    }

    public function allows(Tenant $tenant): bool
    {
        if (! $this->enabled()) return false;
        if (! $this->production()) return true;
        $pin = config('clubunio-assistant-bexio.production_companies.'.$tenant->id);
        if (! is_array($pin)) return false;
        foreach (['connection_hash', 'profile_sha256'] as $key) {
            if (! is_string($pin[$key] ?? null) || ! preg_match('/^[a-f0-9]{64}$/D', $pin[$key])) return false;
        }
        try {
            return hash_equals($pin['connection_hash'], app(BexioSandboxFixtureService::class)->connectionHash($tenant));
        } catch (\Throwable) {
            return false;
        }
    }

    public function authorize(?Tenant $tenant = null): void
    {
        abort_unless($this->enabled(), 403, trans('assistant_bexio.environment'));
        if ($this->production()) abort_unless($tenant && $this->allows($tenant), 403, trans('assistant_bexio.environment'));
    }

    public function client(Tenant $tenant): BexioSandboxClient
    {
        if (! $this->production()) return app(BexioSandboxClient::class);
        $this->authorize($tenant);

        return new AssistantBexioCompanyClient($tenant, config('clubunio-assistant-bexio.production_companies.'.$tenant->id));
    }
}
