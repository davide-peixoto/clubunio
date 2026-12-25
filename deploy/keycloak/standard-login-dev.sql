-- Offline DEV switch. Run with psql -X -v ON_ERROR_STOP=1 -v revert=false (true restores Glassy).
BEGIN;
CREATE TEMP TABLE login_targets (client_name text PRIMARY KEY, glass text, standard text) ON COMMIT DROP;
INSERT INTO login_targets VALUES
    ('clubunio-platform-dev', 'clubunio-glass-dev', 'clubunio-standard'),
    ('clubunio-verein-dev', 'clubunio-glass-dev', 'clubunio-standard'),
    ('clubunio-sv-sissach-dev', 'sv-sissach-glass-dev', 'sv-sissach-standard');

\if :revert
UPDATE login_targets SET (glass, standard) = (standard, glass);
\endif

DO $switch$
DECLARE
    updated integer;
BEGIN
    UPDATE client_attributes AS a SET value = t.standard
    FROM client AS c
    JOIN realm AS r ON r.id = c.realm_id
    JOIN login_targets AS t ON t.client_name = c.client_id
    WHERE r.name = 'clubunio' AND a.client_id = c.id
        AND a.name = 'login_theme' AND a.value = t.glass;
    GET DIAGNOSTICS updated = ROW_COUNT;
    IF updated <> 3 THEN
        RAISE EXCEPTION 'Unexpected DEV theme assignments. No changes applied.';
    END IF;
END $switch$;
COMMIT;
