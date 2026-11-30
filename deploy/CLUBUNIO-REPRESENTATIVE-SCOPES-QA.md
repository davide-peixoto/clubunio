# Offline representative scopes: QA syntax proof

Stand: 30.11.2026. Scope: `deploy/emit-representative-scopes.php` only;
no changes to ParentAccessPolicy, permissions, providers, routes or live data.

## Offline export

Run locally with no arguments:

```powershell
php deploy/emit-representative-scopes.php
```

Stdout is JSON containing the original PostgreSQL application SQL and its
separate, unmodified bindings. No parameter interpolation or schema replacement
is performed by the emitter. The application schema is `clubora`; metadata
identifies the isolated native QA database `clubunio_requirements_qa_20261130`
and its schema `clubunio` for the Parent's reviewed identifier mapping.

Exactly 36 queries:

- 12 `representativeQuery` queries: `view`, `schedule`, `documents`, `billing`,
  `update`, `legacy`, each with membership checking off/on.
- 24 complete `account_member_links as l` / `members as m` joined scopes:
  all six rights crossed with representatives enabled false/true and parent
  access enabled false/true. The join binds both member ID and tenant ID.

Only exact, type-checked synthetic primitive bindings are accepted. Tenant
configuration is `[-900001]`, account ID is `-900002`, and the clock is fixed
at 30.11.2026 in Europe/Zurich. No names, addresses, login identities or source
rows are read. Rights, dates and fixed policy enum values are explicit constants.

Laravel is bootstrapped with an unusable PostgreSQL connection configuration.
Guards are installed before provider boot and retained after configuration
override. Query execution, PDO access and on-demand connection construction
cannot reach a database. HTTP requests are refused; mail and queues are faked
inside this CLI process. No global configuration or generated catalog is saved.

## Local checks

- PHP syntax and scoped Pint checks passed.
- Two independent exports were byte-identical: 36 unique names, 12 direct
  queries and 24 complete scopes, matching placeholders/bindings and all four
  flag combinations per right.
- Disabled representative scopes do not reference the new representative tables.
- IDs remain bindings, not SQL literals. Ordinary compilation reports zero
  database execution attempts and `pdo_created=false`.
- Unexpected CLI arguments are rejected with exit 1 and no JSON on stdout.
- Five deliberate deny probes passed without database access: query execution,
  write PDO, read PDO, dynamic MySQL construction and dynamic PostgreSQL PDO.
  The on-demand guards were finalized locally; exported query bytes remained
  unchanged before/after this guard-only adjustment.

## Native QA proof reported by Parent

The Parent reported that `deploy/check-representative-scopes.py` successfully
ran native PostgreSQL EXPLAIN for all 36 queries on the isolated QA database.
Its strict primitive allowlist converts only the reviewed synthetic constants
to PostgreSQL literals and maps the fixed application schema to the QA schema.

Reported evidence:

- `/root/clubunio-representative-scopes-20261130.checked.json`
- `scope_explains=36`, all passed.
- Reported source-artifact SHA-256 prefix: `c4ec08d65...`. This is the input
  JSON artifact hash, not an emitter PHP source-code hash. The complete value
  is in the Parent's evidence; it was not independently read remotely here.

No native checker or remote query was executed in this agent's closing step.
This proves PostgreSQL syntax/name/type compatibility for the exported query
matrix on the tested QA schema. It does NOT prove row-level authorization
decisions, concurrency, actual login/role flows, browser/device behavior or
DEV deployment/activation. No broader release claim is made.
