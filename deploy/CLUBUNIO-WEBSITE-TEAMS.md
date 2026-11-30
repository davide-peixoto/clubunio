# Dynamic website team data (2026-11-30)

## Scope

DEV first, then targeted Stage branch promotion and automatic RunCloud deployment.
No production deployment. No schema migration, DDL or PHPMaker import.

Website teams/training feeds now use the tenant's selected SaisonID. Imported
settings match legacy season IDs before native IDs. Missing/invalid selections
fail closed. An explicit season_id must match the current selection. team_id
selects one native team; its teams response includes public assignment DTOs.
Training additionally follows ActiveTrainingPlan and the active facility variant.
website_visible remains mandatory. Changing the training period never filters
players or staff. Hall text is included independently of the field.

Public detail fields: assignment ID and player first name/last initial; staff
name and function. No member IDs, contact details, birth dates, addresses,
financial data or private dossier fields. Active assignments and current members
only, tenant-scoped. Existing website read scope remains required; generic member
API permissions are not granted. Catalog responses do not include people.

Legacy team/season keys and SFV IDs are projected dynamically, so the website
keeps its existing media/sponsor assignments without a compiled season snapshot.

## Verification

DEV synthetic regression: deploy/check-website-team-data.php, explicit DEV guard,
transaction rollback, HTTP/Mail/Queue faked. 16 checks passed, including dynamic
season and period changes, archived-member exclusion, allowlisted fields,
missing-plan behavior and roster/staff independence. Initial cross-tenant
fixture insertion was correctly rejected by the composite FK; removed that
invalid fixture before the successful run. No fixture records remain.
PHP syntax checked; DE/EN translation checker: 3075 keys verified.

## Planned Stage data change

User explicitly approved publishing Winter times for the currently selected
season. Read-only inventory: tenant3, Winter selected, 191 active Winter rows
across all seasons, all website_visible=false. Change only active Winter slots
attached to active teams in the current season. Capture exact IDs and prior
values privately before a transactional update; preserve other periods/seasons.
No schema change. Rollback only the captured publication flags.

## Deployment status

Implementation committed main92459d02, promoted Stage4600a98d. RunCloud received
the webhook but recorded a deployment error. Root-owned hardened code denies
runcloud traversal/write access; no reset/chown or permission weakening performed.
With explicit approval, two reviewed API files deployed with baseline hash guard,
backup and preserved ACL. Stage API: team100 26 players/2 staff; 49 current-season
Winter times, no Summer rows. Teams170/190/1160 also verified. Members API403.

Exactly49 Winter rows in season74 were published after explicit user approval,
private backup /root/clubunio-releases/website-winter-publication-20261130.json.
Other seasons/periods unchanged. No schema migration. WWW2 release
www2-clubunio-dynamic-20261130-02 verified by hosting checks; ENV and DB unchanged.

## Protected automatic deployment

Owner approved a separate root-owned worker, without code write permission for
RunCloud or PHP. /usr/local/sbin/clubunio-stage-deploy.py polls only origin/stage
every60seconds via clubunio-stage-deploy.timer. Root-only state/bare repository
and per-release rollback copies live under /var/lib/clubunio-stage-deploy.
Initial revision4600a98d independently compared to the actual two-file release.
Six guard tests passed on DEV and Stage. Worker rejects migrations/dependencies,
unreviewed paths, symlinks, non-fast-forwards and runtime/source conflicts.
It never runs migrations or resets the runtime tree. Code updates use a short
Stage maintenance window, preserved ACL, PHP lint, cache rebuild and API401
health check; failures restore backed-up files. No production target exists.

RunCloud's old Git webhook is receipt history only and is NOT the deployment
authority; its existing failed jobs may remain visible. New branch updates are
handled by the protected worker. Monitor systemctl/journalctl for the new unit.
Stop automatic activation with systemctl stop clubunio-stage-deploy.timer.
The existing Stage runtime Git checkout stays untouched; state.json records the
deployed branch revision. Intentional pre-existing runtime differences remain.
