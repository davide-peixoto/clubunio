<?php

return [
    'seasons' => 'Active contribution seasons',
    'audit' => 'Membership contribution audit',
    'coverage' => 'Checks active player assignments for this season. Counts apply to this page; further pages must be checked separately. Other members and Bexio reconciliation are not included.',
    'state' => ['existing' => 'Contribution invoice exists', 'exception' => 'Review required', 'exempt' => 'No positive contribution', 'missing' => 'Invoice draft missing'],
    'bexio' => 'Bexio invoice check',
    'erpnext' => 'ERPNext invoice check',
    'erpnext_coverage' => 'Reads the status, amount and available outstanding balance of the linked ERPNext invoice and updates the local reconciliation.',
    'erpnext_effect' => 'Once confirmed, ClubUnio creates or verifies one draft on the club’s ERPNext site.',
    'erpnext_draft_unavailable' => 'The ERPNext draft workflow is unavailable for this invoice.',
    'erpnext_draft_stale' => 'The invoice, recipient or ERPNext binding has changed. Prepare the proposal again.',
    'invoice' => 'Invoice :id',
    'bexio_coverage' => 'Current status and amount reconciliation through the existing Bexio service. Does not fully verify all positions or recipients and does not apply status changes automatically.',
    'bexio_state' => ['not_linked' => 'No Bexio link; clarify transfer first', 'status_checked' => 'Status and amount checked against Bexio', 'failed' => 'Bexio check failed; manual review required', 'disabled' => 'Bexio reconciliation disabled', 'stale' => 'Invoice changed during the check; check again'],
];
