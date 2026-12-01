<?php

// Offline, exact DEV owner DDL. Never boots the application or reads credentials.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== 'clubunio_dev') exit(2);
$root = dirname(__DIR__);
$names = ['2026_12_01_030010_platform_operations','2026_12_01_030011_owner_support',
    '2026_12_01_030020_platform_onboarding','2026_12_01_030030_platform_subscriptions',
    '2026_12_01_030040_platform_tenant_smtp'];
echo <<<'SQL'
BEGIN;
SET LOCAL lock_timeout='5s';
SET LOCAL statement_timeout='90s';
SELECT pg_advisory_xact_lock(hashtext('clubunio_dev-owner-platform-20261201'));
DO $$ BEGIN
 IF current_database()<>'clubunio_dev' OR current_user<>'postgres' THEN
   RAISE EXCEPTION 'Exact DEV database and owner required';
 END IF;
 IF to_regclass('clubunio.tenants') IS NULL OR to_regclass('clubunio.platform_admins') IS NULL THEN
   RAISE EXCEPTION 'Native ClubUnio schema required';
 END IF;
END $$;
SQL;
echo "\n";
foreach ($names as $name) {
    $source = file_get_contents($root.'/database/clubunio/'.$name.'.php');
    if (!preg_match("~<<<'SQL'\\R(.*?)\\RSQL[;)]~s", $source, $match)) {
        throw new LogicException('Expected one reviewed static migration SQL block: '.$name);
    }
    echo "DO \$\$ BEGIN IF EXISTS(SELECT 1 FROM clubunio.migrations WHERE migration='{$name}') THEN RAISE EXCEPTION 'Already applied: {$name}'; END IF; END \$\$;\n";
    $sql = str_replace(['clubora.','search_path=pg_catalog,clubora'],['clubunio.','search_path=pg_catalog,clubunio'],$match[1]);
    if (str_contains($sql,'clubora.')) throw new LogicException('Unadapted native schema');
    echo $sql."\n";
    echo "INSERT INTO clubunio.migrations(migration,batch) SELECT '{$name}',COALESCE(MAX(batch),0)+1 FROM clubunio.migrations;\n";
}
echo <<<'SQL'
GRANT SELECT,INSERT ON clubunio.platform_operation_records,clubunio.tenant_audit_actors,
 clubunio.platform_subscription_versions TO clubunio_dev_app;
GRANT SELECT,INSERT,UPDATE ON clubunio.owner_support_sessions,clubunio.platform_onboarding,
 clubunio.platform_imports,clubunio.platform_subscriptions,clubunio.platform_billing_previews,
 clubunio.platform_tenant_smtp TO clubunio_dev_app;
GRANT USAGE,SELECT ON SEQUENCE clubunio.platform_operation_records_id_seq,
 clubunio.platform_subscription_versions_id_seq,clubunio.platform_billing_previews_id_seq TO clubunio_dev_app;
REVOKE ALL ON clubunio.platform_operation_records,clubunio.owner_support_sessions,
 clubunio.tenant_audit_actors,clubunio.platform_onboarding,clubunio.platform_imports,
 clubunio.platform_subscriptions,clubunio.platform_subscription_versions,
 clubunio.platform_billing_previews,clubunio.platform_tenant_smtp FROM PUBLIC;
COMMIT;
SQL;
echo "\n";
