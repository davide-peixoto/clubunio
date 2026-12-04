# Owner customer and support interface — 04.12.2026

ERPNext is the Owner customer/support system. ClubUnio provides the club UI and
enforces tenant permissions. No additional ticket product is required. Zammad
runtime code, handoff screen, configuration and tests have been removed; the old
migration and historical handoff records are retained. No active Zammad service
or container was found on the VPS.

## Operator workflow

1. Open **Platform → ERPNext**. Each club has a stable external reference and a
   separately confirmed customer action with a documented reason. To reuse an
   existing ERPNext Customer, first copy that reference into its **ClubUnio owner
   reference** field, then reconcile in ClubUnio. Otherwise the action creates a
   Customer. Existing customer names and other business data are never overwritten.
2. Club office/admin staff explicitly escalate a support summary to ClubUnio.
   Once the club has a linked Customer, the minute worker creates/reconciles an
   ERPNext Issue. Owners can also request a manual synchronization from the ticket.
   Historical tickets require that explicit action; there is no bulk export.
3. Continue the support case in ERPNext. **Reply in ClubUnio** opens a dedicated
   reply document. Check **Visible to club**, then submit it to publish. Drafts,
   ordinary ERPNext comments and unchecked replies stay private. Submitted reply
   contents cannot be edited. Owners can open the protected ClubUnio case using
   **Open in ClubUnio**.
4. Club office/admin staff see published replies and can explicitly respond to
   ClubUnio from the club case. Internal club replies never go to ERPNext.

ERPNext Issue statuses Open/Replied/Hold/Resolved/Closed map to
open/waiting/waiting/closed/closed on the platform escalation. ERPNext controls
the escalation status after linking. The original club ticket remains independent.
Members do not gain visibility into the owner escalation. Published replies remain
readable in ClubUnio during ERPNext downtime or when the connector is disabled.

## Mapping and privacy

| ClubUnio | ERPNext |
| --- | --- |
| Club, stable tenant reference | Customer, custom_clubunio_owner_reference |
| Explicit platform escalation | Issue, unique owner reference, Customer and tenant reference |
| Public posts on that escalation | Comment, unique owner reference |
| Submitted and visible ClubUnio Support Reply | Separately stored public reply and one in-app notification |

The original club conversation and all internal notes are excluded. Attachments
remain encrypted in ClubUnio; only authenticated, permission-checked links are
included in exported posts. Existing website-form CRM and SMTP delivery remain
separate and unchanged. No new support email delivery is implied by this interface.

## Reliability and access

The native API account `owner-interface@clubunio.com` has a dedicated role:
Customer read/create, Issue read/create/write, Comment read/create, reply read.
It cannot publish replies or create invoices, quotations, payments or bank
transactions. Keys are held only in private server configuration. All HTTP calls
use the fixed configured HTTPS origin, bounded timeouts and no redirects.

The stable namespace must never be changed after linking. Customer/Issue/post
references are unique; uncertain creates are reconciled by reference before any
retry. Missing linked customers are marked for review rather than recreated.
Origin, reference, customer and issue are revalidated before importing replies.
Five-minute leases prevent concurrent ticket synchronization. Bounded batches
rotate by last attempt so a failing ticket cannot starve the queue. Draft/private
payloads are rejected even if a remote filter behaves incorrectly. Errors expose
no credentials or remote payloads. Local committed conversations survive failures.

Three additive tables retain links and imported replies. No existing support or
business rows are migrated or deleted. The dedicated `clubunio-owner-erpnext.timer`
runs the bounded command as `clubunio-prod`; the general Laravel scheduler is not
enabled. Each environment requires its own namespace, credentials and explicit
enable flag. Tenant accounting credentials are never reused for the Owner API.

## Validation and release

- Feature suite: 16 tests, 276 assertions (customer reconciliation, uncertain
  writes, tenant permissions, privacy, duplicate prevention, public replies,
  notifications, DE/EN screens and malicious/mismatched remote records).
- Accounting/support regression suite: 19 tests, 4729 assertions.
- Translation catalogs: 3086 keys verified in DE/EN, no documented literal backlog.
- Isolated native ERPNext REST test: least-scope restored database and internal
  Docker network; Customer/Issue/Comment creation, denied financial access,
  denied API publication, immutable submitted replies, public filtering,
  idempotent setup and existing business-row preservation passed.
- Fresh isolated PostgreSQL restore: 15 native application checks passed with
  the actual app SQL role, mocked provider, transaction rollback and DE/EN renders.
  Exact planned DDL applied; encrypted backup decrypt verified; clone removed.

Release helpers are in `deploy/erpnext-prod/owner-support/`. The sealed installer
requires the SVS release wrapper ticket. Before applying live DDL it checks source
hashes and copy proofs, backs up native files with ACLs, and creates an encrypted
ERPNext backup. API credentials and raw execution logs stay root-private. The
PostgreSQL backup is encrypted and verified before rehearsal. Existing ERPNext
backup timers cover the new custom DocType and fields without a separate database.
These backups are on the VPS; they do not constitute an off-site backup.

Rollback: disable the dedicated timer and owner connector, restore reviewed native
files and configuration from the private ACL-preserving archive, rebuild app caches
as the app user, and perform a fresh gated code/config release. Keep new tables and
ERPNext documents to preserve support history; do not drop them or restore a whole
business database over newer changes. Re-enabling uses the same namespace and refs.

## PROD release evidence

Source implementation `7785cb04`, release ID
`0928deea688a4b7cb9c1a44f6b235d77`, activated 04.12.2026 at 14:53 CET.
The wrapper completed 272 native preservation checks, zero conflicts, zero
merge/repeat writes and no runtime-baseline mismatch. All old columns are
unchanged; 28 columns across the three planned tables and migration 191 were added.
Approved deployed schema SHA256:
`511fc43d6a975329bab73399b45e118a16537a2a05504849e0c17dfe5d78d5b7`.

Twenty reviewed native runtime files were installed with existing variants and
ACLs preserved; the two active Zammad files were removed. The API account, custom
fields, publication DocType, DE/EN translations and Issue buttons are installed on
the production ERPNext site. `clubunio-owner-erpnext.timer` is enabled and active;
the worker completed successfully as the real application identity (UID 992).
Read-only real API checks passed for Customer, Issue, Comment and submitted public
replies. ClubUnio health and ERPNext login both returned HTTPS 200. New local tables
remain empty: no real customer or support case was created or bulk exported.
DEV/Stage subsequently received the interface with separate accounts and namespaces
on the Pi ERPNext instance only. PROD remains on its original ERPNext origin.
See [DEV/Stage Pi release](CLUBUNIO-OWNER-ERPNEXT-PI-20261204.md).

Post-release encrypted backup `20261204T135331Z.aesgcm` was authenticated/decrypted
and restored into a disposable database:806 tables, existing Company count1,
temporary database removed. The new reply DocType is covered by the normal backup.

Root-private evidence lives under
`/root/clubunio-releases/owner-erpnext-support-20261204/` and
`/root/clubunio-svs-production/release-checks/0928deea688a4b7cb9c1a44f6b235d77/`.
No raw logs, tokens, backups or business data are committed.
