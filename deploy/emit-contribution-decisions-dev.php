<?php

// Offline compiler: exact DEV owner only, no application bootstrap or credentials.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== 'clubunio_dev') exit(2);
$name = '2026_12_01_050010_contribution_bexio_adjustments';
$source = file_get_contents(dirname(__DIR__).'/database/clubunio/'.$name.'.php');
if (! preg_match("~<<<'SQL'\\R(.*?)\\RSQL;~s", $source, $match)) {
    throw new LogicException('Expected one static SQL block');
}
echo <<<'SQL'
BEGIN;
SET LOCAL lock_timeout='5s';
SET LOCAL statement_timeout='60s';
SELECT pg_advisory_xact_lock(hashtext('clubunio_dev-contribution-decisions-20261201'));
DO $$ BEGIN
 IF current_database()<>'clubunio_dev' OR current_user<>'postgres' THEN RAISE EXCEPTION 'Exact DEV owner required'; END IF;
 IF EXISTS(SELECT 1 FROM clubunio.migrations WHERE migration='2026_12_01_050010_contribution_bexio_adjustments') THEN RAISE EXCEPTION 'Already applied'; END IF;
END $$;
SQL;
echo "\n".str_replace('clubora.', 'clubunio.', $match[1])."\n";
echo <<<'SQL'
GRANT SELECT,INSERT,UPDATE ON clubunio.contribution_bexio_adjustments TO clubunio_dev_app;
GRANT SELECT,INSERT ON clubunio.contribution_bexio_adjustment_events TO clubunio_dev_app;
GRANT USAGE,SELECT ON SEQUENCE clubunio.contribution_bexio_adjustments_id_seq,clubunio.contribution_bexio_adjustment_events_id_seq TO clubunio_dev_app;
INSERT INTO clubunio.migrations(migration,batch) SELECT '2026_12_01_050010_contribution_bexio_adjustments',COALESCE(MAX(batch),0)+1 FROM clubunio.migrations;
COMMIT;
SQL;
echo "\n";
