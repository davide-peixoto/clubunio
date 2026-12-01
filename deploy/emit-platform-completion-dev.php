<?php
// Exact offline DEV-only DDL, never boots an application or reads credentials.
if (PHP_SAPI!=='cli' || ($argv[1]??'')!=='clubunio_dev') exit(2);
$root=dirname(__DIR__);
$names=['2026_12_01_040010_platform_monitoring','2026_12_01_040020_platform_provisioning'];
echo <<<'SQL'
BEGIN;
SET LOCAL lock_timeout='5s';
SET LOCAL statement_timeout='90s';
SELECT pg_advisory_xact_lock(hashtext('clubunio_dev-platform-completion-20261201'));
DO $$ BEGIN
 IF current_database()<>'clubunio_dev' OR current_user<>'postgres' THEN RAISE EXCEPTION 'Exact DEV owner target required'; END IF;
 IF to_regclass('clubunio.tenants') IS NULL OR to_regclass('clubunio.accounts') IS NULL THEN RAISE EXCEPTION 'Native schema required'; END IF;
END $$;
SQL;
echo "\n";
foreach($names as $name){
    $source=file_get_contents($root.'/database/clubunio/'.$name.'.php');
    if(!preg_match("~<<<'SQL'\\R(.*?)\\RSQL;~s",$source,$match))throw new LogicException('Static DDL block required');
    echo "DO \$\$ BEGIN IF EXISTS(SELECT 1 FROM clubunio.migrations WHERE migration='{$name}') THEN RAISE EXCEPTION 'Already applied: {$name}'; END IF; END \$\$;\n";
    echo str_replace('clubora.','clubunio.',$match[1])."\n";
    echo "INSERT INTO clubunio.migrations(migration,batch) SELECT '{$name}',COALESCE(MAX(batch),0)+1 FROM clubunio.migrations;\n";
}
echo <<<'SQL'
GRANT SELECT,INSERT,DELETE ON clubunio.platform_monitor_batches,clubunio.platform_monitor_samples TO clubunio_dev_app;
GRANT SELECT,INSERT,UPDATE ON clubunio.platform_monitor_states,clubunio.platform_monitor_alerts TO clubunio_dev_app;
GRANT SELECT,INSERT ON clubunio.platform_monitor_notifications TO clubunio_dev_app;
GRANT USAGE,SELECT ON SEQUENCE clubunio.platform_monitor_samples_id_seq,clubunio.platform_monitor_alerts_id_seq,clubunio.platform_monitor_notifications_id_seq TO clubunio_dev_app;
GRANT SELECT,INSERT,UPDATE ON clubunio.platform_domain_plans,clubunio.platform_domain_jobs,clubunio.platform_provider_checks TO clubunio_dev_app;
COMMIT;
SQL;
echo "\n";
