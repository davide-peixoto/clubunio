<?php

return [
    'in_progress' => 'An automatic accounting transfer exists for this expense.',
    'bexio_bank_account' => 'The expense must specify a valid active recipient bank account for the Bexio draft.',
    'bexio_payment_address' => 'The payment details on the Bexio draft require a complete recipient address.',
    'states' => [
        'queued' => 'Accounting transfer queued',
        'sending' => 'Accounting transfer started',
        'checking' => 'Checking the accounting transfer',
        'attention' => 'Review the accounting transfer',
        'paid' => 'Accounting reconciliation complete',
    ],
];
