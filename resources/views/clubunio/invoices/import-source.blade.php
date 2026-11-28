@php
    $sourceValue = static function ($value): string {
        if ($value === null) {
            return trans('bexio_invoice_import.not_available');
        }
        if (is_array($value) || is_object($value) || is_bool($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE);
        }

        return strip_tags((string) $value);
    };
    $sourceAmount = static function ($cents) use ($source): string {
        if (($source->currency ?? null) !== 'CHF' || (!is_int($cents) && !is_string($cents))
            || !preg_match('/^-?[0-9]+$/D', (string) $cents)) {
            return trans('bexio_invoice_import.not_available');
        }
        $negative = str_starts_with((string) $cents, '-');
        $digits = ltrim(ltrim((string) $cents, '-'), '0');
        $digits = str_pad($digits, 3, '0', STR_PAD_LEFT);

        return 'CHF '.($negative && trim($digits, '0') !== '' ? '-' : '')
            .substr($digits, 0, -2).'.'.substr($digits, -2);
    };
    $positions = $source->positions ?? null;
    if (is_string($positions)) {
        $positions = strlen($positions) <= 2097152 ? json_decode($positions, true, 64) : null;
    }
    $validPositions = is_array($positions) && array_is_list($positions) && count($positions) <= 1000
        && count(array_filter($positions, 'is_array')) === count($positions);
@endphp
<div class="space-y-6 min-w-0">
    <dl class="grid gap-3 sm:grid-cols-2">
        @foreach(['document_nr', 'issued_on', 'due_on', 'currency', 'total_cents', 'remaining_cents', 'remote_status'] as $field)
            <div class="min-w-0 break-words">
                <dt class="font-medium">{{ trans('bexio_invoice_import.'.$field) }}</dt>
                <dd>{{ in_array($field, ['total_cents', 'remaining_cents'], true) ? $sourceAmount($source->$field ?? null) : $sourceValue($source->$field ?? null) }}</dd>
            </div>
        @endforeach
    </dl>
    <h3 class="font-semibold">{{ trans('bexio_invoice_import.original_positions') }}</h3>
    @if(!$validPositions)
        <p role="status">{{ trans('bexio_invoice_import.positions_unavailable') }}</p>
    @else
        <ol class="space-y-6" aria-label="{{ trans('bexio_invoice_import.original_positions') }}">
            @forelse($positions as $index => $position)
                <li class="min-w-0">
                    <h4 class="font-medium">{{ trans('bexio_invoice_import.position', ['number' => $index + 1]) }}</h4>
                    <div class="overflow-x-auto">
                        <table class="cu-admin-journal w-full text-left text-sm">
                            <thead><tr>
                                <th scope="col">{{ trans('bexio_invoice_import.provider_field') }}</th>
                                <th scope="col">{{ trans('bexio_invoice_import.provider_value') }}</th>
                            </tr></thead>
                            <tbody>
                            @foreach($position as $field => $value)
                                <tr>
                                    <th scope="row" class="align-top break-all">{{ $sourceValue($field) }}</th>
                                    <td class="whitespace-pre-wrap break-all">{{ $sourceValue($value) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </li>
            @empty
                <li>{{ trans('bexio_invoice_import.no_positions') }}</li>
            @endforelse
        </ol>
    @endif
</div>
