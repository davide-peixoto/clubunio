# Website organisation projection

Owner approved board/engagement integration on www2 following b3e971ea.
Prerequisite: existing club_functions.is_board migration, already completed
by the separate board release. No DDL or classification backfill here.

GET /api/v1/website/organisation requires website:organisation:read and the
integration's live catalogs.view permission. It returns assignment ID, name,
function ID, legacy function ID, role and boolean is_board only. No member IDs,
contacts, private dossiers or nested models. Active assignments, active functions
and current unarchived members only; all relations tenant-scoped. No season or
training dependency. Generic members and club_functions APIs remain forbidden
to the website token. Names are never used to determine board membership.

DEV first:10 synthetic transaction checks with rollback, native runtime lint,
route cache, anonymous401. Stage source changes applied as checked minimal patch
against native files (preserving the separately deployed board release), backup
and rollback; no full replacement from older main sources. Protected worker
baseline must be reconciled against actual Stage files before resuming promotion.
Production excluded. Website engagement defaults to previous legacy function
IDs18/19/20 pending owner's response about all non-board functions.

Stage data change: add only catalogs.view and website:organisation:read to the
existing www2 integration/profile/token. Preserve expiry, other scopes and all
human memberships/roles. Save private before-image and audit the addition.
Rollback removes only those additions against the saved before-image; keep
is_board schema, classifications and member assignments intact.

Completed: DEV checks10/10 before/after install; anonymous401. Stage scope
denied403 before activation, then eight board assignments and seven non-board
assignments returned. Website's retained engagement subset has zero assignments.
Generic members and club_functions still403. Before-image0600:
/root/clubunio-releases/website-organisation-access-before.json.
Native backups: organisation-dev-20261130-233940 and
organisation-stage-20261130-224041 under /root/clubunio-releases.
Stagec05ba6cc checkpoint verified seven files against Git; protected service
successfully confirms current revision. Native board field schema and translation
additions preserved in Stage baseline. No production change.

New scope label exists in DE/EN. Global DEV translation checker reports three
pre-existing mojibake strings in club branding, outside changed files; not fixed
or represented as a passing global check in this release.
