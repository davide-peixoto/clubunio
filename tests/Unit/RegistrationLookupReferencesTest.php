<?php

namespace Tests\Unit;

use App\ClubUnio\Services\RegistrationLookupReferences as References;
use LogicException;
use PHPUnit\Framework\TestCase;

final class RegistrationLookupReferencesTest extends TestCase
{
    private function catalogs(int $offset = 0): array
    {
        return ['countries' => [['id' => 43 + $offset, 'code' => 'CH', 'iso3' => 'CHE'], ['id' => 190 + $offset, 'code' => 'RS', 'iso3' => 'SRB']],
            'genders' => [['id' => 2 + $offset, 'code' => 'F']], 'billing_recipients' => [['id' => 3 + $offset, 'code' => 'V']]];
    }

    public function test_restores_exact_semantics_and_preserves_every_other_value(): void
    {
        $data = ['country_id' => 43, 'nationality_id' => 190, 'gender_id' => 2, 'billing_recipient_id' => 3,
            'representatives' => [['name' => 'Synthetic', 'client_key' => 'keep']], 'billing_recipient_key' => 'representative:keep',
            'notes' => 'Unchanged free text', 'ahv' => 'synthetic'];
        $result = References::recover($data, $this->catalogs(), $this->catalogs(500));
        self::assertSame(array_replace($data, ['country_id' => 543, 'nationality_id' => 690, 'gender_id' => 502, 'billing_recipient_id' => 503]), $result);
        self::assertSame($result, References::recover($result, $this->catalogs(), $this->catalogs(500)));
    }

    public function test_valid_manual_selection_is_not_replaced_by_source_value(): void
    {
        self::assertSame(['country_id' => 690], References::recover(['country_id' => 690], $this->catalogs(), $this->catalogs(500)));
    }

    public function test_codes_not_numeric_offsets_determine_the_new_ids(): void
    {
        $target = $this->catalogs(); $target['countries'][0]['id'] = 8871; $target['countries'][1]['id'] = 991;
        self::assertSame(['country_id' => 8871, 'nationality_id' => 991], References::recover(['country_id' => 43, 'nationality_id' => 190], $this->catalogs(), $target));
    }

    public function test_unknown_source_fails_closed_without_a_partial_result(): void
    {
        $this->expectException(LogicException::class);
        References::recover(['country_id' => 43, 'nationality_id' => 9999], $this->catalogs(), $this->catalogs(500));
    }

    public function test_ambiguous_target_fails_closed(): void
    {
        $target = $this->catalogs(500); $duplicate = $target['countries'][0]; $duplicate['id'] = 909; $target['countries'][] = $duplicate;
        $this->expectException(LogicException::class);
        References::recover(['country_id' => 43], $this->catalogs(), $target);
    }

    public function test_mismatched_iso3_is_not_guessed(): void
    {
        $target = $this->catalogs(500); $target['countries'][0]['iso3'] = 'OTHER';
        $this->expectException(LogicException::class);
        References::recover(['country_id' => 43], $this->catalogs(), $target);
    }

    public function test_empty_values_remain_empty(): void
    {
        self::assertSame(['country_id' => null, 'gender_id' => ''], References::recover(['country_id' => null, 'gender_id' => ''], [], []));
    }

    public function test_import_rebases_all_references_and_rejects_unresolved_ones(): void
    {
        self::assertSame(['country_id' => 71, 'gender_id' => 89], References::rebase(['country_id' => 1, 'gender_id' => 2], fn ($table, $id) => $table === 'countries' ? 71 : 89));
        $this->expectException(LogicException::class);
        References::rebase(['country_id' => 1], fn () => null);
    }
}
