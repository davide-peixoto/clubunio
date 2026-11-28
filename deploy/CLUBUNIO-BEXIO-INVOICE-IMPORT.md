# Bexio Invoice Import / Read-Only Mirror

Implementation handoff, 28.11.2026. No deployment, live database access,
remote business writes, account switches, imports or token configuration performed.
Apply the additive migration only through the parent's reviewed migration process.

## Invocation Contract

```php
$hash = app(BexioSandboxFixtureService::class)->connectionHash($tenant);
$result = app(BexioInvoiceImportService::class)->run($actor, $tenant, $hash, 50, 2);
```

This uses the existing connection identity helper only, NOT sandbox fixture
validation. The hash combines connection fingerprint and authorization time;
token rotation preserves it, new authorization invalidates it. Persist the
expected hash in the SyncWork payload, never recalculate it during retry.
Only an active administrator of that exact tenant with invoices.sync can run it;
accounting_provider must be bexio. Provider none/default performs no remote calls.
No scheduler, route, command, SyncWork handler or automatic activation is added here.
Parent integration can use operation invoice_import, object ID 0.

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
id_asc, page size 1..100 and 1..5 pages per invocation (defaults 50 and 2).
Details/PDF use /2.0/kb_invoice/{id} and /pdf; contacts use /2.0/contact/{id},
including archived contacts; currency is verified through /3.0/currencies/{id}.
The importer client exposes no business POST/PATCH/PUT/DELETE method.
The existing OAuth service may refresh authorization; this is not a business write.

This is resumable incremental work, NOT a timestamp-delta API: the documented
GET list has no updated-since filter. At end-of-list the next invocation starts a
new sweep, revisiting historical invoices for payments/status changes and retrying
attention rows. Changes/deletions to the remote list during a sweep can shift
offsets; the next sweep repairs omissions. No deletion is inferred from absence.
There are no per-row immediate HTTP retries. Provider failure/401/429 leaves the
page retryable. Each JSON response, position count and PDF is size bounded.
Tenant row locks serialize page commits with connection/provider changes.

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
invoice ID retained. These rows remain provider_owned=false. A different connection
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
$owned = $service->providerOwned($tenant, $invoiceId); // bool
$service->assertWritable($tenant, $invoiceId); // 403 if provider-owned
$bytes = $service->pdf($actor, $tenant, $invoiceId); // visible + download permission
```

InvoicePdfService also handles importer-owned PDFs directly after its existing
InvoiceAccessService and profile download checks. It requires mirrored state,
matching local member/remote ID and the exact original connection. Unrelated native
documents still use the unchanged sandbox guard. Metadata does not grant access.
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
Verified locally: 27 tests / 322 assertions, PHP syntax and diff whitespace checks,
and 3075 DE/EN translation keys. All HTTP calls in the tests were faked. The
worktree uses the existing ignored vendor directory through a junction and a
synthetic test APP_KEY; no .env or private files were copied.
No new human-facing strings are introduced: parent owns DE/EN labels for state and
attention codes; source free text is preserved without translation/replacement.
