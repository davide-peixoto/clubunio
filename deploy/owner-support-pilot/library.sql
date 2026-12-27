CREATE TABLE clubunio.help_library (
    surface text NOT NULL CHECK(surface IN ('web','app')),
    locale text NOT NULL CHECK(locale IN ('de','en')),
    guide_key varchar(100) NOT NULL CHECK(guide_key ~ '^[a-z0-9_-]+$'),
    revision integer NOT NULL CHECK(revision>0),
    position integer NOT NULL CHECK(position>0),
    payload jsonb NOT NULL CHECK(jsonb_typeof(payload)='object' AND payload ?& ARRAY['title','intro','steps','notes']
        AND jsonb_typeof(payload->'steps')='array' AND jsonb_typeof(payload->'notes')='array'),
    state text NOT NULL CHECK(state IN ('draft','pending','approved','published','withdrawn')),
    author_id bigint REFERENCES clubunio.accounts(id),
    reviewer_id bigint REFERENCES clubunio.accounts(id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY(surface,locale,guide_key,revision),
    CHECK ((revision=1 AND author_id IS NULL AND reviewer_id IS NULL AND state IN ('published','withdrawn'))
        OR (revision>1 AND author_id IS NOT NULL AND author_id IS DISTINCT FROM reviewer_id
            AND (state NOT IN ('approved','published') OR reviewer_id IS NOT NULL)))
);
CREATE UNIQUE INDEX help_library_live ON clubunio.help_library(surface,locale,guide_key) WHERE state='published';
CREATE UNIQUE INDEX help_library_edit ON clubunio.help_library(surface,locale,guide_key) WHERE state IN ('draft','pending','approved');
REVOKE ALL ON clubunio.help_library FROM PUBLIC, __APP_ROLE__;
GRANT SELECT,INSERT(surface,locale,guide_key,revision,position,payload,state,author_id),
    UPDATE(state,reviewer_id,updated_at) ON clubunio.help_library TO __APP_ROLE__;
