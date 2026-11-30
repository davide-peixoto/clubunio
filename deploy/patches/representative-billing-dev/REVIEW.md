# Reviewed DEV Adapter Variants

The four `*.chosen.diff` patches reproduce the reviewed differences from the
four DEV snapshots, not a promotion of main over instance security rules.
Base review: `67f711cf` through `d7319d19a0c02c6e3bcaf61ab1b2efe88365098b`.
Full before/after SHA-256 pins: `chosen-manifest.json`.

Apply patches only to local, hash-verified DEV snapshots under the staging
bundle's `after/app/ClubUnio/Mobile/` tree. The patch headers have one prefix
component before `app/`; strip that component when applying. Never apply these
patches to main source or a live release without the main agent's release plan.
Inputs and outputs are UTF-8, LF: CRLF and `clubora.` are normalized to LF and
`clubunio.` exactly as in the previous release preparation. Check all four raw
before hashes and all four resulting after hashes; a mismatch requires review.

Chosen content:

- MobileAccess: existing admin-only invoice gate and entry guards preserved;
  explicit schedule/chat-view/billing scopes added, no broad invoice helper.
- MobileInvoiceController: existing admin gate and InvoiceAccessService retained;
  personal rows require billing, not view or roster visibility.
- MobileMemberData: existing permission/direct-edit guards retained; view,
  update, documents and billing remain separate. Canonical nomination is no
  longer editable through the legacy billing lookup. Invoice override stays admin.
- MobilePublicIntake: existing policy, claims, tenant/origin/session checks,
  duplicated identity request, JSON reset and file removal retained. Intake
  accepts bounded representative rows, requires canonical nomination through
  RegistrationDataService and preserves previous-club aliases. An account-password
  request additionally requires an independent applicant Email in canonical mode;
  the legacy billing-email identity fallback runs only with representatives off.

No migration, feature activation, real dispatch, permission/login mutation or
Git mutation was performed during this adapter preparation. Main owns deployment,
tenant-4-only activation and migration checks that leave login/rights/queues intact.

## Checks

`tests/Feature/DeferredAdaptersTest.php` is explicitly opt-in and process-isolated.
Set `CLUBUNIO_DEFERRED_ADAPTER_ROOT` to the absolute staging bundle directory,
then run `php vendor/bin/phpunit tests/Feature/DeferredAdaptersTest.php`.
Without that variable the test is skipped; normal tests never load staged classes.
The test verifies the pinned after bytes before loading them. Local evidence:
10 tests, 52 assertions; four PHP lint checks; 15 existing methods AST-located and
verified byte-identical. Initial evidence remains in the ignored bundle's review/
directory, including exact source diffs, guard hashes and test output.

Limits: SQLite fixtures use explicit service doubles, not native PostgreSQL row
decisions. Identity dispatch is doubled, not a real email/OIDC/AAD roundtrip.
Middleware/browser, native signatures and actual deployment/DB constraints need
the main agent's acceptance; DEV browser DNS remains unresolved per main.
Recheck live before hashes immediately before writing any release file.
