<?php

// Offline owner compiler: no environment file, credentials or application bootstrap.
if (PHP_SAPI !== 'cli' || ! in_array($argv[1] ?? '', ['dev', 'stage'], true)) exit(2);
require dirname(__DIR__).'/vendor/autoload.php';
$target = $argv[1];
$database = 'clubunio_'.$target;
$migration = '2026_12_01_070010_material_inventory';
$object = require dirname(__DIR__).'/database/clubunio/'.$migration.'.php';
$ddl = $object->sql();
preg_match_all('/CREATE TABLE(?: IF NOT EXISTS)?\s+clubora\.([a-z_]+)/i', $ddl, $matches);
$tables = array_values(array_unique($matches[1]));
if (! $tables) throw new LogicException('No inventory tables found');
foreach ($tables as $table) {
    if (! str_starts_with($table, 'inventory_')) throw new LogicException('Unexpected table ownership');
}
echo "BEGIN;\nSET LOCAL lock_timeout='5s';\nSET LOCAL statement_timeout='90s';\n";
echo "SELECT pg_advisory_xact_lock(hashtext('material-inventory-{$database}'));\n";
echo "DO \$\$ BEGIN IF current_database()<>'{$database}' OR current_user<>'postgres' THEN RAISE EXCEPTION 'Exact target owner required'; END IF;";
echo " IF EXISTS(SELECT 1 FROM clubunio.migrations WHERE migration='{$migration}') THEN RAISE EXCEPTION 'Already applied'; END IF; END \$\$;\n";
echo str_replace('clubora.', 'clubunio.', $ddl)."\n";
foreach ($tables as $table) {
    echo "GRANT SELECT,INSERT,UPDATE ON clubunio.{$table} TO clubunio_{$target}_app;\n";
    echo "DO \$\$ DECLARE seq text; BEGIN IF EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema='clubunio' AND table_name='{$table}' AND column_name='id') THEN seq:=pg_get_serial_sequence('clubunio.{$table}','id'); IF seq IS NOT NULL THEN EXECUTE format('GRANT USAGE,SELECT ON SEQUENCE %s TO clubunio_{$target}_app',seq); END IF; END IF; END \$\$;\n";
}
echo "INSERT INTO clubunio.migrations(migration,batch) SELECT '{$migration}',COALESCE(MAX(batch),0)+1 FROM clubunio.migrations;\nCOMMIT;\n";
