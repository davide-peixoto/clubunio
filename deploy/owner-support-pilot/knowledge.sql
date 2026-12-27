CREATE TABLE clubunio.club_knowledge_categories (
 id uuid PRIMARY KEY,
 tenant_id bigint NOT NULL REFERENCES clubunio.tenants(id),
 locale text NOT NULL CHECK (locale IN ('de','en')),
 name varchar(80) NOT NULL CHECK (length(trim(name))>0),
 created_by bigint REFERENCES clubunio.accounts(id),
 created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE (tenant_id,locale,name), UNIQUE(id,tenant_id,locale)
);
CREATE TABLE clubunio.club_knowledge_articles (
 id uuid NOT NULL,
 revision integer NOT NULL CHECK (revision>0),
 tenant_id bigint NOT NULL REFERENCES clubunio.tenants(id),
 locale text NOT NULL CHECK(locale IN ('de','en')),
 category_id uuid NOT NULL,
 title varchar(160) NOT NULL CHECK(length(trim(title))>0),
 body text NOT NULL CHECK(length(trim(body)) BETWEEN 1 AND 10000),
 state text NOT NULL CHECK(state IN ('draft','pending','approved','published','withdrawn')),
 author_id bigint REFERENCES clubunio.accounts(id),
 reviewer_id bigint REFERENCES clubunio.accounts(id),
 release_ref varchar(128),
 created_at timestamptz NOT NULL DEFAULT now(),
 updated_at timestamptz NOT NULL DEFAULT now(),
 PRIMARY KEY (id,revision),
 FOREIGN KEY(category_id,tenant_id,locale) REFERENCES clubunio.club_knowledge_categories(id,tenant_id,locale),
 CHECK(author_id IS DISTINCT FROM reviewer_id OR release_ref IS NOT NULL),
 CHECK ((author_id IS NOT NULL AND release_ref IS NULL AND (reviewer_id IS NOT NULL OR state NOT IN ('approved','published')))
 OR (author_id IS NULL AND release_ref IS NOT NULL AND state IN ('pending','approved','published','withdrawn')))
);
CREATE UNIQUE INDEX knowledge_live ON clubunio.club_knowledge_articles(id) WHERE state='published';
CREATE UNIQUE INDEX knowledge_pending ON clubunio.club_knowledge_articles(id) WHERE state IN ('draft','pending','approved');
CREATE INDEX knowledge_visibility ON clubunio.club_knowledge_articles(tenant_id,locale,state);
REVOKE ALL ON clubunio.club_knowledge_categories,clubunio.club_knowledge_articles FROM PUBLIC, __APP_ROLE__;
GRANT SELECT,INSERT ON clubunio.club_knowledge_categories TO __APP_ROLE__;
GRANT SELECT,INSERT(id,revision,tenant_id,locale,category_id,title,body,state,author_id),
 UPDATE(state,reviewer_id,updated_at) ON clubunio.club_knowledge_articles TO __APP_ROLE__;
