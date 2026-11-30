# Bexio Invoice Import: Backoffice UI

## Scope

UI-only integration on the existing Bexio reconciliation page and invoice dossier.
No additional navigation entry, importer, schema, route, deployment or provider call.
Existing unrelated work is preserved. Changes are returned in the shared workspace;
no commit, push or branch switch is performed.

## Backend Contract

`App\ClubUnio\Services\BexioInvoiceImportWorkService` is supplied by the parent:

- `available(Account, Tenant): bool`: local permission/configuration check only;
  requires Bexio administration and `invoices.sync`. It must not call Bexio.
- `request(Account, Tenant): int`: reauthorizes and queues work only; returns job ID.
- `attention(Account, Tenant, int $page = 1): LengthAwarePaginator`: bounded to
  20 rows; rows expose `id`, `document_nr`, `attention_code`. No guessed assignment.
- `source(Account, Tenant, int $invoiceId): ?object`: local bound metadata only;
  authorizes through InvoiceAccess and the same finance/owner and profile download
  checks as the PDF. Trainer roster membership alone grants no access. Returns
  metadata only when provider-owned, mirrored, and its member matches the native
  invoice member. Attention and mismatched bindings return null.
- `providerOwned(Account, Tenant, int $invoiceId): bool`: independently authorizes
  InvoiceAccess visibility, without requiring profile download permission. Reports
  ownership even for attention metadata. This alone determines mutation hiding.

Metadata fields consumed: `provider_owned`, `positions` (JSON source arrays or
decoded list), `document_nr`, `issued_on`, `due_on`, `total_cents`,
`remaining_cents`, `currency`, `remote_status`. A null source never implies local ownership.
The backend must distinguish authorization denial with 403/404 and enforce all
provider-owned mutation guards independently of UI visibility.

## Behaviour

- One native confirmed header action, named `import` for existing profile-policy
  compatibility, queues work and shows a success notification with the job ID.
- Attention uses an independent `importPage` paginator and a native section/table.
  Known attention codes are translated; unknown codes retain a localized review
  label and their escaped machine identifier. No assignment controls are added.
- The invoice `document` action is a read-only native slide-over, using the
  existing download-policy action name. Opening reauthorizes through `source()`.
- All original position fields are shown in original order, without recalculating
  amounts, taxes or accounting. Original position decimal strings remain unchanged.
  Header amounts use normal total/balance labels and exact CHF decimals, converted
  from integer cents by string operations without floating-point rounding. Currency
  comes exclusively from metadata; only explicit CHF is supported by this importer.
  Missing/unsupported currency or malformed cents shows unavailable, never a guessed
  currency or an unlabelled raw amount.
- Provider strings are stripped of HTML tags and escaped by Blade. Nested source
  data is JSON-encoded and escaped. Invalid source lists, more than 1000 positions,
  or JSON above 2 MiB are shown as unavailable, never silently truncated.
- Provider-owned invoices hide transfer, credit/refund, issue/cancel, archive,
  restore, edit and release actions. Existing visibility/permission conditions
  are retained. The independent ownership predicate is memoized only inside the
  current page instance; its own 403/404 conservatively hides mutation controls.
  Source download denial does not affect native editing. Provider-owned attention
  records stay locked even without an available source.

## Verification And Limits

Synthetic UI tests use a mocked work-service contract, in-memory invoice objects,
native Livewire/Filament rendering and `Http::fake()` with stray-request prevention.
No database/provider access is necessary. Tests cover DE/EN, queue-only rendering,
permission revocation, separate pagination, escaped original rows, malformed data,
source reauthorization and imported mutation visibility. The backend authorization
implementation and actual queue worker remain parent integration responsibilities.

Local verification: 22 tests / 217 assertions passed; DE/EN catalog keys and
placeholders match. The repository translation check passed (3075 baseline keys).
Combined with existing CustomAdminViewConsistencyTest: 26 tests / 237 assertions
passed. Changed PHP files passed syntax checks and Pint formatting checks.
Actual provider/worker and authenticated browser acceptance remain unperformed.

Run:

```powershell
php vendor/phpunit/phpunit/phpunit tests/Feature/BexioInvoiceImportUiTest.php --do-not-cache-result
php tools/check-translations.php
```

No runtime rollout has been performed. Rollback consists of removing the UI-only
integration and new view/catalog/test files; no data rollback is required.
