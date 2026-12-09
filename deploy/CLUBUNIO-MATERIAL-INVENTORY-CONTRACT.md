# Unified material inventory contract

Implementation contract, 2026-12-01. Source schema `clubora`, installed schema
mapping remains the deployment owner's responsibility. No provider calls.

## Transport

Base `/mobile/v1/clubs/{tenant}/material-inventory`. GET base calls
`MaterialInventoryService::workspace(Account,Tenant,array $filters=[])`.
POST articles/dress-sets/locations create catalogue records; PATCH those paths
with `/{id}` updates. Other POST paths: receive, transfer, return, dispose,
stocktakes, season-close. Controller wraps results in `{data: result}`.

Every mutation requires `command_key` (UUID) and `revision` (integer >=0).
Create and movement revision is 0; catalogue edits use returned record revision.
Receipt confirmation uses the issued receipt revision (normally 2), not 0.
Replays require identical actor, action and payload. Changed replay ->409.
Validation ->422, access ->403, stale revision/conflict ->409, missing ->404.
Services return arrays, never transport responses. Quantities are whole units.

## Workspace DTO

Keys always present:
- `capabilities`: booleans chief,view,manage,transfer,inventory,dispose,season_close.
- `articles`: id,revision,name,kind_code,group_code,size,number,unit,tracking,
  dress_set_id (nullable),print_overrides (object),active.
- `dress_sets`: id,revision,name,team_season_id (nullable),variant_code,
  color,manufacturer,edition,prints (object),active.
- `locations`: id,revision,name,kind,team_season_id,member_id,
  accountable_member_id (nullable IDs),active.
- `balances`: id,article_id,location_id,condition_code,quantity,revision.
- `movements`: id,operation,article_id,quantity,from_location_id,to_location_id,
  condition_code,receipt_id,command_key,snapshot,created_at.
- `legacy_review`: id,source_type,source_id,state,details.
- `lookups`: kinds,groups,conditions,dress_variants arrays of
  `{id,revision,kind,code,name,name_de,name_en,active}`. Names use locale, fallback DE.
- `historical_receipts`: id,source (`receipt`|`legacy`),title,member_id,state,
  revision(nullable for imported PDF evidence),pdf_available. No stock implied.
- `members`: `{id,name}`; `teams`: `{id,name,season_id}`. Only authorized choices.
- `pagination`: page,has_more (movement history, 50/page).

Filters: location_id,article_id,team_season_id,member_id,page. Inventory rows
are always ownership-scoped before filters. Member/parent clients receive only
own/represented member locations; trainers only own current team locations and
explicitly team-attributed member locations. A roster assignment never exposes
direct personal or other-team custody. No contact information is exposed.

## Method payloads

Common fields above are mandatory, unlisted fields rejected/ignored by validation.
`saveArticle(actor,tenant,?id,input)`: name,kind_code,group_code,size (optional),
number (optional),unit (optional default piece),tracking (`quantity`|`individual`),
dress_set_id (nullable),print_overrides (optional object),active (default true).
`saveDressSet`: name,team_season_id (nullable),variant_code,color,manufacturer,
edition (optional strings),prints (optional object),active.
`saveLocation`: name,kind (`warehouse`|`team`|`member`|`repair`),team_season_id
(team required; optional for member custody attributed to that team),member_id
(member required),accountable_member_id (team required),active. Existing location
custody identity cannot be changed; create a target and physically transfer.
These return the saved DTO with id and incremented revision.
`saveLookup(actor,tenant,?id,input)` uses kind (`kinds`|`groups`|`conditions`|
`dress_variants`),code (lowercase stable identifier),name_de,name_en,active.
Code and kind are immutable after creation. Existing lookup revision required.
API POST lookups / PATCH lookups/{id} follows the catalogue contract.

Print objects have optional `front`,`back`,`sleeve`,`shorts` objects, each with
optional sponsor,text,color,edition strings. Article print overrides merge by
position and field over dress defaults. Snapshot includes both and effective
prints; later catalogue edits never rewrite existing snapshots.

`receive`: article_id,to_location_id,quantity,condition_code,note(optional).
`transfer`: article_id,from_location_id,to_location_id,quantity,condition_code,
to_condition_code(optional; defaults to source condition),note(optional).
Destination member or accountable team generates issued receipt;
no signature is invented. Transferring to warehouse/repair does not need receipt.
The same `transfer` method/POST also accepts a bundle instead of article fields:
from_location_id,to_location_id,note(optional),items(array 1..100), each item has
article_id,quantity(1..10000),condition_code,to_condition_code(optional).
The same article may occur in different source condition buckets. Repeated
(article_id,condition_code) pairs are rejected before any movement with localized
422 validation on items.{index}.condition_code, even if target conditions differ.
`transferBundle()` is the explicit equivalent. It returns id(command ID),
operation='transfer_bundle',revision=1,receipt_id,movement_ids,balance_ids.
All items commit or roll back together and produce ONE multi-position receipt.
Receipt snapshot.inventory.items preserves each item's dress/default/effective
prints; a shared receipt can therefore be referenced by multiple movements.
`transferDressSet(actor,tenant,input)` / POST dress-transfers: dress_set_id,
from_location_id,to_location_id,note(optional),lines (same item fields as above).
Every line must belong to that active dress set. Result has operation
`dress_transfer`, id(command ID),revision=1,receipt_id,movement_ids,balance_ids.
`returnMaterial`: same transfer payload, destination warehouse/repair/team only.
Trainer returns are member-to-own-team only; warehouse returns require global
transfer permission. Changed return conditions do not require a stocktake hack.
`dispose`: article_id,from_location_id,quantity,condition_code,
disposition (`write_off`|`destroy`|`lost`),reason(required); accounting depreciation
is not performed and is not a physical movement kind.
`stocktake`: article_id,location_id,condition_code,counted_quantity,reason(required),
balance_revision(required; 0 for absent bucket). Creates explicit difference,
never a silent balance overwrite.
Movement results: `{id,operation,revision:1,receipt_id:null|int,balance_ids:[int]}`.
Transfers never create an extra stock copy. Zero/negative quantities forbidden;
individual article aggregate outstanding quantity cannot exceed one.

`closeSeason`: season_id,target_season_id(nullable),transfers(array, default[]),
reason(required). Each transfer: from_location_id,to_location_id. All source team
locations must be in source season; target must be warehouse or same team's
target season. All outstanding balances must be accounted for, else409.
Returns `{id,operation:'season_close',revision:1,movement_ids:[int]}`.

## Authorization and reconciliation

Fresh `material_inventory` rights: view,manage,transfer,inventory,dispose,
season_close. Chief is admin/office or explicit manage+view grant. Trainer rights
never imply warehouse access: reuse TeamMaterialAccess for current owned teams.
`MaterialInventoryAccess` public methods: ready():bool (schema installed),
enabled(Tenant):bool (persistent inventory_cutovers, NOT App visibility),
capabilities(Account,Tenant):array, canEnter(Account,Tenant):bool. New paths require
cutover enabled; old stock writes are blocked while enabled. App hiding never
reactivates old writes. Migration creates cutovers for existing tenants only.
New tenants require explicit cutover/lookup provisioning, no automatic stock.
Members/parents have read only own/represented inventory, using existing access.
All movement writes serialize on tenant row and lock balances within transaction;
UUID journal and receipt creation commit atomically. Revocation rechecked inside.

Historical personal receipts and team handovers are staged by explicit replay-safe
`MaterialInventoryReconciliationService::stage(actor,tenant)` as review entries.
They are NOT opening stock. Their overlapping custody cannot be established from
historical signed documents alone. Staged details include source quantities,
linked handovers, receipts, hashes, returns and events. Chief explicitly calls
`MaterialInventoryReconciliationService::reconcile(actor,tenant,reviewId,input)`:
revision=review revision, command_key,article_id,location_id,condition_code,
counted_quantity,balance_revision,evidence(min10 chars). This books only the
difference from actual existing bucket, marks review resolved and stores evidence
atomically. It never adds together signed documents. Snapshots/signatures stay
unchanged. stage() is replay-safe, no new quantity or signature is fabricated.
The route may be named resolve, but the PHP method is `reconcile`, not `resolve`.

## Receipt operations

GET receipts/{id}: `receipt(actor,tenant,id)` -> id,revision,state,snapshot,
snapshot_hash,confirmed_at,can_confirm. GET receipts/{id}/pdf:
`receiptPdf(actor,tenant,id)` -> private PDF response using existing renderer and
inventory-scoped access, no documents.* grant. POST receipts/{id}/confirm:
`confirmReceipt(actor,tenant,id,input)` -> same receipt DTO, requires command_key,
revision (receipt revision), accepted=true. Only existing documentSigners may
confirm; being chief/trainer alone is insufficient. Already confirmed receipts
are immutable. Idempotent identical confirmation commands return stored result.
Confirmation is account-bound acknowledgement, not a drawn/qualified signature.
Structured prints and team context are included in immutable snapshot and PDF.

Historical regular and imported PDF receipts use distinct namespaces. Public
helpers: historicalReceiptIds(actor,tenant,source='receipt'):array,
historicalReceipts(actor,tenant):array,
historicalReceiptPdf(actor,tenant,source,id,original=false):Response.
GET historical-receipts/{source}/{id}/pdf can call that helper. Imported legacy
PDFs keep the exact original/signed bytes and hash validation. Access uses original
personal representation, explicit historical team handover provenance or global
inventory view, never mere roster membership. Regular historical receipts also
remain accessible through receipt()/receiptPdf(); no fictitious opening stock.

## Installed Stage authorization ABI

Material-only compatibility helpers on MaterialInventoryAccess:
representedDocuments(Account,Tenant,bool ownOnly=false):Builder and
documentSigners(Account,Tenant):Builder. Modern represented/parent scope methods
with at least four parameters retain the exact documents policy and existing
documentSigners() delegation. The older Stage three-parameter ABI is intersected
with fresh active account/tenant membership and an approved tenant/account/member
link: self, or manual/noncanonical parent for a child strictly under 18 (including
birthday/leap-day boundary). canonical_representative_login links are excluded:
the old schema cannot prove granular canonical rights. Unknown birth dates,
future birth dates, unapproved links, different tenants and staff-only authority
never confer parent signature rights. If link source metadata is absent, only
approved own links remain eligible. The installed legacy represented policy is
still applied first; this adapter cannot widen it. No auth/representative schema
or global service is promoted by the material release. Native Stage synthetic
confirmation/PDF checks remain required before activation.

Receipt scope adapter needs a union type addition in MaterialReceiptService only:
`TeamMaterialReceiptScope|MaterialInventoryReceiptScope|null`, allowing create/issue
strictly for the locked recorded transfer. No documents.* grants. Inventory-linked
legacy return entry points must reject writes and direct to shared inventory path,
preventing a parallel return ledger from changing custody independently.
