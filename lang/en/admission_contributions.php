<?php
return [
    'title' => 'Contribution on joining', 'policy' => 'Joining contributions per season', 'approve' => 'Explicitly approve contribution',
    'mode_label' => 'Contribution decision', 'percentage' => 'Percentage', 'fixed_amount' => 'Fixed amount (CHF)', 'partner' => 'Partner club',
    'reduced_from' => 'Reduced contribution for entries on or after', 'reduced_percent' => 'Reduced percentage', 'family_mode' => 'Family discount and joining reduction',
    'strongest' => 'Apply only the more favourable rule', 'combine' => 'Also deduct the family discount', 'pending' => 'Contribution approval pending', 'approved' => 'Contribution decision approved',
    'mode' => ['standard' => 'Season rule (100% / reduced joining fee)', 'percentage' => 'Individual percentage', 'fixed' => 'Individual fixed amount', 'cooperation' => 'Cooperation: no contribution'],
    'errors' => ['invalid_cutoff' => 'The cutoff date must fall within the selected season.', 'stale' => 'The contribution basis has changed. Please review again.',
        'invalid_fields' => 'These contribution fields are not allowed.', 'license_pending' => 'Confirm the licence or explicitly record that it is not required before approving the contribution.',
        'already_invoiced' => 'A contribution has already been invoiced. It remains unchanged; use the existing invoice decision for adjustments.',
        'snapshot_missing' => 'The original approved contribution evidence is missing. Please review the invoice; nothing will be recalculated.',
        'snapshot_mismatch' => 'The contribution invoice does not match its original approved contribution evidence. Please review before release or transfer.',
        'ambiguous_admission' => 'Multiple admissions exist for this member in this season. Please review first.', 'approval_pending' => 'The season-specific contribution decision requires explicit approval.',
        'exempt_complete' => 'No contribution is due. The decision is recorded; no zero-value invoice is created.', 'fixed_exceeds_base' => 'The fixed amount exceeds the regular contribution. Please review the contribution decision.'],
];
