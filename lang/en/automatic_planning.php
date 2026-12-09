<?php

return [
    'action' => 'Automatic team planning',
    'enabled' => 'Plan training sessions and SFV matches automatically',
    'delegation' => 'Automation uses your current team permissions. Manual changes are preserved.',
    'conflict' => 'Automatic team planning has changed. Please reload.',
    'replay_conflict' => 'This command key has already been used for a different change.',
    'unavailable' => 'Automatic team planning has not been enabled yet.',
    'identity' => 'The delegated identity has no current permissions for this team.',
    'range' => 'The date range or number of events exceeds the approved limit.',
    'review' => 'An existing or manually changed event is preserved and requires review.',
    'plan_missing' => 'A valid active summer, winter or indoor training plan is missing.',
    'training_title' => 'Training',
    'command_description' => 'Run automatic team planning using the stored delegated identity',
    'command_target' => 'Specify a club and team/season or select the bounded run with --all.',
];
