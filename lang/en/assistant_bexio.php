<?php

return [
    'title' => 'Full Bexio reconciliation',
    'scope' => 'Explicitly enabled environments and verified Bexio companies only. Checks recipient fields, all positions, currency, tax and amount. No invoice issue, email or payment.',
    'environment' => 'This transfer path is not enabled for this environment or club.',
    'claim_exists' => 'A transfer claim already exists. Reconcile by reading only; never create again.',
    'no_claim' => 'No claim from this transfer path exists for this invoice.',
    'changed' => 'Invoice, calculation inputs or connection changed. Check again.',
    'recipient_changed' => 'Bexio recipient fields do not match the confirmed local mapping.',
    'transaction' => 'External transfer requires a durably recorded execution claim.',
    'incomplete' => 'The search is incomplete. Recreating the invoice remains blocked.',
    'attention' => 'Transfer not fully confirmed. Read and reconcile the existing claim; never create again.',
    'state' => ['verified' => 'Recipient, positions and amount confirmed', 'mismatch' => 'Mismatch detected',
        'uncertain' => 'Outcome uncertain; reconcile by reading only', 'unresolved' => 'Not uniquely found; never create again',
        'local_changed' => 'Local state changed; previous verification invalid'],
    'mismatch' => ['identity' => 'Invoice identity', 'recipient' => 'Invoice recipient', 'currency' => 'Currency',
        'tax' => 'Tax mode', 'status' => 'Bexio draft status', 'dates' => 'Invoice dates', 'amount' => 'Amount, tax or rounding', 'positions' => 'Invoice positions'],
];
