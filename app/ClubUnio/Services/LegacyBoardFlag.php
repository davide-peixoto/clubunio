<?php

namespace App\ClubUnio\Services;

final class LegacyBoardFlag
{
    public static function parse(mixed $value): bool
    {
        return match ($value) {
            'J' => true,
            'N' => false,
            default => throw new \UnexpectedValueException('Missing or unsupported legacy Vorstand value; explicit review required.'),
        };
    }
}
