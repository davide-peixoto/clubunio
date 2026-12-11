# Existing SV Sissach vector index: preservation and adoption

## Actual PROD adoption completed (11 December 2026)

The exact source commit `2d5b54cd88dca3afaaf722d604f8accf43f6b901` was deployed
sequentially through DEV and Stage, then PROD gate release
`5ae12285f72a4b7fb32780e23da2758c`. The sealed owner created one local training
binding, store3 in state `ready`: 293 completed files and 1,998,934 usage bytes.
A separate native application-user database read and a fresh provider GET200
confirmed the actual binding, the same completed index and no foreign tenant
binding. No files were uploaded, reindexed, deleted or changed remotely.

The local connection revision was intentionally incremented and an adoption
audit was recorded. Existing key, project, budget and settings were preserved.
Native copy tests verified repeated adoption and training-store selection with
complete transaction rollback. Production did not run an extra unsealed
adoption command or restart the normal PHPMaker importer.

[Complete release evidence and acceptance limits](CLUBUNIO-AI-PLATFORM-RELEASE-20261211.md).

## Read-only inventory (10 December 2026)

The explicitly authorised legacy source is `db_acdf8d_mysvs.iniWhatsApp`.
Its active `OPENAI_TRAINING_VECTOR_STORE_ID` identifies an existing index.
The source API key matches the already verified ClubUnio PROD connection.
Using that connection and its project header, a provider GET returned the exact
source store with status `completed`: 293 completed files, zero failed,
in-progress or cancelled files, and 1,998,934 usage bytes.

Before adoption, PROD SV Sissach had no local store binding. No foreign tenant binding
or incompatible ClubUnio scope was found. The inventory made no database or
provider writes and generated no content. Identifiers, credentials, key hashes
and provider response bodies are retained only in the private operation record.

These observations are an inventory, **not evidence of completed adoption**.
Revalidate them at the release boundary; a changed file count needs review.

## Adoption contract

`TenantAiLegacyStoreMigration::adopt(actor, tenant, reviewed)` takes a private
reviewed manifest containing `remote_id`, `source_key_sha256`,
`expected_completed_files`, `name` and `purpose` (`training` or `club`).

- Require an authorised personal tenant administrator and a verified, enabled
  connection with privacy approval. The existing credentials remain unchanged.
- Compare the source key hash with the current key entirely in memory. Retrieve
  the store through the current project and demand the exact remote identifier.
- Require a completed, entirely indexed store matching the reviewed file count;
  reject foreign scope metadata and bindings to another tenant.
- Lock the tenant, recheck authority, connection revision and fingerprint, then
  create one local binding. Increment the connection revision to invalidate old
  knowledge contexts and append the existing tenant audit event.
- Repetition returns the same ready binding without another row, revision or
  audit event. Archived or differently purposed bindings are not reactivated.
- Never upload, detach, delete, reindex, copy provider files, rewrite provider
  metadata, or recreate the vector store. Existing indexed files stay remote.
- The existing `trainingStores` path can use the adopted training store directly;
  it does not require fake local original files or fabricated document hashes.

Original remote files are not represented as newly uploaded local documents.
The existing provider index stays the source of these legacy indexed files.
The platform UI must distinguish that provenance from newly uploaded ClubUnio
originals, and storage cost remains provider-reconciled rather than inferred
from the number of local document records.

## Release and rollback

The service was rehearsed on isolated native copies with HTTP fakes and complete
transaction rollback before the actual gated adoption above.
The explicitly authorised legacy binding is for PROD only: do not
attach the production index to DEV or Stage automatically.

On a fresh PROD copy, run adoption, repeat it, verify training-store selection,
then roll back and compare every pre-existing table, configuration and credential.
The full package must pass the mandatory PROD release gate using its exact
planned schema/runtime. Include adoption in the sealed owner commands and keep
the normal PHPMaker importer and its removed scheduler stopped. An export-only
snapshot for the release gate is a read-only test input, not a live import.

Rollback archives/removes only the newly created local binding under the reviewed
release procedure, restores its connection revision only when concurrency-safe,
and preserves the audit trail. Never delete or alter the existing provider index
or its 293 indexed files. A rollback does not require paid reindexing.

## Local validation

`TenantAiLegacyStoreMigrationTest`: seven tests, 37 assertions. Covers idempotence,
zero provider mutations, direct training-store selection, wrong source key,
changed index, foreign scope/binding, a concurrent connection revision change,
transaction rollback, role denial and refusal to reactivate an archived binding.
These focused tests do not replace the required
complete pre-push suite or native deployment acceptance.
