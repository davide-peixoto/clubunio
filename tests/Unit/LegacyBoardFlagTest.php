<?php

namespace Tests\Unit;

use App\ClubUnio\Models\ClubFunction;
use App\ClubUnio\Services\LegacyBoardFlag;
use PHPUnit\Framework\TestCase;

class LegacyBoardFlagTest extends TestCase
{
    public function test_only_explicit_legacy_flags_are_mapped(): void
    {
        $this->assertTrue(LegacyBoardFlag::parse('J'));
        $this->assertFalse(LegacyBoardFlag::parse('N'));
        $this->assertSame('boolean', (new ClubFunction)->getCasts()['is_board']);
    }

    public function test_unknown_values_require_review_instead_of_guessing(): void
    {
        foreach ([null, '', 'Ja', 'Nein', 'j', true, 1] as $value) {
            try {
                LegacyBoardFlag::parse($value);
                $this->fail('Invalid legacy flag accepted');
            } catch (\UnexpectedValueException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
