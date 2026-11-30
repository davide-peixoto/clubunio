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

Implementation and DEV rollback tests completed. Stage push, automatic deployment,
publication-flag change and www2 verification pending. Production unchanged.
