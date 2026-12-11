# AI platform release owner

The transport reads only the explicitly listed paths from
`storage/app/private/ai-platform-20261210/files.json`. Candidate application files
are merged with each native baseline; unrelated native adaptations are retained.
There is no whole-repository replacement or secret/configuration-file promotion.

The completed 11 December release is recorded in
[`CLUBUNIO-AI-PLATFORM-RELEASE-20261211.md`](../CLUBUNIO-AI-PLATFORM-RELEASE-20261211.md).
Native Nginx access must be checked in addition to PHP application-user access.
The new AI stylesheet initially lacked its existing native `runcloud-www`
reader. [`public-css-acl.py`](public-css-acl.py) contains the exact deterministic
operational repair: snapshot the original ACL, grant only that named reader on
the pinned stylesheet, preserve other entries/mode/content, verify both users,
and restore the ACL on failure. PROD requires a real gate ticket authorising
the full command. The helper was pinned as a separate artifact and command
after the unchanged owner in the final reviewed plan; inspect/seal/check were
repeated. Do not call it outside the PROD release gate or assume a previous
release ticket authorises another target/source.

Before preparing any bundle, commit every selected runtime path. The transport
compares each file with its exact recorded commit bytes (normalising only line
endings) and rejects dirty or untracked runtime files, including for copy tests.
Regenerate every manifest after the final source changes; unrelated unselected
documentation edits do not enter the application bundle.

For each target, use `python tools/ai-platform-release.py ENV inventory`, then
`prepare`, then `qa`. QA restores a fresh encrypted, verified database backup,
applies the exact prospective SQL with native application grants, boots as the
real application OS user, exercises the services and renders the three platform
screens in DE/EN. Service writes are rolled back and existing table contents are
compared. The disposable database and application copy are removed afterwards.

DEV and Stage must succeed in order before PROD. After the full tests and exact
commit push/GitHub checks have passed, DEV needs `dev ddl` on the VPS followed by
`dev install` on the Pi. Stage uses `stage install`. Both steps require the exact
fresh copy proof, owner/QA hashes, private payload hash and unchanged native
starting files. Run `python tools/verify-ai-platform-release.py ENV` afterwards.
The separate DEV DDL step takes an encrypted verified backup of the DEV database
on the VPS; the Pi keeps its existing database connection configuration.

PROD additionally uses `prod make`, `inspect`, `seal`, optionally `check`, then
`apply`. The plan seals both live and copy SQL, payload, owner and native QA;
strict seal verifies the eight new AI/cost tables, the two nullable usage columns,
the three migration records and preservation of all existing schema objects.
Only the mandatory release gate can authorise the PROD owner invocation.
Never invoke `owner.py install prod` directly.

The reviewed legacy vector assertion is root-private. Only PROD adopts that
existing training index; the native copy rehearsal fakes provider reads and
checks idempotence, training-store selection and complete transaction rollback.
The real adoption performs a GET using the already verified project, validates
the reviewed source key and completed file count, then creates a local binding.
It never uploads, reindexes, detaches, deletes or rewrites provider files.

The organisation-cost rehearsal uses only a synthetic administrative key and
HTTP fakes: verified project identity, a complete 30-day closed-month response,
exact decimal addition, repeated imports, managed-profile allocation and the
200% markup (cost multiplied by three). Native encryption and sequence grants
are exercised inside the rollback transaction. It does not use or assume a
live organisation-admin credential and does not make real cost API calls.

Normal PHPMaker import remains stopped. The owner records that its system timer
and root cron are absent/inactive and checks the live import ledger is unchanged.
The gate snapshot remains an export-only test input. This release starts no
normal importer or general application scheduler. Stage/PROD receive only the
sealed dedicated OpenAI-cost service/timer at03:40 Europe/Zurich; DEV retains
its existing application scheduler without a duplicate dedicated timer. The
native copy validates the units with `systemd-analyze verify` without installing
or starting them. Deployment verifies the first cost-only command exits0 and
the timer is enabled/active. Missing admin credentials produce an unconfigured
no-HTTP outcome. Existing ENV/provider/privacy gates remain
unchanged; unconfigured tariffs and disabled ERPNext draft sending do not create
invoices or spend on generation.

Rollback restores only replaced application files and the previous route cache,
preserving ACLs/ownership. Additive database history/tables are retained after
a partial failure; do not drop them or restore a whole live backup over concurrent
business activity. A reviewed data rollback must preserve AI audits and the
remote legacy index. Failure is not reported as a successful deployment.
Dedicated cost units are inventoried and protected. Identical active prior
units can be reused; differing/paused prior definitions require review. A
failure disables/removes only units newly created by this release, preserves
pre-existing units and their state, then reloads systemd.

After all three targets pass, run the verification tool without a target to
check source hashes, application read access, HTTPS assets and protected routes,
the final gate activation proof, unchanged live import state and copy cleanup.
Browser visual acceptance and real paid provider acceptance must be recorded
separately; native fakes do not prove an external generation completed.
