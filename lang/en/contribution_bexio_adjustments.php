<?php

return [
    'disabled' => 'Bexio contribution adjustments are not enabled for this club.',
    'forbidden' => 'Current contribution, invoice and Bexio permissions are required.',
    'transaction' => 'Provider operations must run outside database transactions.',
    'unmapped' => 'No unambiguous local dispatch and position mapping is available.',
    'imported' => 'Imported invoices cannot be adjusted by this workflow.',
    'positions' => 'Only one active contribution position is supported.',
    'financial' => 'Payments, credits, financial actions or tax prevent this adjustment.',
    'changed' => 'The invoice, calculation, connection or selection has changed. Review it again.',
    'remote' => 'The provider draft does not exactly match the reviewed invoice.',
    'unavailable' => 'The provider could not be verified. No further write will be attempted.',
    'token' => 'A current, independently connected Bexio token is required. Refresh the connection separately.',
    'pending' => 'An unresolved adjustment already exists for this invoice.',
    'uncertain' => 'The provider result is uncertain. Reconcile by reading; do not submit again.',
    'ready' => 'The verified sandbox draft can be adjusted.',
    'confirmation' => 'Confirm the reviewed calculation before preparing an adjustment.',
    'discount_details' => '<br>Gross CHF :gross / Discount CHF :discount / Total CHF :net',
];
