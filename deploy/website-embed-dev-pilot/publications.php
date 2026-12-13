<?php

declare(strict_types=1);

// These IDs and origins belong to the isolated DEV fixture database and browser probe.
$base = ['tenant_id' => 1, 'frame_origins' => ['https://cms-pilot.test']];
$detail = '431ece0f0691463a91485691cd2e2735';

return [
    '395ba28b213c44d29d3e06203699705c' => $base + ['feed' => 'teams', 'team_links' => [3 => $detail]],
    $detail => $base + ['feed' => 'team-detail', 'team_id' => 3, 'staff_assignment_ids' => [1],
        'player_assignment_ids' => [1], 'fixture_ids' => [1], 'result_ids' => [2], 'sponsors' => ['DEV Sponsor']],
    '6220d88055f64ce8986aad2fcdd542a1' => $base + ['feed' => 'trainers', 'staff_assignment_ids' => [1]],
    'c15247ee7da24cb5be162d4526b8f209' => $base + ['feed' => 'board', 'function_assignment_ids' => [1]],
    '3cb1df6081234aedb851da1b2114d6fb' => $base + ['feed' => 'officials', 'function_assignment_ids' => [2]],
    '16099fa9da8e4311bbecdc92bcfae5f2' => $base + ['feed' => 'match-centre', 'fixture_ids' => [1], 'result_ids' => [2]],
];
