<?php

namespace App\ClubUnio\Services;

class PlatformSmtpConnectionProbe
{
    public function inspect(array $configuration): array
    {
        if (! in_array($configuration['port'] ?? null, [465,587], true) || empty($configuration['username']) || empty($configuration['password'])) throw new \RuntimeException('smtp_unconfigured');
        $ip = app(PlatformTenantSmtp::class)->publicTarget($configuration['host']);
        $transport = new PlatformSmtpProbeTransport(str_contains($ip, ':') ? '['.$ip.']' : $ip, $configuration['port'], $configuration['port'] === 465);
        $transport->setUsername($configuration['username'])->setPassword($configuration['password'])->setRequireTls(true);
        $transport->getStream()->setTimeout(8)->setStreamOptions(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true,
            'allow_self_signed' => false, 'peer_name' => $configuration['host'], 'SNI_enabled' => true, 'SNI_server_name' => $configuration['host']]]);
        $started = microtime(true);
        try {
            $transport->verifyAuthentication();
            return ['tls_verified' => true, 'auth_verified' => true, 'message_submitted' => false, 'latency_ms' => (int) round((microtime(true) - $started) * 1000)];
        } finally { try { $transport->stop(); } catch (\Throwable) { /* No message was submitted. */ } }
    }
}
