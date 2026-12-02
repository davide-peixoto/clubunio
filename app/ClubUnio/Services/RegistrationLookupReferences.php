<?php

namespace App\ClubUnio\Services;

use LogicException;

/** Embedded IDs require the same rebasing as relational foreign keys. */
final class RegistrationLookupReferences
{
    public const FIELDS = ['country_id' => 'countries', 'nationality_id' => 'countries',
        'gender_id' => 'genders', 'billing_recipient_id' => 'billing_recipients'];

    public static function rebase(array $details, callable $resolve): array
    {
        foreach (self::FIELDS as $field => $table) {
            if (! isset($details[$field]) || $details[$field] === '') continue;
            $id = filter_var($details[$field], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) throw new LogicException('Invalid embedded registration lookup');
            $resolved = $resolve($table, $id);
            if (! is_int($resolved) || $resolved < 1) throw new LogicException('Unresolved embedded registration lookup');
            $details[$field] = $resolved;
        }

        return $details;
    }

    public static function recover(array $details, array $source, array $target): array
    {
        return self::rebase($details, function (string $table, int $id) use ($source, $target): int {
            // A valid, possibly manually corrected target selection always wins.
            foreach ($target[$table] ?? [] as $row) if ((int) $row['id'] === $id) return $id;
            $old = array_values(array_filter($source[$table] ?? [], fn ($row) => (int) $row['id'] === $id));
            if (count($old) !== 1 || empty($old[0]['code'])) throw new LogicException('Missing original lookup evidence');
            $matches = array_values(array_filter($target[$table] ?? [], fn ($row) => $row['code'] === $old[0]['code']
                && ($table !== 'countries' || $row['iso3'] === $old[0]['iso3'])));
            if (count($matches) !== 1) throw new LogicException('Missing or ambiguous target lookup');

            return (int) $matches[0]['id'];
        });
    }
}
