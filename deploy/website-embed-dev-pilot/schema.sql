\set ON_ERROR_STOP on
BEGIN;
CREATE SCHEMA clubora;
SET LOCAL search_path TO clubora;

CREATE TABLE tenants (id bigint PRIMARY KEY, slug text NOT NULL, facility_planning_mode text NOT NULL);
CREATE TABLE tenant_settings (id bigint PRIMARY KEY, tenant_id bigint, area text, key text, enabled boolean, encrypted_value text);
CREATE TABLE seasons (id bigint PRIMARY KEY, tenant_id bigint, name text, legacy_id bigint, active boolean);
CREATE TABLE teams (id bigint PRIMARY KEY, tenant_id bigint, name text, active boolean);
CREATE TABLE team_seasons (id bigint PRIMARY KEY, tenant_id bigint, season_id bigint, team_id bigint, active boolean);
CREATE TABLE training_options (id bigint PRIMARY KEY, tenant_id bigint, name text, category text, active boolean);
CREATE TABLE training_slots (id bigint PRIMARY KEY, tenant_id bigint, active boolean, website_visible boolean,
    team_season_id bigint, field_id bigint, weekday_id bigint, period_id bigint, starts_at text, ends_at text);
CREATE TABLE competitions (id bigint PRIMARY KEY, tenant_id bigint, active boolean, show_on_signage boolean,
    plays_on date, starts_at text, host_name text, guest_name text, field_id bigint);
CREATE TABLE social_results (competition_id bigint PRIMARY KEY, tenant_id bigint, fixture jsonb, host_score int, guest_score int);
CREATE TABLE member_statuses (id bigint PRIMARY KEY, ends_membership boolean);
CREATE TABLE members (id bigint PRIMARY KEY, tenant_id bigint, first_name text, last_name text, email text,
    archived_at timestamp, exit_date date, status_id bigint);
CREATE TABLE staff_functions (id bigint PRIMARY KEY, tenant_id bigint, name text, active boolean);
CREATE TABLE team_staff (id bigint PRIMARY KEY, tenant_id bigint, active boolean, team_season_id bigint,
    member_id bigint, staff_function_id bigint);
CREATE TABLE team_players (id bigint PRIMARY KEY, tenant_id bigint, active boolean, team_season_id bigint, member_id bigint);
CREATE TABLE club_functions (id bigint PRIMARY KEY, tenant_id bigint, active boolean, legacy_id bigint, name text, is_board boolean);
CREATE TABLE member_functions (id bigint PRIMARY KEY, tenant_id bigint, active boolean, member_id bigint, club_function_id bigint);

INSERT INTO tenants VALUES (1, 'synthetic-website-dev', 'neutral'), (2, 'synthetic-unpublished-dev', 'neutral');
INSERT INTO tenant_settings VALUES (1, 1, 'general', 'SaisonID', true, :'season_setting'),
    (2, 1, 'general', 'SIGNAGE_PERIOD_ID', true, :'period_setting');
INSERT INTO seasons VALUES (2, 1, 'DEV-Pilotsaison', NULL, true), (22, 2, 'Unveröffentlichte Saison', NULL, true);
INSERT INTO teams VALUES (3, 1, 'FC Musterstadt', true), (31, 2, 'Unveröffentlichte Mannschaft', true);
INSERT INTO team_seasons VALUES (4, 1, 2, 3, true), (44, 2, 22, 31, true);
INSERT INTO training_options VALUES (7, 1, 'DEV-Trainingsplan', 'period', true),
    (8, 1, 'Musterplatz', 'field', true), (9, 1, 'Mittwoch', 'weekday', true);
INSERT INTO training_slots VALUES (1, 1, true, true, 4, 8, 9, 7, '18:00', '19:30'),
    (2, 1, true, false, 4, 8, 9, 7, '22:15', '23:00');
INSERT INTO competitions VALUES (1, 1, true, true, (now() AT TIME ZONE 'Europe/Zurich')::date + 14,
    '14:30', 'FC Musterstadt', 'FC Beispiel', 8),
    (2, 1, true, true, (now() AT TIME ZONE 'Europe/Zurich')::date - 2, '15:00', 'FC Musterstadt', 'FC Demo', 8);
INSERT INTO social_results SELECT id, tenant_id, jsonb_build_object('id', id, 'date', plays_on, 'time', starts_at,
    'home', host_name, 'away', guest_name, 'place', 'Musterplatz'), 3, 1 FROM competitions WHERE id = 2;
INSERT INTO members VALUES (1, 1, 'Nina', 'Muster', 'synthetic-private@example.invalid', NULL, NULL, NULL),
    (2, 1, 'Sam', 'Beispiel', NULL, NULL, NULL, NULL), (3, 1, 'Mara', 'Demo', NULL, NULL, NULL, NULL),
    (4, 1, 'Nicht', 'Freigegeben', NULL, NULL, NULL, NULL), (5, 2, 'Fremde', 'Person', NULL, NULL, NULL, NULL);
INSERT INTO staff_functions VALUES (1, 1, 'Cheftrainerin', true);
INSERT INTO team_staff VALUES (1, 1, true, 4, 1, 1), (2, 1, true, 4, 4, 1);
INSERT INTO team_players VALUES (1, 1, true, 4, 2), (2, 1, true, 4, 4);
INSERT INTO club_functions VALUES (1, 1, true, NULL, 'Präsidium', true), (2, 1, true, NULL, 'Material', false);
INSERT INTO member_functions VALUES (1, 1, true, 1, 1), (2, 1, true, 3, 2);

GRANT USAGE ON SCHEMA clubora TO clubunio_website_reader;
GRANT SELECT ON ALL TABLES IN SCHEMA clubora TO clubunio_website_reader;
COMMIT;
