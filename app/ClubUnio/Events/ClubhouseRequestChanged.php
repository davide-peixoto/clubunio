<?php

namespace App\ClubUnio\Events;

final class ClubhouseRequestChanged
{
    public function __construct(
        public readonly int $tenantId,
        public readonly int $requestId,
        public readonly string $operation,
        public readonly ?int $actorId,
    ) {}
}
