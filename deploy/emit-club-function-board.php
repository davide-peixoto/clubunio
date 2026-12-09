<?php

use App\ClubUnio\Services\LegacyBoardFlag;

// Offline owner SQL; never boots Laravel or opens a database connection.
$target = $argv[1] ?? '';
$mode = $argv[2] ?? '';
if (PHP_SAPI !== 'cli' || ! in_array($target, ['clubunio_dev', 'clubunio_stage', 'clubunio_prod'], true)
    || ! in_array($mode, ['schema', 'backfill', 'preview'], true)) {
    exit(1);
}
require dirname(__DIR__).'/vendor/autoload.php';
$migrationName = '2026_11_30_030010_club_function_board';
$sql = "BEGIN;\nSET LOCAL lock_timeout='5s';\nSET LOCAL statement_timeout='30s';\n";
$sql .= "DO \$guard\$ BEGIN IF current_database()<>'$target' OR current_user<>'postgres' THEN RAISE EXCEPTION 'Unexpected owner target'; END IF; END \$guard\$;\n";
if ($mode === 'schema') {
    $migration = require dirname(__DIR__).'/database/clubunio/'.$migrationName.'.php';
    $sql .= str_replace('clubora.', 'clubunio.', $migration->sql())."\n";
    $sql .= "INSERT INTO clubunio.migrations(migration,batch) SELECT '$migrationName',COALESCE(MAX(batch),0)+1 FROM clubunio.migrations;\nCOMMIT;\n";
    echo $sql;
    exit;
}
$path = $argv[3] ?? '';
$hash = $argv[4] ?? '';
$slug = $argv[5] ?? '';
$actor = $argv[6] ?? '';
if (! preg_match('/^[a-f0-9]{64}$/D', $hash) || ! is_file($path) || ! hash_equals($hash, hash_file('sha256', $path))
    || ! preg_match('/^[a-z0-9-]+$/D', $slug) || ! filter_var($actor, FILTER_VALIDATE_EMAIL)) {
    throw new LogicException('Pinned source, tenant slug and explicit audit actor required');
}
$source = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
$rows = [];
foreach ($source as $row) {
    $id = filter_var($row['FunktionsID'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (! $id || isset($rows[$id]) || ! is_string($row['Bezeichnung'] ?? null)) {
        throw new LogicException('Invalid or duplicate legacy function');
    }
    $rows[$id] = ['legacy_id' => $id, 'name' => $row['Bezeichnung'],
        'is_board' => LegacyBoardFlag::parse($row['Vorstand'] ?? null)];
}
if (! $rows) {
    throw new LogicException('Empty source');
}
$json = json_encode(array_values($rows), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
$actorJson = json_encode($actor, JSON_THROW_ON_ERROR);
if (str_contains($json.$actorJson, '$payload$') || str_contains($json.$actorJson, '$board$')) {
    throw new LogicException('Reserved payload delimiter');
}
$count = count($rows);
$sql .= <<<SQL
DO \$board\$
DECLARE tenant bigint; actor bigint; item record; current_row record; marker text; changed integer := 0;
BEGIN
 SELECT id INTO STRICT tenant FROM clubunio.tenants WHERE slug='$slug';
 PERFORM pg_advisory_xact_lock(hashtext('club-function-board-v1'),tenant::integer);
 marker := 'club-function-board-v1:' || tenant;
 IF EXISTS(SELECT 1 FROM clubunio.imports WHERE name=marker) THEN
   RAISE NOTICE 'Board flags already imported; preserve manual changes'; RETURN;
 END IF;
 SELECT a.id INTO STRICT actor FROM clubunio.accounts a
 JOIN clubunio.tenant_accounts ta ON ta.account_id=a.id AND ta.tenant_id=tenant
 WHERE a.username=(\$payload\$$actorJson\$payload\$::jsonb #>> '{}') AND a.active;
 IF (SELECT count(*) FROM clubunio.club_functions WHERE tenant_id=tenant AND legacy_id IS NOT NULL)<>$count
 THEN RAISE EXCEPTION 'Legacy function coverage mismatch'; END IF;
 FOR item IN SELECT * FROM jsonb_to_recordset(\$payload\$$json\$payload\$::jsonb) AS s(legacy_id bigint,name text,is_board boolean) LOOP
   SELECT * INTO STRICT current_row FROM clubunio.club_functions
    WHERE tenant_id=tenant AND legacy_id=item.legacy_id FOR UPDATE;
   IF current_row.name<>item.name OR current_row.revision<>1 OR current_row.is_board
    THEN RAISE EXCEPTION 'Review changed function before backfill: %',item.legacy_id; END IF;
   UPDATE clubunio.club_functions SET is_board=item.is_board,revision=revision+1,updated_at=CURRENT_TIMESTAMP
    WHERE tenant_id=tenant AND id=current_row.id;
   INSERT INTO clubunio.object_changes(tenant_id,actor_id,object_type,object_id,before_value,after_value)
    VALUES(tenant,actor,'club_functions',current_row.id,
      jsonb_build_object('is_board',current_row.is_board,'revision',current_row.revision),
      jsonb_build_object('is_board',item.is_board,'revision',current_row.revision+1,
       'legacy_id',item.legacy_id,'migration','club-function-board-v1','source_sha256','$hash'));
   changed:=changed+1;
 END LOOP;
 INSERT INTO clubunio.imports(name) VALUES(marker);
 RAISE NOTICE 'Board flags imported: %',changed;
END \$board\$;
SQL;
$sql .= $mode === 'preview' ? "\nROLLBACK;\n" : "\nCOMMIT;\n";
echo $sql;
