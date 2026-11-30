<?php

// Offline owner-DDL only. No environment, runtime bootstrap or database connection.
$target = $argv[1] ?? '';
if (PHP_SAPI !== 'cli' || ! in_array($target, ['clubunio_dev', 'clubunio_requirements_qa_20261130', 'clubunio_requirements_qa_20261130_v2', 'clubunio_billing_qa_20261130'], true)) { exit(1); }
$verifyGrants = ($argv[3] ?? '') === '--verify-grants-only';
if (count($argv) > 4 || (isset($argv[3]) && (! $verifyGrants || $target !== 'clubunio_requirements_qa_20261130_v2'))) { exit(1); }
require dirname(__DIR__).'/vendor/autoload.php';
$packages = [
    'representatives' => '2026_11_30_020010_member_representatives',
    'chat' => '2026_11_30_020020_club_chat_groups',
    'contributions' => '2026_11_30_020030_contribution_basis',
    'events' => '2026_11_30_020040_event_eligibility',
    'material' => '2026_11_30_020050_team_material',
    'automatic-planning' => '2026_11_30_020060_automatic_team_planning',
    'representative-billing' => '2026_11_30_020070_representative_billing',
];
$selected = explode(',', $argv[2] ?? '');
if (! $selected || count($selected) !== count(array_unique($selected)) || array_diff($selected, array_keys($packages))) { exit(1); }
$statements = [];
$tables = [];
$sequences = [];
foreach ($selected as $package) {
    $name = $packages[$package];
    $migration = require dirname(__DIR__).'/database/clubunio/'.$name.'.php';
    if (! method_exists($migration, 'sql')) { throw new LogicException('Offline SQL method required for '.$package); }
    $sql = str_replace('clubora.', 'clubunio.', $migration->sql());
    if (preg_match('/(?:DROP\s+(?:SCHEMA|DATABASE)|GRANT\s+(?:ALL|CREATE)|ALTER\s+ROLE)/i', $sql)) {
        throw new LogicException('Unexpected privileged migration operation');
    }
    preg_match_all('/CREATE TABLE\s+clubunio\.([a-z_]+)\s*\(([^;]*);/s', $sql, $creates, PREG_SET_ORDER);
    foreach ($creates as $create) {
        $tables[] = 'clubunio.'.$create[1];
        if (preg_match('/\bid\s+(?:bigserial|bigint\s+GENERATED)/i', $create[2])) { $sequences[] = 'clubunio.'.$create[1].'_id_seq'; }
    }
    $statements[$name] = $sql;
}
echo "BEGIN;\nSET LOCAL lock_timeout='5s';\nSET LOCAL statement_timeout='45s';\n";
echo "SELECT pg_advisory_xact_lock(hashtext('clubunio-dev-club-requirements-20261130'));\n";
echo "DO \$\$ BEGIN IF current_database()<>'$target' OR current_user<>'postgres' THEN RAISE EXCEPTION 'Reviewed DEV or isolated QA owner only'; END IF;\n";
foreach (array_keys($statements) as $name) {
    if ($verifyGrants) {
        echo "IF NOT EXISTS(SELECT 1 FROM clubunio.migrations WHERE migration='$name') THEN RAISE EXCEPTION 'QA schema missing: $name'; END IF;\n";
    } else {
        echo "IF EXISTS(SELECT 1 FROM clubunio.migrations WHERE migration='$name') THEN RAISE EXCEPTION 'Already applied: $name'; END IF;\n";
    }
}
echo "END \$\$;\n";
if (! $verifyGrants) {
    foreach ($statements as $name => $sql) {
        echo rtrim($sql, ";\n\r").";\n";
        echo "INSERT INTO clubunio.migrations(migration,batch) SELECT '$name',COALESCE(MAX(batch),0)+1 FROM clubunio.migrations;\n";
    }
} else {
    foreach (array_unique($tables) as $table) {
        if (str_ends_with($table, '_events') || str_ends_with($table, '_commands')) {
            echo 'GRANT UPDATE,DELETE ON '.$table." TO clubunio_dev_app;\n";
        }
    }
}
foreach (array_unique($tables) as $table) {
    echo 'REVOKE ALL ON '.$table." FROM clubunio_dev_app;\n";
    $rights = str_ends_with($table, '_events') || str_ends_with($table, '_commands') ? 'SELECT,INSERT' : 'SELECT,INSERT,UPDATE';
    if (in_array($table, ['clubunio.event_eligibility_targets', 'clubunio.chat_board_functions'], true)) { $rights .= ',DELETE'; }
    echo 'GRANT '.$rights.' ON '.$table." TO clubunio_dev_app;\n";
}
if ($sequences) {
    echo 'REVOKE ALL ON SEQUENCE '.implode(',', array_unique($sequences))." FROM clubunio_dev_app;\n";
    echo 'GRANT USAGE,SELECT ON SEQUENCE '.implode(',', array_unique($sequences))." TO clubunio_dev_app;\n";
}
echo "DO \$\$ BEGIN\n";
foreach (array_unique($tables) as $table) {
    if (str_ends_with($table, '_events') || str_ends_with($table, '_commands')) {
        echo "IF has_table_privilege('clubunio_dev_app','$table','UPDATE') OR has_table_privilege('clubunio_dev_app','$table','DELETE') THEN RAISE EXCEPTION 'Audit role must be append-only'; END IF;\n";
    }
}
echo "END \$\$;\n";
echo $verifyGrants ? "ROLLBACK;\n" : "COMMIT;\n";
