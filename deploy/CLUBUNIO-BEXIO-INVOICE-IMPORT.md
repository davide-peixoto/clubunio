# Bexio Invoice Import / Read-Only Mirror

Implementation handoff, 28.11.2026. No deployment, live database access,
remote business writes, account switches, imports or token configuration performed.
Apply the additive migration only through the parent's reviewed migration process.

## Invocation Contract

```php
$hash = app(BexioSandboxFixtureService::class)->connectionHash($tenant);
$result = app(BexioInvoiceImportService::class)->run($actor, $tenant, $hash, 10, 2, 45);
```

This uses the existing connection identity helper only, NOT sandbox fixture
validation. The hash combines connection fingerprint and authorization time;
token rotation preserves it, new authorization invalidates it. Persist the
expected hash in the SyncWork payload, never recalculate it during retry.
The sixth argument is the elapsed budget in seconds (1..120, default 45).
Only an active administrator of that exact tenant with invoices.sync can run it;
accounting_provider must be bexio. Provider none/default performs no remote calls.
The coordinating BexioInvoiceImportWorkService uses operation invoice_import
with object ID tenant.id; it adds the confirmed Web action, journal handler and
bounded scheduled commands. Automatic activation still defaults off. Deployment,
owner DDL and test gates are in CLUBUNIO-BEXIO-MEMBER-INVOICES.md.

Return array:

| Key | Meaning |
| --- | --- |
| run_id | clubora.bexio_invoice_import_runs.id, persistent run evidence |
| state | pending, completed, or attention |
| cursor | next offset, internally persisted per tenant/connection |
| complete | reached end of this sweep, cursor reset to zero |
| pages | successfully committed pages in this invocation |
| imported / updated / preserved / attention | committed row outcomes this invocation |
| attention_total | all outstanding attention rows for this tenant/connection |
| error_code | null or read_or_page_failed, never a raw provider body |

pending means the bounded invocation finished but more pages remain. attention
can coexist with complete=false: inspect complete/cursor separately and continue
bounded runs; do not silently mark a SyncWork item successful. A failed page keeps
its starting cursor, rolls back all its rows and records run attention. Previously
committed pages remain. Initial authorization/bounds failures throw and do not
create an import run. Run summary stores no access tokens or provider error bodies.

## Paging And Read Boundaries

The official [Bexio API documentation](https://docs.bexio.com/) was checked for
invoice list/detail/PDF, contact detail and currency detail. Invoice list supports
GET /2.0/kb_invoice with order_by, offset and limit. This implementation uses
id_asc, page size 1..100 and 1..5 pages per invocation (defaults 10 and 2).
Details/PDF use /2.0/kb_invoice/{id} and /pdf; contacts use /2.0/contact/{id},
including archived contacts; currency is verified through /3.0/currencies/{id}.
The importer client exposes no business POST/PATCH/PUT/DELETE method.
The client uses the existing BexioConnectionService::accessToken() method for normal
automatic credential renewal. Its own transactionLevel=0 guard requires token
preparation outside every import/mirror transaction. Fingerprint and exact connection
hash are checked before and after token preparation; rotation must preserve both.
The shared OAuth service's existing short credential transaction and bounded HTTP
refresh lock are explicitly accepted exceptions, not extended to data GETs. No OAuth
redesign is introduced. Expiry alone does NOT require manual reauthorization; failed
refresh persists run attention without invoice changes or cursor advancement. PDF
reads use the same safe renewal. Genuine credential revocation/configuration changes
still require operator attention through existing connection management.

This is resumable incremental work, NOT a timestamp-delta API: the documented
GET list has no updated-since filter. At end-of-list the next invocation starts a
new sweep, revisiting historical invoices for payments/status changes and retrying
attention rows. Changes/deletions to the remote list during a sweep can shift
offsets; the next sweep repairs omissions. No deletion is inferred from absence.
There are no per-row immediate HTTP retries. Provider failure/401/429 leaves the
page retryable. Each JSON response, position count and PDF is size bounded.
Data GETs fetch the entire bounded page OUTSIDE transactions. Only then does a
short tenant lock revalidate actor/connection and compare cursor row identity,
offset and version before atomically applying the page and advancing the cursor.
The version prevents an offset reset-to-zero race from accepting stale work.
Member identifier maps (including archived members) load once per page under the
commit lock, not once per invoice. Enclosing transactions are rejected before HTTP.
All data request timeouts are capped to the remaining elapsed budget (45 seconds
by default); deadline/aggregate-size failure discards the whole current page without
advancing its cursor. Each fetched page is additionally capped at 16 MB serialized
details/contact/currency content. Previously committed pages remain intact.
The shared credential refresh retains its own 5-second connect/20-second request
timeouts; it can overrun the remaining import budget by that bounded in-flight
refresh duration. The deadline is rechecked afterwards before any data GET or apply.
PostgreSQL apply transactions set local lock_timeout and statement_timeout to the
remaining budget before acquiring the tenant lock; these settings reset at commit.

## Identity And Reconciliation

clubora.bexio_invoice_imports has a unique key on
(tenant_id, connection_hash, remote_id). No Member records or contact IDs change.
Contact nr is matched numerically (zero padding accepted) against legacy_id or
member_number, NEVER the imported internal PK, parent email, name or address.
Saved bexio_contact_id participates in candidate selection and must agree with
both the remote contact ID and its nr. All members, including archived members,
participate in duplicate detection. Multiple saved contact assignments or number
ties across members always require attention. A saved contact pointing elsewhere
cannot silently fall back to a number match.

Attention rows have state=attention and attention_code, with no newly allocated
local invoice/member. Existing local links are retained, not reassigned.
Rows already mirrored retain their read-only ownership if subsequent source data
becomes invalid; PDF access is blocked until the row is successfully mirrored again.
Machine attention codes (parent UI must provide DE/EN translation keys):

- contact_number_invalid, member_unmatched, member_ambiguous, contact_identity_conflict
- unsupported_currency, invalid_financials, status_mapping_missing, invalid_dates
- local_link_changed, native_link_ambiguous, native_link_missing, native_member_conflict, native_connection_unverified

Native/legacy invoices already linked by bexio_invoice_id or dispatch remote ID
are NEVER duplicated or overwritten. Exact connection evidence in an existing
dispatch permits state=preserved; missing evidence is attention with the native
invoice ID retained. These rows remain provider_owned=false. Verified preserved
links refresh observational bexio_balances from the authoritative provider without
changing native invoice fields, status_id, revision, member or financial lines.
Therefore native invoice status/lines are NOT claimed to be refreshed by import;
metadata.remote_status and bexio_balances carry the fresh provider observation.
Unverified/attention links do not update balances. Payment-list-only cash evidence
is cleared rather than retaining stale cash_received/cash_excess figures.
A different connection
with a reused remote ID cannot take over an earlier mirror or duplicate it.

## Financial And UI Contract

Native invoices/lines supply existing application IDs. Mirrors have
provider_owned=true, state=mirrored, bexio_invoice_id, mapped tenant status_id,
and season_id=null (no inferred historical season). Parent mobile/history handling
must deliberately include these null-season historical records under its existing
member/tenant access rules.

The native line is ONE total-bearing summary line named from source title or
document number, not a reconstructed tax posting. Original positions are retained
in metadata.positions as JSON, including original text and provider decimals.
Existing native-line views show ONLY that summary, not the original positions.
Parent UI must add a separate read-only source section to expose original positions,
requiring metadata.state=mirrored and matching native member before displaying it.
tax_mode=exempt is a local no-recalculation representation, NOT a source tax claim;
cash rounding is off. UI should show provider metadata/PDF for source tax detail,
not interpret this representation as evidence for creating credits/refunds.

Metadata includes document_nr, remote_status, currency, total_cents, paid_cents,
credit_cents, remaining_cents, overpaid_cents, issued_on, due_on and observed_at.
CHF is verified by provider currency code, not guessed from currency ID. Other
currencies require attention until supported. Existing BexioBalanceService validates
the amount equation/status semantics and rejects fractional cents; no amount is
silently rounded. Observational bexio_balances are updated, not payments, credit
allocations, refunds or journal postings. Unchanged snapshots retain invoice and
line IDs/revision. No messages, email, push, remote issuing or payment calls occur.

Public helpers:

```php
$metadata = $service->metadata($tenant, $invoiceId); // object|null
$byInvoiceId = $service->listMetadata($tenant, $nativeInvoiceIds); // Collection, max 100 input IDs
$owned = $service->providerOwned($tenant, $invoiceId); // bool
$service->assertWritable($tenant, $invoiceId); // 403 if provider-owned
$bytes = $service->pdf($actor, $tenant, $invoiceId); // native visibility, profile-only download restriction
```

listMetadata returns lightweight scalar fields only (not source positions) using
one bounded import/native-invoice join, keyed by invoice_id. It requires the current
connection, provider_owned=true, mirrored state, and matching native tenant/member/
remote ID; ambiguous mirrored bindings are hidden. Missing migration, no IDs or no
connection returns an empty Collection. It performs no HTTP or per-row lookups.
Callers must still obtain invoice IDs from their actor-authorized native query.

InvoicePdfService also handles importer-owned PDFs directly after its existing
InvoiceAccessService and profile download checks. It requires mirrored state,
matching local member/remote ID and the exact original connection. Unrelated native
documents still use the unchanged sandbox guard. Metadata does not grant access.
Attention metadata blocks PDFs for preserved/native links as well as owned mirrors;
neither may fall through to the old PDF reader after a contact/member conflict.
Both preserved and mirrored metadata require matching member/remote ID and exact
connection before any provider read. Ordinary member/parent access is governed by
native InvoiceAccessService, not a backoffice invoices.download grant; explicit
profile accounts still require download permission exactly as InvoicePdfService.
The extra metadata lookup adds queries to the existing native PDF path; the old
opt-in InvoicePdfPerformanceTest <=3-query expectation needs parent review/update.

Write guards cover native workflow changes, Bexio/ERPNext transfers, dispatch trial
preparation, Bexio issue/cancel/payment actions, credit/refund creation, customer
credit allocation and standard status reconciliation. Mirrors refresh only through
the importer, avoiding the standard reconciliation notification path.

## Migration And Verification

Migration: database/clubunio/2026_11_28_020000_bexio_invoice_import.php.
Three additive tables only; PostgreSQL tenant-qualified FKs protect local links.
In-memory SQLite is permitted only in testing; reviewed production/Stage/DEV guards
follow existing migrations. Rollback deliberately refuses to discard ownership or
identity history. No live migration was run; PostgreSQL execution remains parent
integration work.

Tests: tests/Feature/BexioInvoiceImportTest.php uses in-memory SQLite and HTTP fakes
only. Includes stable identity/revision, historical/open/paid refresh, page rollback
and resumption, number-vs-PK identity, duplicate contacts and number ties, foreign
tenant exclusion, native preservation, connection changes, none provider, currency/
status/amount attention, writer guards and imported/native PDF access boundaries.
Focused ERPNext/accounting-provider/cash/tax regressions are included in verification.
Additional regressions cover transaction-free HTTP, cursor-version conflicts,
actor revocation after fetch, one identifier preload per page, elapsed/aggregate
size limits, ordinary parent PDF scope, explicit profile restrictions, cached tokens,
real shared-service refresh with fake HTTP for import/PDF, failed refresh and
configuration/connection changes during token preparation, and preserved-native
balance/PDF conflicts.
Verified locally: 44 tests / 649 assertions in focused fake/SQLite suites, PHP
syntax and diff whitespace checks,
and 3075 DE/EN translation keys. All HTTP calls in the tests were faked. The
worktree uses the existing ignored vendor directory through a junction and a
synthetic test APP_KEY; no .env or private files were copied.
No new human-facing strings are introduced: parent owns DE/EN labels for state and
attention codes; source free text is preserved without translation/replacement.

## PROD recovery after Bexio reauthorisation (2026-12-23)

The SV Sissach data-only release `5e2f76ca79464307b883d3a0cdea5bb5` restored
339 preserved links. Each repair required an exact match between the historic
and current Bexio document, the existing ClubUnio invoice and the member
resolved from the current Bexio contact. The SQL checks the connection and
source snapshots again before applying the batch in one transaction.

The sealed release ran against a fresh PROD restore and changed only
`bexio_invoice_imports`. The live mobile PDF path returned HTTP 200,
`application/pdf` and a valid PDF signature for the reported invoice.
The remaining 2,881 links with `native_connection_unverified` still need
document and member verification.
