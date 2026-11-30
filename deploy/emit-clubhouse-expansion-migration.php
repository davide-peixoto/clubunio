<?php

if (PHP_SAPI !== 'cli' || ! in_array($argv[1] ?? '', ['clubunio_dev', 'clubunio_stage'], true)) exit(1);
$database = $argv[1];
$role = $database.'_app';
require dirname(__DIR__).'/vendor/autoload.php';
$names = ['2026_12_01_010010_clubhouse_menu_import', '2026_12_01_010020_clubhouse_requests',
    '2026_12_01_010030_clubhouse_request_notifications'];
echo str_replace('__DATABASE__', $database, <<<'SQL'
BEGIN;
SET LOCAL lock_timeout='5s';
SET LOCAL statement_timeout='60s';
SELECT pg_advisory_xact_lock(hashtext('__DATABASE__-clubhouse-expansion-v1'));
DO $$ BEGIN
 IF current_database()<>'__DATABASE__' OR current_user<>'postgres' THEN RAISE EXCEPTION 'Reviewed owner and database required'; END IF;
END $$;
SQL)."\n";
foreach ($names as $name) {
    echo "DO \$\$ BEGIN IF EXISTS(SELECT 1 FROM clubunio.migrations WHERE migration='{$name}') THEN RAISE EXCEPTION 'Already applied: {$name}'; END IF; END \$\$;\n";
    $migration = require dirname(__DIR__).'/database/clubunio/'.$name.'.php';
    echo str_replace('clubora.', 'clubunio.', $migration->sql())."\n";
    echo "INSERT INTO clubunio.migrations(migration,batch) SELECT '{$name}',COALESCE(MAX(batch),0)+1 FROM clubunio.migrations;\n";
}
echo str_replace('__ROLE__', $role, <<<'SQL'
GRANT SELECT,INSERT,UPDATE ON clubunio.clubhouse_menu_imports,clubunio.clubhouse_reservation_settings,clubunio.clubhouse_reservation_resources,clubunio.clubhouse_reservation_blocks,clubunio.clubhouse_requests,clubunio.clubhouse_notification_intents TO __ROLE__;
GRANT SELECT,INSERT ON clubunio.clubhouse_request_statuses,clubunio.clubhouse_request_events,clubunio.clubhouse_notification_recipients TO __ROLE__;
GRANT SELECT,INSERT,DELETE ON clubunio.clubhouse_push_capabilities TO __ROLE__;
GRANT USAGE,SELECT ON SEQUENCE clubunio.clubhouse_menu_imports_id_seq,clubunio.clubhouse_reservation_resources_id_seq,clubunio.clubhouse_reservation_blocks_id_seq,clubunio.clubhouse_requests_id_seq,clubunio.clubhouse_request_events_id_seq TO __ROLE__;
COMMIT;
SQL)."\n";
