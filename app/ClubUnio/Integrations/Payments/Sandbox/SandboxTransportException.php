<?php

namespace App\ClubUnio\Integrations\Payments\Sandbox;

use RuntimeException;

/** Safe machine codes only: never retain provider bodies, URLs, credentials or previous exceptions. */
final class SandboxTransportException extends RuntimeException
{
    public function __construct(private string $safeCode, private bool $unknownOutcome = false, private bool $canRetry = false, private ?string $providerError = null)
    {
        parent::__construct($safeCode);
    }

    public function errorCode(): string { return $this->safeCode; }
    public function uncertain(): bool { return $this->unknownOutcome; }
    public function retryable(): bool { return $this->canRetry; }
    public function providerErrorCode(): ?string { return $this->providerError; }
}
