<?php

namespace App\ClubUnio\Services;

use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

class PlatformSmtpProbeTransport extends EsmtpTransport
{
    public function verifyAuthentication(): void
    {
        $this->start();
        // Symfony permits SMTP without AUTH. Acceptance here explicitly does not.
        if (! $this->getStream()->isTLS() || ! array_key_exists('AUTH', $this->getCapabilities())) throw new \RuntimeException('smtp_auth_not_verified');
    }
}
