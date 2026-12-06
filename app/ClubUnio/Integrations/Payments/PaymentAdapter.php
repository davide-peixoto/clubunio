<?php

namespace App\ClubUnio\Integrations\Payments;

interface PaymentAdapter
{
    public function id(): string;

    public function documentation(): string;

    public function request(array $context): ?array;

    public function fixture(array $context): ?array;

    public function normalize(array $snapshot): array;
}
