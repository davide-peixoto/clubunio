# App Invoice History and Outstanding Invoices

Local implementation, 28.11.2026. No deployment, live migration/data refresh,
provider request or browser/device acceptance. Flutter client changes are included
in the separate mobile repository; see mobile/docs/INVOICE-HISTORY.md.

## Mobile API

Existing endpoints and JSON envelopes remain unchanged:

- `GET /api/mobile/v1/clubs/{club}/invoices`
- `GET /api/mobile/v1/clubs/{club}/invoices/options`

No invoice-specific mobile API documentation class exists in this checkout;
this scoped note documents the extension without changing shared API documents.

The authenticated mobile default is the configured current season OR outstanding
invoices from any season, including inactive historical seasons and invoices with
no season. If the configured season is missing/invalid, only outstanding invoices
appear by default. Other finance modules retain their existing seasonal scope.
Outside the enabled mobile season scope, existing unrestricted-season behavior
is retained; this is not an authorization bypass.

Outstanding uses the existing `DashboardService::scopeOpenInvoices` definition:
positive `bexio_balances.remaining_cents`, or, without a Bexio balance, an active
invoice line whose status code is `O`, `T` or `U`. A zero/negative Bexio balance
overrides stale open local positions. Inactive invoices and unauthorized drafts
remain excluded. No status label or imported contact email is used as identity.

Optional query parameters on the list:

| Parameter | Behavior |
| --- | --- |
| `history=1` | Include authorized invoices from every season, including settled records. `0`/omission retains default. Laravel boolean validation accepts boolean values and `0`/`1`, not `all` or `true` strings. |
| `season_id` | Positive native season ID; intersects the selected mode. Use `history=1` for settled older invoices. Unknown/foreign IDs return an empty list. |
| `member_id`, `status_id` | Existing positive-ID filters; intersect authorization, never widen it. |
| `start` | Existing offset, default 0, range 0..100000. |
| `limit` | Existing page size, default 20, range 1..100. |

Both list and options validate `history`. Options accepts the existing `search`
and uses the same default/archive invoice visibility for member discovery.
`data.seasons` retains `{id,label}` entries: configured current season first,
then seasons present in authorized invoices for that mode, newest native IDs
first, at most 100 entries. Historical inactive seasons are intentionally included.
Members remain at most 100. Search filters members, not the season collection.
`all_seasons` is not introduced as an alias; clients should use `history=1`.

Example: `invoices?history=1&season_id=42&start=20&limit=20`.
Response remains `data.rows` plus `data.total`, with existing keys and money
calculation preserved. Additive nullable fields are document_nr, issued_on,
due_on and remaining_cents. Confirmed source metadata is batched per page and
bound to tenant/member/current connection; native observed balance supplies the
remaining amount where present. Count and pagination execute in SQL; invoice IDs are not loaded into
PHP for season filtering. Open-invoice subqueries project IDs only, not the
dashboard's computed open-amount projection. Page relations remain eager-loaded.

## Access and Import Coordination

The existing `InvoiceAccessService` plus the mobile represented-member constraint
remain authoritative. Only the existing mobile admin exception is retained.
Trainer/TL roster visibility never grants access to unrelated financial records.
Approved effective parent links retain existing age/consent restrictions; revoked
links no longer grant access. `member_id` is the native financial owner.

Importer integration requires only existing native `invoices`, `invoice_lines`,
status codes, season/member IDs and optional Bexio balances. Missing optional
metadata is tolerated; after migration its source number/date is read in one
bounded query. The importer owner must attach
invoices to the confirmed native member; shared parent email must never reassign
a parent's invoice to a child. Existing native invoice IDs, Bexio IDs, PDF flags
and the separately authorized PDF access path are unchanged. This work does not
create PDF links from legacy metadata.

Member dossier and native invoice/open-invoice resources already have bounded
pagination and season filters without an automatic current-season restriction;
no invoice display rewrite is needed there. The obsolete
`BexioBillingRecipientAction` is removed from member list records and dossier
headers. Its implementation and underlying billing fields/data remain intact.
Contact resolution and older dispatch tests belong to the coordinating parent.

## App Client

Flutter now provides Current & open / History selection, requests history=1 for
both list/options and resets bounded paging on mode/season changes. It does not
post-filter old outstanding invoices. The personal adapter remains backward
compatible with absent nullable metadata, strictly validates dates and amounts,
and retains native member/invoice PDF authorization. Five language catalogs and
accessibility text were updated. Small-screen/large-text widget checks pass;
native device/browser acceptance remains pending. See the separate mobile note.

## Verification and Integration

- Focused invoice tests in `MobileCommunicationTest`: 9 tests / 117 assertions passed.
- Full communication suite: 85 tests / 2450 assertions; three failures outside
  invoice visibility: AI cache/provider switch (503 instead of 200), empty central
  language preferences (`en` instead of null), Portuguese policy fallback
  (`pt-PT` instead of `de`). Those policies are outside this write scope.
- `php tools/check-translations.php`: 3075 keys verified in DE/EN, no backlog.
- `MemberInvoiceContactUiTest`: 2 tests / 2 assertions passed, checking actual
  configured table/header actions without browser or live data.
- Additional regression run (`MobileTeamMemberAccessTest`, `InvoiceTaxTest`,
  `MemberInvoiceContactUiTest`): 5 passed / 30 assertions, 4 database-opt-in tests
  skipped. No external database opt-in was enabled.
- `php -l` passed for all six owned changed/added PHP files.

The SQLite fixture adapts PostgreSQL's qualified birth-date age expression;
production parent policy is unchanged. Tests use isolated in-memory databases
and block unexpected HTTP requests. No live DB or provider acceptance was run.

The archive filter itself needs no migration. The coordinated contact/import
release DOES require both additive migrations before deployment. See
CLUBUNIO-BEXIO-MEMBER-INVOICES.md for owner DDL, runtime flags, acceptance and
rollback; do not apply the source delta independently of those prerequisites.
