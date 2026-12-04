<?php

return [
    'seasons' => 'Active contribution seasons',
    'audit' => 'Membership contribution audit',
    'coverage' => 'Checks active player assignments for this season. Counts apply to this page; further pages must be checked separately. Other members and Bexio reconciliation are not included.',
    'state' => ['existing' => 'Contribution invoice exists', 'exception' => 'Review required', 'exempt' => 'No positive contribution', 'missing' => 'Invoice draft missing'],
    'bexio' => 'Bexio invoice check',
    'invoice' => 'Invoice :id',
    'bexio_coverage' => 'Current status and amount reconciliation through the existing Bexio service. Does not fully verify all positions or recipients and does not apply status changes automatically.',
    'bexio_state' => ['not_linked' => 'No Bexio link; clarify transfer first', 'status_checked' => 'Status and amount checked against Bexio', 'failed' => 'Bexio check failed; manual review required', 'disabled' => 'Bexio reconciliation disabled', 'stale' => 'Invoice changed during the check; check again'],
];
