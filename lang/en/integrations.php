<?php

return [
    'saferpay_preview' => [
        'title' => 'Simulate a Saferpay payment flow',
        'description' => 'Synthetic CHF 10.00 test: initialization, authorization and capture. No real payment, invoice booking or external connection.',
        'scenario' => 'Test scenario', 'start' => 'Run Saferpay simulation',
        'result' => 'Saferpay simulation completed: :status. No payment was made.',
        'steps' => ':count simulated API steps.',
        'connection_required' => 'Enable a Saferpay simulation connection for this club first.',
        'scenarios' => ['initialized' => 'Initialized', 'authorized' => 'Authorized', 'captured' => 'Captured',
            'already_captured' => 'Already captured', 'pending' => 'Pending', 'cancelled' => 'Cancelled', 'failed' => 'Failure'],
    ],
    'preview_title' => 'Simulate a RaiseNow payment flow',
    'preview_description' => 'Synthetic CHF 10.00 test. No real payment, invoice booking or external connection.',
    'preview_scenario' => 'Test scenario', 'preview_start' => 'Run simulation',
    'preview_result' => 'Simulation completed: :status. No payment was made.',
    'preview_connection_required' => 'Enable a RaiseNow simulation connection for this club first.',
    'scenarios' => ['pending' => 'Pending', 'redirect' => 'Redirect', 'succeeded' => 'Success', 'failed' => 'Failure'],
    'title' => 'Integrations', 'intro' => 'Manage connections and capabilities centrally for each club.',
    'simulation_only' => 'DEV simulation: no real payments or external bookings. Ready means configured for simulations only.',
    'status' => 'Status', 'disabled' => 'Disabled', 'ready' => 'Simulation ready', 'save' => 'Save',
    'saved' => 'Connection saved.', 'back' => 'Back to club administration', 'capabilities' => 'Planned capabilities',
    'accounting' => 'Accounting', 'payments' => 'Payments', 'reason' => 'Reason for change',
    'migration_required' => 'The integration database must be set up first.',
    'features' => ['payment_incoming_read' => 'Review incoming payments', 'payment_checkout_create' => 'Simulate checkout', 'payment_read' => 'Review payment status', 'accounting_invoice_create_draft' => 'Transfer invoice draft', 'accounting_invoice_read' => 'Read invoice status'],
];
