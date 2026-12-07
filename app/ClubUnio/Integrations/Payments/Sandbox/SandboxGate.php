<?php

namespace App\ClubUnio\Integrations\Payments\Sandbox;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\IntegrationConnections;

final class SandboxGate
{
    public const PROVIDERS = ['stripe', 'sumup', 'saferpay'];

    public function enabled(): bool
    {
        if (!config('clubunio-payment-sandbox.enabled', false) || !app(IntegrationConnections::class)->available()) {
            return false;
        }
        if (app()->environment('local', 'testing')) {
            return true;
        }
        $expected = match (config('clubunio-payment-sandbox.deployment')) {
            'dev' => 'dev.clubunio.ch',
            'stage' => 'stage.clubunio.com',
            default => null,
        };
        $url = parse_url((string) config('app.url'));

        return $expected !== null && ($url['scheme'] ?? null) === 'https'
            && ($url['host'] ?? null) === $expected && !isset($url['user']) && !isset($url['pass'])
            && !isset($url['port']) && !isset($url['query']) && !isset($url['fragment'])
            && in_array($url['path'] ?? '', ['', '/'], true);
    }

    public function connection(IntegrationConnection $connection): void
    {
        abort_unless($this->enabled() && $connection->mode === 'sandbox'
            && in_array($connection->provider, self::PROVIDERS, true), 404);
    }

    public function url(string $path): string
    {
        abort_unless($this->enabled(), 404);
        return rtrim((string) config('app.url'), '/').'/'.ltrim($path, '/');
    }
}
