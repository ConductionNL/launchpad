# Delta: dashboard-versioning

## ADDED Requirements

### Requirement: A person can view an older version on the page (REQ-VERSUI-006)

Whoever may open the Versions tab (the owner, an administrator, a person who may change the dashboard) MUST be able
to view any listed version on the dashboard page, read-only, with real widgets, at `?version={n}` (board
`launchpad/LpVersieBekijken`): from View per version and View this version on the tab, and from View published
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

## MODIFIED Requirements

### Requirement: The owner sees the version history (REQ-VERSUI-001)

The versions of a dashboard MUST be the tab Versions of the dashboard settings (dashboards REQ-DASH-039, board
`launchpad/LpVersies`), offered to the dashboard owner, to administrators and to people who may change the dashboard,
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

### Requirement: Restoring asks first and can be undone (REQ-VERSUI-003)

Restore MUST ask for confirmation naming the version date (board `launchpad/LpVersieTerugzetten`) and say that the
restored version becomes a draft colleagues see only after it is published. It MUST restore through the restore
endpoint, which writes the restored content to the working copy (placements, columns, look and language variants)
and one new version with note "Restored version {n}"; it MUST NOT publish. The page MUST then show the current
version with the draft bar, and the message after restoring MUST say it is a draft, with Undo.

#### Scenario: Restore last week's layout

- **GIVEN** Femke's dashboard has version 14 published and she wants version 12 back
- **WHEN** she restores 12 and confirms
- **THEN** version 16 holds 12's layout, 14 stays published, the draft bar shows, and the list holds the previous
  draft so the restore can be reversed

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

@e2e exclude the snapshot body is not shown on any page; pinned by PHPUnit DashboardSnapshotTranslationsTest

#### Scenario: A failed save makes no version

- **GIVEN** a save that the server refuses with 403
- **THEN** no version MUST be added
