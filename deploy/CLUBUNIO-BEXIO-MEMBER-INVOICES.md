# Member contacts and invoice history

Implementation: 28.11.2026. Local code and isolated tests only. No deployment,
live migration, refresh, real Bexio business write, email or payment. DEV, Stage
and PROD remain unchanged. PostgreSQL/provider and device/browser acceptance
remain prerequisites for a live release.

## Contact ownership and mutation

Read-only comparison with the explicitly requested PHPMaker reference:
`application/models/Mitglieder.php` rowInserted/rowUpdated and
`application/src/userfn.php` BexioCreateOrUpdateContact.

The member owns the Bexio contact, including minors. Father/mother/player
selection controls the billing email only. Previous parent billing mappings
are retained for evidence but no longer resolve the invoice contact; their
obsolete editing action is removed. No bulk reassignment or deletion.

MemberService records encrypted member_contact work in the SAME transaction
as member create/update. Registration acceptance and approved member-change
flows already use that service. Pending requests, already-applied no-ops and
unrelated field edits do not write externally. Raw migration/model writes do
not implicitly enqueue the imported population.

Only explicitly enabled Bexio tenants capture mutations. The worker rechecks
the original actor's current permission and exact connection. Contact nr uses
legacy ID/member number, NOT the new native PK. Stored contact ID and exact nr
must agree; padded numbers work, duplicate matches require attention. Owned
fields are verified by GET after POST; remote groups/notes are retained. Deleted
emails/addresses clear old values. Country maps through ISO2. BEXIO_USER_ID and
BEXIO_OWNER_ID are required tenant settings, not copied account IDs. Optional:
BEXIO_LANGUAGE_ID and BEXIO_SALUTATION_FORM.

A durable encrypted intent precedes POST. Timeout results are uncertain and
reconciled through reads only, never blind duplicate POSTs. Pending/attention
contact work blocks invoice dispatch. The member dossier's confirmed sync
action replaces only jobs with NO attempted external write. Superseded work
and journal events remain. Leased/uncertain writes cannot be skipped or closed.
Repair these through Synchronisation after investigating the provider state.

## Invoice mirror and history

The Bexio reconciliation screen queues a confirmed read-only import. Default
pages of ten run outside web requests with persisted cursor, connection binding
and run evidence. A failed page does not advance; committed pages remain.
No member matching by shared parent email. Unmatched/ambiguous contacts, changed
owners, unsupported currencies and unverified native links require attention.

Bexio-owned mirrors are read-only. Native invoice IDs remain stable; existing
links are not duplicated. Verified native links refresh observed balances, not
their local lines. Full original positions remain available in a source view;
a total-bearing local summary is NOT reconstructed tax accounting. Internally
money remains cents, displayed as CHF. No historical season is invented.

The current-season default ALSO includes outstanding invoices of older seasons.
Explicit history=1 includes authorized paid history. Optional document_nr,
issued_on, due_on and remaining_cents supplement the existing mobile response.
Flutter adds an archive, bounded pagination, season selection and known open
amounts separate from invoice totals, in all five mobile languages.

Existing member/parent financial access remains authoritative. Trainer/TL roster
visibility never grants financial access. PDF/source access rechecks native
owner and exact connection; attention rows cannot fall back to an unverified
PDF. Mirrors cannot be locally edited, credited, retransferred or used as
payment/refund targets. Source corrections happen in Bexio.

## Migration and activation

1. Capture each exact target's database/schema backup, runtime configuration,
   release SHA and migration journal. No PHPMaker refresh is part of this work.
2. Review/apply 2026_11_28_010000_bexio_contact_operations and
   2026_11_28_020000_bexio_invoice_import as owner, never runtime. Offline command:
   `php deploy/emit-bexio-member-invoices.php clubunio_stage both`.
   It emits SQL without .env/PDO. Review before execution. Allowed targets are
   clubunio_dev/stage/prod; exact database and postgres owner are enforced.
   It maps clubunio, journals migrations, grants only DML/sequence access to
   the matching runtime role, and leaves snapshot schemas unchanged. Already
   applied parts must be omitted using contacts/invoices; do not rerun both.
3. Verify composite member/invoice keys, existing sync/balance/status tables,
   and new table privileges using the actual runtime role. Existing target
   guards are retained. Offline compilation is NOT PostgreSQL acceptance.
4. Check BEXIO_AUTHORIZE_SCOPES against contact edit/read, invoice read/PDF and
   currency read. Added scopes require renewed consent; token refresh alone
   does not add permissions. Credentials remain private.
5. Initial defaults: BEXIO_CONTACT_SYNC_ALLOW_WRITES=false,
   BEXIO_CONTACT_SYNC_AUTOMATIC=false, BEXIO_INVOICE_IMPORT_ALLOW_READS=false,
   BEXIO_INVOICE_IMPORT_AUTOMATIC=false. BEXIO_CONTACT_SYNC_ENABLED defaults true
   for durable capture on enabled tenants. Apply schema BEFORE releasing the
   new MemberService capture. Configure BEXIO_INVOICE_IMPORT_PAGE_SIZE if needed
   (worker clamps to 1..25).
6. On the agreed test instance enable reads and import a bounded fixture batch.
   Check new historical and existing invoices, partial payment, unmapped
   contacts/statuses, revoked parent and foreign-tenant PDF denial. Then enable
   contact writes only on the agreed test connection, testing create/mutation,
   readback and uncertain result reconciliation. No email/bank operation needed.
7. After acceptance enable scheduled workers: clubunio:bexio-contacts (minute),
   clubunio:bexio-invoice-import-work (minute), and
   clubunio:bexio-invoice-import-refresh (15 minutes). Failures remain visible
   in Synchronisation. Original actor rights are revalidated, not expanded.
8. Promote reviewed code and owner migrations separately per instance. Private
   settings/flags/connections remain separate. This development commit is NOT
   an automatic main/Stage/PROD promotion.

## Rollback

Disable automatic flags and external reads/writes first. Preserve all queues,
operation/import metadata and IDs. Returning to the captured application release
requires a freeze of Bexio/finance mutations: older code lacks mirror ownership
guards. Never drop mirror metadata while keeping its native invoices. Migration
down() deliberately refuses destructive rollback. A full restore must use a
consistent pre-release backup and reconcile remote accepted writes before edits
resume. Deleting local evidence is not a reversal of a real Bexio transaction.

## Local verification

- Contact/import/queue/UI/member approval/permission/provider/tax regression:
  152 passed, 1364 assertions; 25 live-database opt-in tests intentionally skipped.
- Invoice and existing financial-list MobileCommunication tests: 10 passed,
  126 assertions. The three previously recorded communication failures were
  outdated expectations; the follow-up aligns tests to provider-scoped caching
  and independent UI/chat catalogs. Runtime permissions/policies are unchanged.
  See CLUBUNIO-CHAT-TRANSLATION-LANGUAGES.md for the regression follow-up.
- Flutter invoice/repository/localization/directory tests repeated by integrator:
  31 passed. Agent's expanded suite including tenant navigation: 42 passed.
  Scoped analysis clean; five-language catalog audit clean, debug APK built.
- Offline PostgreSQL DDL compilation and tenant/owner/minimal-grant assertions
  passed. No live PostgreSQL DDL or provider acceptance is implied.
- DE/EN translation checker: 3075 keys, no documented literal backlog.

Details: [import internals](CLUBUNIO-BEXIO-INVOICE-IMPORT.md),
[Web controls](CLUBUNIO-BEXIO-INVOICE-IMPORT-UI.md),
[mobile contract](CLUBUNIO-INVOICE-HISTORY-APP.md), and
mobile/docs/INVOICE-HISTORY.md (separate mobile repository).
