<?php

// Internal service targets only. Supply actual service holidays as local YYYY-MM-DD dates.
return [
    'timezone' => 'Europe/Zurich',
    'windows' => [['08:00', '12:00'], ['13:00', '17:00']],
    // Pilot closures, not a national or cantonal holiday calendar.
    'holidays' => ['2026-01-01', '2026-08-01', '2026-12-25', '2027-01-01', '2027-08-01', '2027-12-25'],
    'targets' => ['CU-P1' => 2, 'CU-P2' => 4, 'CU-P3' => 8, 'CU-P4' => 24],
    'issue_types' => [
        'CU-S01-SUPPORT', 'CU-S02-LOGIN', 'CU-S03-MEMBERS', 'CU-S04-TEAMS',
        'CU-S05-FINANCE', 'CU-S06-APP', 'CU-S07-CMS', 'CU-S08-API',
        'CU-S09-INCIDENT', 'CU-S10-SECURITY', 'CU-S11-FEATURE',
        'CU-S12-ONBOARDING', 'CU-S13-BILLING',
    ],
];
