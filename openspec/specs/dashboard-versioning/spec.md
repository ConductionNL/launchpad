---
status: done
---

# Dashboard Versioning Specification

## Purpose

Enable version history and one-click restoration for LaunchPad dashboards. The feature delegates storage strategy to the underlying content backend: dashboards stored in Nextcloud Files (via the `groupfolder` backend) use NC's native file versioning; dashboards in the database backend use a dedicated `oc_launchpad_dash_versions` table. All APIs are backend-agnostic.

## Data Model

### Database Backend (Default)

Each dashboard version snapshot is stored in `oc_launchpad_dash_versions` with:
- **id**: Auto-increment integer primary key
- **dashboardUuid**: UUID of the parent dashboard
- **versionNumber**: INT (auto-incremented per-dashboard, monotonic, starting at 1)
- **snapshotJson**: MEDIUMTEXT containing the full widget tree and metadata at that point
- **createdBy**: VARCHAR(64) Nextcloud user ID of the version creator
- **createdAt**: TIMESTAMP of snapshot creation
- **note**: TEXT NULL for optional version label/annotation
- Composite unique index on `(dashboardUuid, versionNumber)` for fast per-dashboard lookups
- Retention: automatically prune oldest versions beyond the 50-most-recent per dashboard

### GroupFolder Backend

Versions are stored via `\OCP\IVersionManager` on the dashboard's JSON file in Nextcloud Files. LaunchPad does NOT manage retention — Nextcloud's own versioning policies apply. If versioning is unavailable, the API gracefully returns `{versions: [], modeSupported: false}` with HTTP 200.

## Requirements

### Requirement: REQ-VERS-002 Explicit Snapshot Creation

The system MUST expose POST /api/dashboards/{uuid}/versions to allow users to explicitly create labelled snapshots with an optional note, independent of automatic debouncing.

#### Scenario: Create a named snapshot

- GIVEN a dashboard "My Dashboard" and a logged-in user "alice"
- WHEN alice sends POST /api/dashboards/{uuid}/versions with body `{"note": "Before major redesign"}`
- THEN the system MUST create a new version snapshot with the provided note
- AND the snapshot MUST be immediately queryable via GET /api/dashboards/{uuid}/versions
- AND the response MUST return HTTP 201 with the new version object including versionNumber

#### Scenario: Explicit snapshot bypasses debounce

- GIVEN a dashboard with an automatic snapshot captured at t=10s
- WHEN the user sends POST /api/dashboards/{uuid}/versions with a note at t=30s (within the 60s debounce window)
- THEN the system MUST create the explicit snapshot immediately (debounce does NOT apply)
- AND the response MUST return HTTP 201

@e2e exclude covered by DashboardVersionServiceTest::testExplicitSnapshotBypassesDebounce and DashboardVersionApiControllerTest::testCreateVersionReturns201WithThePersistedRow (phpunit)

#### Scenario: Empty note is valid

- GIVEN a user creates an explicit snapshot
- WHEN the request body contains `{"note": ""}` or omits note entirely
- THEN the snapshot MUST be created with `note = NULL`
- AND the API MUST return HTTP 201

#### Scenario: Only owners and admins can create

- GIVEN dashboard "My Dashboard" owned by "alice"
- WHEN user "bob" (non-owner, non-admin) sends POST /api/dashboards/{uuid}/versions
- THEN the system MUST return HTTP 403
- AND no snapshot MUST be created

### Requirement: REQ-VERS-003 List Versions

The system MUST expose GET /api/dashboards/{uuid}/versions returning an ordered list of available versions, newest first, with metadata but NOT full snapshot content.

#### Scenario: List versions for a dashboard with history

- GIVEN a dashboard with 5 version snapshots
- WHEN a user sends GET /api/dashboards/{uuid}/versions
- THEN the response MUST return HTTP 200 with an array of 5 version objects
- AND each object MUST include: versionNumber, createdBy, createdAt, note (may be null), sizeBytes
- AND the array MUST be ordered newest-first (highest versionNumber first)

#### Scenario: List versions backend-agnostic

- GIVEN a dashboard stored in groupfolder backend
- WHEN a user calls GET /api/dashboards/{uuid}/versions
- THEN the system MUST resolve to `IVersionManager` file-versions and map each file-version to a compatible response object
- AND the response format MUST be identical to database backend (versionNumber synthesized from file-version timestamp, createdBy from NC user ID if available, etc.)

@e2e exclude never built: the groupfolder backend does not exist. `Dashboard` has no `contentBackend` field, so `DashboardVersionService::isGroupfolderBacked()` (lib/Service/DashboardVersionService.php:588) always answers false, `IVersionManager` is never called anywhere in lib/ (it appears only in a doc comment), and every dashboard is database-backed; only the dispatch stub is pinned, by DashboardVersionServiceTest::testGroupfolderBackedDashboardReturnsSoftFail

#### Scenario: List versions for a dashboard with no snapshots

- GIVEN a dashboard that exists but has no version snapshots
- WHEN a user sends GET /api/dashboards/{uuid}/versions
- THEN the response MUST return HTTP 200 with an empty array `[]`
- AND NOT HTTP 404 (the dashboard exists, it just has no history yet)

#### Scenario: Soft-failure for unavailable versioning

- GIVEN a dashboard on groupfolder backend and NC versioning is disabled or unavailable
- WHEN a user sends GET /api/dashboards/{uuid}/versions
- THEN the response MUST return HTTP 200 with body `{versions: [], modeSupported: false}`
- AND MUST NOT return HTTP 500 or raise an error
- AND the UI SHOULD show "version history disabled" to the user

@e2e exclude never built: the groupfolder backend does not exist. `Dashboard` has no `contentBackend` field, so `DashboardVersionService::isGroupfolderBacked()` (lib/Service/DashboardVersionService.php:588) always answers false, `IVersionManager` is never called anywhere in lib/ (it appears only in a doc comment), and every dashboard is database-backed; the soft-fail envelope is pinned by DashboardVersionServiceTest::testGroupfolderBackedDashboardReturnsSoftFail and the dialog's message by src/modals/__tests__/VersionHistoryModal.spec.js 'says so when versioning is not supported for the dashboard'

#### Scenario: Only owners and admins can list

- GIVEN dashboard "My Dashboard" owned by "alice"
- WHEN user "bob" (non-owner, non-admin) sends GET /api/dashboards/{uuid}/versions
- THEN the system MUST return HTTP 403
- AND no version list MUST be disclosed

### Requirement: REQ-VERS-004 Fetch Version Snapshot

The system MUST expose GET /api/dashboards/{uuid}/versions/{versionNumber} returning the full snapshot content at that version.

#### Scenario: Fetch a specific version snapshot

- GIVEN a dashboard with version 3 containing a snapshot
- WHEN a user sends GET /api/dashboards/{uuid}/versions/3
- THEN the response MUST return HTTP 200 with the full snapshotJson body (widget tree, metadata, etc.) exactly as stored
- AND the response MUST be identical to the current dashboard content if version 3 is the latest

#### Scenario: Fetch non-existent version

- GIVEN a dashboard with 5 versions (versionNumber 1..5)
- WHEN a user sends GET /api/dashboards/{uuid}/versions/99
- THEN the system MUST return HTTP 404
- AND the response MUST indicate "version not found"

#### Scenario: Only owners and admins can fetch

- GIVEN dashboard owned by "alice"
- WHEN user "bob" sends GET /api/dashboards/{uuid}/versions/3
- THEN the system MUST return HTTP 403

### Requirement: REQ-VERS-005 Restore Version

The system MUST expose POST /api/dashboards/{uuid}/versions/{versionNumber}/restore to replace the current dashboard content with a historical snapshot. The restore operation is itself reversible — a pre-restore snapshot is automatically created.

#### Scenario: Restore a previous version

- GIVEN a dashboard with 5 versions, current content at version 5
- WHEN a user sends POST /api/dashboards/{uuid}/versions/3/restore
- THEN the system MUST:
  1. Capture the current state as a NEW version snapshot BEFORE overwriting, only when the newest version differs from it (here version 5 equals it, so none is written)
  2. Replace the dashboard content with version 3's snapshotJson
  3. Record the restored content as a new version with note "Restored version 3" (REQ-VERSUI-003)
  4. Return HTTP 200 with the newly restored state
- AND subsequent GET /api/dashboards/{uuid}/versions MUST list "Restored version 3" as the newest version (versionNumber 6)

#### Scenario: Restore is reversible

- GIVEN a user restored version 3, creating version 6
- WHEN they later send POST /api/dashboards/{uuid}/versions/5/restore
- THEN the content returns to the original version 5 state
- AND version 6 still holds version 3's content, and a new version 7 "Restored version 5" holds version 5's

#### Scenario: Restore to the current version is a no-op

- GIVEN a dashboard at version 5 (current)
- WHEN a user sends POST /api/dashboards/{uuid}/versions/5/restore
- THEN the system MUST return HTTP 200 (idempotent)
- AND NO new snapshot MUST be created (content unchanged)

#### Scenario: Restore non-existent version

- GIVEN a dashboard with 5 versions
- WHEN a user sends POST /api/dashboards/{uuid}/versions/99/restore
- THEN the system MUST return HTTP 404
- AND no content MUST be modified

#### Scenario: Only owners and admins can restore

- GIVEN dashboard owned by "alice"
- WHEN user "bob" sends POST /api/dashboards/{uuid}/versions/3/restore
- THEN the system MUST return HTTP 403
- AND content MUST NOT be modified

#### Scenario: Restore updates the modified timestamp

- GIVEN a dashboard last modified at 2026-03-01 10:00:00
- WHEN a user restores a version
- THEN the dashboard's updatedAt MUST be set to the current timestamp (2026-03-01 10:15:00 or whenever the restore occurs)
- AND subsequent GET /api/dashboard/{uuid} MUST reflect the new updatedAt

### Requirement: REQ-VERS-006 Version Retention

The database backend MUST keep at most the 50 most recent versions per dashboard, pruning the oldest beyond that,
but MUST never prune the published version, the scheduled version or the newest version, whatever their age.
Pruning MUST NOT renumber survivors.

#### Scenario: The published version is old

- **GIVEN** a dashboard with 60 versions whose published version is number 3
- **WHEN** pruning runs
- **THEN** version 3 MUST survive, 50 versions in total MUST remain including 3, and the numbering MUST be unchanged

@e2e exclude needs 60 versions; pinned by PHPUnit on DashboardVersionMapper pruning with the published version below the cutoff

#### Scenario: Automatic pruning in database backend

- **GIVEN** a dashboard with 50 versions, none older than the published one
- **WHEN** a 51st is written
- **THEN** the oldest MUST be removed and 50 MUST remain

#### Scenario: GroupFolder backend defers to Nextcloud

- **GIVEN** a groupfolder-backed dashboard with file-versions
- **WHEN** versions are created and Nextcloud's own retention policy applies
- **THEN** LaunchPad MUST NOT prune Nextcloud file-versions itself

@e2e exclude never built: the groupfolder backend does not exist; every dashboard is database-backed

#### Scenario: Pruning does not affect versionNumber sequence

- **GIVEN** a database-backed dashboard where versions 1..10 were pruned and 11..60 remain
- **WHEN** a new snapshot is created
- **THEN** it MUST be version 61, and the numbering from 11 onwards MUST be unbroken

#### Scenario: Edge case — exactly 50 versions

- **GIVEN** a dashboard with exactly 50 versions, the published one among the newest
- **WHEN** a new snapshot is created
- **THEN** version 51 MUST exist, version 1 MUST be pruned, and exactly 50 MUST remain

### Requirement: REQ-VERS-007 Restore Audit Trail

The system MUST emit a Nextcloud activity event for every restore, enabling audit and history reconstruction.

#### Scenario: Activity event on restore

- GIVEN a user "alice" restores dashboard {uuid} from version 3
- WHEN the restore completes
- THEN the system MUST emit a Nextcloud activity event with type `dashboard_restored`
- AND the event data MUST include: dashboardUuid, restoredFrom (versionNumber), restoredBy (alice), restoredAt (current timestamp)
- AND admins viewing the activity log MUST see this event

@e2e exclude never built: `Extension::EVENT_RESTORED` ('dashboard_restored', lib/Activity/Extension.php:90) is declared, but nothing publishes it; `DashboardVersionService::restoreVersion()` emits no activity (the spec's Implementation Notes list REQ-VERS-007 as deferred)

#### Scenario: Activity events include full context

- GIVEN a restore event is emitted
- WHEN an admin queries the activity log
- THEN the event MUST be human-readable (e.g., "Alice restored dashboard 'My Dashboard' from version 3")
- AND the event MUST link to the dashboard (via uuid) if the activity UI supports it

@e2e exclude never built: no `dashboard_restored` activity is ever published (see Activity event on restore), so there is no event whose wording or link could be checked

#### Scenario: Automatic snapshots do NOT emit activity

- GIVEN a PUT operation creates an automatic snapshot (debounced)
- WHEN the snapshot is created
- THEN NO activity event MUST be emitted (only explicit restores audit)
- NOTE: Automatic snapshots may emit less critical audit logs if desired, but activity events are reserved for restore actions

### Requirement: REQ-VERS-008 Mode-Aware Backend

The system MUST transparently adapt all version endpoints to the dashboard's content backend (database vs. groupfolder file). The caller MUST NOT need to know which backend is in use.

#### Scenario: Database backend returns versions from table

- GIVEN a database-backed dashboard
- WHEN a user calls GET /api/dashboards/{uuid}/versions
- THEN the system MUST query oc_launchpad_dash_versions table
- AND return version objects constructed from DB rows
- AND each version MUST have a canonical versionNumber (INT)

#### Scenario: GroupFolder backend returns file-versions

- GIVEN a groupfolder-backed dashboard with a file at /user_files/Group%20Folder/dashboard.json and 3 NC file-versions
- WHEN a user calls GET /api/dashboards/{uuid}/versions
- THEN the system MUST call `IVersionManager::getVersions()` on the file
- AND map each file-version object to a compatible response format
- AND synthesize versionNumber from file-version timestamp if NC doesn't provide one, ensuring monotonic ordering

@e2e exclude never built: the groupfolder backend does not exist. `Dashboard` has no `contentBackend` field, so `DashboardVersionService::isGroupfolderBacked()` (lib/Service/DashboardVersionService.php:588) always answers false, `IVersionManager` is never called anywhere in lib/ (it appears only in a doc comment), and every dashboard is database-backed

#### Scenario: GroupFolder backend fetch snapshot

- GIVEN a groupfolder-backed dashboard and a user requests GET /api/dashboards/{uuid}/versions/2
- WHEN the request is made
- THEN the system MUST retrieve the specific file-version from NC (not from the current live file)
- AND return the full file content
- AND return HTTP 200 with the version body

@e2e exclude never built: the groupfolder backend does not exist. `Dashboard` has no `contentBackend` field, so `DashboardVersionService::isGroupfolderBacked()` (lib/Service/DashboardVersionService.php:588) always answers false, `IVersionManager` is never called anywhere in lib/ (it appears only in a doc comment), and every dashboard is database-backed; the stub's 404 is pinned by DashboardVersionServiceCoverageTest::testFetchSnapshotOnGroupfolderDashboardThrowsNotFound

#### Scenario: GroupFolder backend restore

- GIVEN a groupfolder-backed dashboard at version 5
- WHEN a user sends POST /api/dashboards/{uuid}/versions/3/restore
- THEN the system MUST:
  1. Capture current content as a new file-version (NC creates this automatically when the file is written)
  2. Call the NC file-version revert API to restore version 3
  3. Return HTTP 200
- AND the content MUST revert to version 3's state

@e2e exclude never built: the groupfolder backend does not exist. `Dashboard` has no `contentBackend` field, so `DashboardVersionService::isGroupfolderBacked()` (lib/Service/DashboardVersionService.php:588) always answers false, `IVersionManager` is never called anywhere in lib/ (it appears only in a doc comment), and every dashboard is database-backed; the stub's refusal is pinned by DashboardVersionServiceCoverageTest::testRestoreVersionRefusesGroupfolderDashboard

#### Scenario: Mode detection is automatic

- GIVEN a dashboard object
- WHEN version endpoints are called
- THEN the system MUST check the dashboard's `contentBackend` field or equivalent to determine mode
- AND route the call accordingly WITHOUT requiring a mode parameter in the API request

@e2e exclude never built: the groupfolder backend does not exist. `Dashboard` has no `contentBackend` field, so `DashboardVersionService::isGroupfolderBacked()` (lib/Service/DashboardVersionService.php:588) always answers false, `IVersionManager` is never called anywhere in lib/ (it appears only in a doc comment), and every dashboard is database-backed; with one backend there is no routing to observe, and the endpoints taking no mode parameter is what every test in tests/e2e/dashboard-versioning.spec.ts already calls

### Requirement: REQ-VERS-009 Soft-Failure Tolerance

The system MUST degrade gracefully when version storage is unavailable, returning HTTP 200 with an indication that versioning is not available, rather than raising HTTP 5xx errors.

#### Scenario: GroupFolder versioning disabled

- GIVEN a groupfolder-backed dashboard and NC File versioning is disabled
- WHEN a user calls GET /api/dashboards/{uuid}/versions
- THEN the response MUST be HTTP 200 with body `{versions: [], modeSupported: false}`
- AND no error MUST be logged (this is expected behavior)

@e2e exclude never built: the groupfolder backend does not exist. `Dashboard` has no `contentBackend` field, so `DashboardVersionService::isGroupfolderBacked()` (lib/Service/DashboardVersionService.php:588) always answers false, `IVersionManager` is never called anywhere in lib/ (it appears only in a doc comment), and every dashboard is database-backed; the envelope is pinned by DashboardVersionServiceTest::testGroupfolderBackedDashboardReturnsSoftFail

#### Scenario: IVersionManager unavailable

- GIVEN a groupfolder-backed dashboard
- WHEN `IVersionManager` is not accessible or throws an exception
- THEN the system MUST catch the exception and return HTTP 200 `{versions: [], modeSupported: false}`
- AND a warning MAY be logged for ops visibility

@e2e exclude never built: the groupfolder backend does not exist. `Dashboard` has no `contentBackend` field, so `DashboardVersionService::isGroupfolderBacked()` (lib/Service/DashboardVersionService.php:588) always answers false, `IVersionManager` is never called anywhere in lib/ (it appears only in a doc comment), and every dashboard is database-backed

#### Scenario: Database connection error is NOT soft-fail

- GIVEN a database-backed dashboard and the database is unreachable
- WHEN a user calls GET /api/dashboards/{uuid}/versions
- THEN the system MUST return HTTP 500 (database errors are NOT soft-fail conditions)
- AND an error MUST be logged
- NOTE: Soft-fail applies only to Nextcloud versioning unavailability (groupfolder mode), not database unavailability

@e2e exclude needs a database fault: e2e cannot make the instance's database unreachable for one request; the 500 mapping of an unexpected service failure is pinned by DashboardVersionApiControllerRestoreTest::testRestoreVersionHidesAndLogsUnexpectedFailures and DashboardVersionApiControllerTest::testCreateVersionHidesUnexpectedFailureDetail

#### Scenario: Graceful degradation UI hint

- GIVEN the API returns `{versions: [], modeSupported: false}` for a groupfolder dashboard
- WHEN the frontend receives this response
- THEN the UI SHOULD display "Version history is not available for this dashboard"
- AND the restore button SHOULD be disabled or hidden

@e2e exclude never built: the groupfolder backend does not exist. `Dashboard` has no `contentBackend` field, so `DashboardVersionService::isGroupfolderBacked()` (lib/Service/DashboardVersionService.php:588) always answers false, `IVersionManager` is never called anywhere in lib/ (it appears only in a doc comment), and every dashboard is database-backed, so no server answers `modeSupported: false`; the dialog's message is pinned by src/modals/__tests__/VersionHistoryModal.spec.js 'says so when versioning is not supported for the dashboard' and the hidden entry by src/views/__tests__/ViewsVersionHistory.spec.js 'REQ-VERSUI-001: an unsupported dashboard hides the entry'

### Requirement: The owner sees the version history (REQ-VERSUI-001)

The versions of a dashboard MUST be the tab Versions of the dashboard settings (dashboards REQ-DASH-039, board
`launchpad/LpVersions`), offered to the dashboard owner, to administrators and to people who may change the dashboard,
when versioning is supported for it. There MUST be no "Version history" entry in the dashboard menu or in More. The
tab MUST list versions newest first in the columns When, By, What changed and Status, with View per version. Status
MUST mark the published version Published, the draft Draft, and a scheduled draft Draft plus "Goes live {when}";
history rows carry no badge. The intro MUST say that one version is published and newer work is a draft until
published.

#### Scenario: Owner opens the history

- **GIVEN** Femke owns "Intranet Zuiddrecht" with version 14 published and draft 15 scheduled for Monday 08:00
- **WHEN** she opens the dashboard settings and chooses Versions
- **THEN** the list shows 15 first with Draft and "Goes live Mon 08:00", 14 with Published, the older ones with no
  badge, and View on every row

#### Scenario: Colleague sees no entry

- **GIVEN** Jan can view but may not change "Intranet Zuiddrecht" and is not an administrator
- **WHEN** he opens More on the dashboard
- **THEN** no version entry is shown and he cannot open the dashboard settings

#### Scenario: Unsupported dashboard

- **GIVEN** a groupfolder-backed dashboard for which `modeSupported` is false
- **WHEN** the owner opens the tab Versions
- **THEN** the tab says this dashboard keeps no versions

@e2e exclude never built: the groupfolder backend does not exist; every dashboard is database-backed, so no dashboard answers `modeSupported: false`

### Requirement: A person can save a named version (REQ-VERSUI-002)

The history dialog MUST offer "Save this version now" with an optional note, calling the explicit snapshot endpoint, and the new version MUST appear at the top of the list.

#### Scenario: Named snapshot

- **GIVEN** Sanne is about to rearrange her dashboard
- **WHEN** she types "before the reorganisation" and saves a version
- **THEN** the list shows a new top entry with that note

### Requirement: Restoring asks first and can be undone (REQ-VERSUI-003)

Restore MUST ask for confirmation naming the version date (board `launchpad/LpRestoreVersion`) and say that the
restored version becomes a draft colleagues see only after it is published. It MUST restore through the restore
endpoint, which writes the restored content to the working copy (placements, columns, look and language variants)
and one new version with note "Restored version {n}"; it MUST NOT publish. The page MUST then show the current
version with the draft bar, and the message after restoring MUST say it is a draft, with Undo.

#### Scenario: Restore last week's layout

- **GIVEN** Femke's dashboard has version 14 published and she wants version 12 back
- **WHEN** she restores 12 and confirms
- **THEN** version 16 holds 12's layout, 14 stays published, the draft bar shows, and the list holds the previous
  draft so the restore can be reversed

### Requirement: Each automatic version says what changed (REQ-VERSUI-004)

An automatic snapshot (REQ-VERS-010) MUST carry a note of at most 120 characters that names what changed since the
previous snapshot: "Dashboard renamed to {name}", "Columns from {old} to {new}", "Widget {title} added", "Widget
{title} removed", "Widget {old} renamed to {new}", "Widget {title} moved", "Widget {title} resized". When more than one
thing changed, the note MUST name the first and count the rest ("Widget Inbox added and 2 more changes"). A widget is
named by its title, else by its type. An explicit snapshot with a note of its own (REQ-VERSUI-002) MUST keep that note.
Notes MUST be in the language of the person who made the change.

#### Scenario: A widget moved

- **GIVEN** Pieter moves the widget Nieuws on Intranet Zuiddrecht
- **WHEN** the snapshot is written
- **THEN** the Versions tab shows "Widget Nieuws moved" by Pieter Jansen

#### Scenario: Several changes at once

- **GIVEN** Femke adds the widget Inbox, removes Oud nieuws and changes the columns from 8 to 12 in one save
- **WHEN** the snapshot is written
- **THEN** its note reads "Widget Inbox added and 2 more changes"

### Requirement: A template update is noted as such (REQ-VERSUI-005)

When a template re-sync (admin-templates REQ-RESYNC-001) changes a copy, the version it writes MUST name the template as
its author ("Template {name}") and MUST carry the note "Updated from the template", instead of the administrator who
ran the re-sync and a list of widget changes.

#### Scenario: Intranet updated from its template

- **GIVEN** Intranet Zuiddrecht is a copy of template "Intranet"
- **WHEN** the administrator re-syncs the template
- **THEN** the copy's Versions tab shows a version by "Template Intranet" with "Updated from the template"

### Requirement: Every save makes one version of the whole dashboard (REQ-VERS-010)

Every successful Save of edit mode (dashboards REQ-EDIT-002) and every successful save of the dashboard settings
window MUST create exactly one automatic version of the dashboard, with no debounce. The version MUST hold the whole
dashboard after the save: its fields (name, description, columns, own look), every widget with its position, size,
content and visibility rules, and every language variant (language, name, description, widget tree, primary). It
MUST be written in the same transaction as the save, so a refused or failed save creates no version. The new version
is the draft until it is published (dashboards REQ-PUB-001), unless the dashboard has no readers (REQ-PUB-002).
Restoring a version (REQ-VERS-005) MUST bring back everything it holds, language variants included.

#### Scenario: A widget change makes a version

- **GIVEN** Ruben's shared dashboard "My Dashboard" with version 4 published
- **WHEN** he changes the title of a text widget in edit mode and chooses Save
- **THEN** the Versions tab MUST list version 5 at the top as Draft and 4 as Published
- **AND** restoring version 4 MUST bring the old title back, as a draft

#### Scenario: Two saves in a minute make two versions

- **GIVEN** a dashboard
- **WHEN** the owner saves edit mode twice within 30 seconds, with a change each time
- **THEN** two new versions MUST be listed, the newest as the draft

#### Scenario: Saving the dashboard settings makes a version

- **GIVEN** the owner sets an accent colour under Own look
- **WHEN** they choose Save in the dashboard settings window
- **THEN** one new version MUST be listed, holding the new accent colour, and readers MUST keep the published colour
  until it is published

#### Scenario: A version holds every language

- **GIVEN** "Intranet" has Dutch and English variants
- **WHEN** the owner renames the English variant in the Languages tab and saves
- **THEN** the new version's snapshot MUST hold both variants with the new English name, and restoring the version
  before it MUST bring the old English name back

@e2e exclude covered by DashboardSnapshotTranslationsTest::testASnapshotHoldsEveryLanguage and DashboardSnapshotTranslationsTest::testRestoringPutsBackEveryLanguage (phpunit)


#### Scenario: A failed save makes no version

- **GIVEN** a save that the server refuses with 403
- **THEN** no version MUST be added

### Requirement: The first version keeps the state before the change (REQ-VERS-011)

When a dashboard has no versions yet, its first save MUST store two versions: first the dashboard as it was before
the save, then as it is after. So the Versions tab always offers a state to go back to.

#### Scenario: The first save of an old dashboard

- **GIVEN** "My Dashboard" has no versions ("No versions saved yet")
- **WHEN** Ruben moves a widget in edit mode and chooses Save
- **THEN** the Versions tab MUST list two versions
- **AND** restoring the older one MUST put the widget back where it was

### Requirement: A person can view an older version on the page (REQ-VERSUI-006)

Whoever may open the Versions tab (the owner, an administrator, a person who may change the dashboard) MUST be able
to view any listed version on the dashboard page, read-only, with real widgets, at `?version={n}` (board
`launchpad/LpViewVersion`): from View per version and View this version on the tab, and from View published
version on the draft bar. A bar under the header MUST read "You are viewing the version of {when} by {who}. Only you
see this view; colleagues see the version of {when}." with Back to the current version and Restore this version. The
page MUST offer no Edit, no widget actions and no Add widget while viewing; the line under the title MUST name the
version number. Restore this version MUST ask as REQ-VERSUI-003 and then open the current version, now a draft. A
plain reader MUST get 403 on `?version=`, a pruned number 404.

#### Scenario: View, restore from the bar, back

- **GIVEN** Femke on the Versions tab of "Intranet Zuiddrecht" with 15 versions
- **WHEN** she chooses View on version 12
- **THEN** the page MUST show version 12 with the bar and no Edit
- **WHEN** she chooses Restore this version and confirms
- **THEN** version 16 MUST be written as a draft with the content of 12, the page MUST show the current version with
  the draft bar, and version 14 MUST stay published
- **WHEN** she instead chooses Back to the current version
- **THEN** the page MUST show the working copy and nothing MUST be written

#### Scenario: A reader may not view versions

- **GIVEN** Jan may only view the dashboard
- **WHEN** he opens the page with `?version=12`
- **THEN** the server MUST answer 403 and he MUST see no version bar

## Non-Functional Requirements

- **Performance**: GET /api/dashboards/{uuid}/versions MUST return within 500ms for dashboards with up to 50 versions. Restore operations MUST complete within 2 seconds.
- **Consistency**: The 60-second debounce window MUST be enforced consistently even under concurrent requests from different users on the same dashboard.
- **Storage**: Database backend MUST prune to 50 versions per dashboard; each MEDIUMTEXT snapshot can store up to 16MB of JSON.
- **Auditability**: Every restore action MUST be logged via Nextcloud activity with full context (uuid, version, user, timestamp).
- **Accessibility**: Version list UI MUST be keyboard-operable and screen-reader friendly.
- **Localization**: All error messages and activity event descriptions MUST support English and Dutch.

## Implementation Notes

### Implemented (this change)
- REQ-VERS-001 (Snapshot creation on PUT): `DashboardApiController::update()` calls the private `captureAutomaticSnapshot()` after every successful update which delegates to `DashboardVersionService::captureSnapshot()` with `explicit: false`. Debounce keyed `launchpad_ver_debounce_{uuid}` (TTL = `DashboardVersionService::DEBOUNCE_SECONDS = 60`) backed by `ICacheFactory::createDistributed('launchpad_versioning')`. Failures are log-and-swallow so the user's PUT response is never affected.
- REQ-VERS-002 (Explicit snapshot): `POST /api/dashboards/{uuid}/versions` → `DashboardVersionApiController::createVersion()` → `DashboardVersionService::createExplicitSnapshot()`. Calls `captureSnapshot(... explicit: true)` which bypasses the debounce.
- REQ-VERS-003 (List versions): `GET /api/dashboards/{uuid}/versions` → `DashboardVersionApiController::listVersions()` → `DashboardVersionService::listVersions()`. Returns the `{versions: [...], modeSupported: bool}` envelope ordered newest-first; `DashboardVersion::jsonSerialize()` deliberately omits `snapshotJson` so list responses stay light.
- REQ-VERS-004 (Fetch snapshot): `GET /api/dashboards/{uuid}/versions/{versionNumber}` → `DashboardVersionApiController::fetchVersion()` → `DashboardVersionService::fetchSnapshot()`. Surfaces the full body alongside the metadata.
- REQ-VERS-005 (Restore + reversibility): `POST /api/dashboards/{uuid}/versions/{versionNumber}/restore` → `DashboardVersionApiController::restoreVersion()` → `DashboardVersionService::restoreVersion()`. Captures pre-restore state as a new snapshot before applying the historical body and stamps the dashboard's `updatedAt`. Restoring the latest version while it holds the current placements is idempotent (no new snapshot, no DB update); a latest version that differs, such as a pre-restore snapshot, is restored.
- REQ-VERS-006 (Retention 50 / monotonic): `DashboardVersionService::captureSnapshot()` allocates `max(version_number) + 1` and calls `DashboardVersionMapper::pruneOldVersions()` inline. Pruning uses a Postgres-safe two-step (cutoff lookup + DELETE WHERE version_number < cutoff) so survivors keep their numbering.
- REQ-VERS-008 (Mode-aware backend dispatch): `DashboardVersionService::isGroupfolderBacked()` is the dispatch hook. Until the sibling `groupfolder-storage-backend` change adds the `contentBackend` column, it defensively returns `false` and every dashboard is treated as DB-backed.
- REQ-VERS-009 (Soft-failure tolerance): `listVersions()` returns `{versions: [], modeSupported: false}` for groupfolder-backed dashboards today (the dispatch hook always misses); `fetchSnapshot()` and `restoreVersion()` raise the canonical sentinel `ERR_VERSIONING_UNAVAILABLE` so the controller can map to the soft-fail envelope.

### Schema and storage
- Migration `Version001015Date20260502130000` creates `oc_launchpad_dash_versions` via `DashboardVersionTableBuilder::create()` with columns `id` (BIGINT PK), `dashboard_uuid` (STRING(36)), `version_number` (BIGINT), `snapshot_json` (TEXT — MEDIUMTEXT on MySQL), `created_by` (STRING(64)), `created_at` (DATETIME), `note` (STRING(500) nullable). Indexes: `launchpad_dvers_uuid_num` UNIQUE on `(dashboard_uuid, version_number)` and `launchpad_dvers_uuid_ts` on `(dashboard_uuid, created_at)`.
- Cascade cleanup: `DashboardVersionMapper::deleteByDashboardUuid()` is invoked by `Listener\VersionsListener`, registered against `DashboardDeletedEvent` in `Application.php` per `dashboard-cascade-events` REQ-CSC-002/REQ-CSC-003. There is deliberately no service-layer wrapper for it — the listener owns the log-and-continue envelope REQ-CSC-006 requires, and a pass-through would add a hop with no caller.

### Deferred / future work
- REQ-VERS-007 (Activity events): NC `IActivityManager::publish()` integration deferred. `DashboardVersionService::restoreVersion()` already stamps the dashboard `updatedAt` so audit consumers can pick the change up via the existing dashboard mtime; full activity provider registration tracked as a follow-up.
- Strategy-pattern split (`VersioningStrategyInterface` / `DatabaseVersioningStrategy` / `FilesVersioningStrategy` / factory): SUPERSEDED by the inline dispatch hook. The split will land alongside the groupfolder-storage-backend change so we don't ship a second backend with no caller.
- `Dashboard::BACKEND_*` constants and the `contentBackend` column: DEFERRED to the groupfolder-storage-backend change.
- Playwright E2E coverage of the rapid-PUT debounce, restore reversibility, and the soft-fail envelope: DEFERRED to the e2e suite when the test container becomes available locally.

### Standards & References
- Nextcloud `OCP\IVersionManager` (Nextcloud 28+) — used by the eventual FilesVersioningStrategy.
- Nextcloud `ICacheFactory::createDistributed()` — backs the per-dashboard debounce window.
- WCAG 2.1 AA: version list and restore button SHOULD be keyboard-operable when the frontend lands.
