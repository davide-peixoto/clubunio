<?php

namespace App\ClubUnio\Services;

final class BexioConnectionCheckFailed extends \RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('Bexio connection verification failed', 409);
    }
}
