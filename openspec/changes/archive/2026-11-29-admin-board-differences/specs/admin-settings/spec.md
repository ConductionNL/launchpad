# Delta: admin-settings

## ADDED Requirements

### Requirement: Order of groups names the dashboard each group gets (REQ-ASET-025)

Each row of the Order of groups card (board `LpBeheerDelen`) SHALL show, under the position and the group's name, the
name of the dashboard that group gets: the group's default group dashboard, else its oldest group dashboard. A group
without a group dashboard SHALL show no second line. `GET /api/admin/groups` SHALL return these names as `dashboards`,
an object of dashboard name per group id, beside `active`, `inactive` and `allKnown`.

#### Scenario: A group shows its dashboard

- GIVEN group `kcc` has the default group dashboard "KCC-wachtrij" and an older one "Oud"
- WHEN an administrator opens the Sharing tab
- THEN the row "1 · KCC" shows "KCC-wachtrij" under it
- AND `GET /api/admin/groups` returns `dashboards.kcc = "KCC-wachtrij"`

#### Scenario: A group without a dashboard

- GIVEN group `eng` has no group dashboard
- WHEN the Order of groups card renders
- THEN the row for `eng` has no dashboard line

### Requirement: The Health card shows four figures (REQ-ASET-026)

`GET /api/admin/health`, for LaunchPad administrators only, SHALL return `checkedAt` (unix time of the check),
`database` (whether a trivial query answers), `lastCron` (the last background job run, or null), `feeds` (`total` news
feeds Launchpad refreshes and how many are `failing`, those whose last fetch failed) and `storageBytes` (the size of the
files in Launchpad's app data). The Controls tab's Health card SHALL show them as REQ-PROM-011 describes.

#### Scenario: The figures of a running instance

- GIVEN the database answers, cron last ran at 10:40, one of six feeds failed and the widget files take 412 MB
- WHEN an administrator opens the Controls tab
- THEN the Health card shows Database "in order", Background jobs "last run 10:40", News feeds "1 of 6 does not
  answer" and Widget file storage "412.0 MB"

#### Scenario: Only administrators read the figures

- WHEN a user who is not a LaunchPad administrator requests `GET /api/admin/health`
- THEN the response is 403

### Requirement: Imports take a dropped file (REQ-ASET-027)

The import parts of the Export and import card and of the Import from Confluence card (board `LpBeheerOnderhoud`)
SHALL each be a drop zone: an upload icon, one line that says what to drop, and a Choose file button. A file dropped
on the zone or chosen with the button SHALL be the file the import runs on, and its name SHALL show under the line.

#### Scenario: Drop an export file

- WHEN an administrator drops `export.zip` on the Export and import drop zone
- THEN `export.zip` shows under the line and Upload archive imports it

### Requirement: Add forms on Security put two fields side by side (REQ-ASET-028)

On the Security tab (board `LpBeheerBeveiliging`) the add forms of Allowed websites (Website and Purpose), Services to
discover (Name and Web address) and Sign-on templates (Name and Key, the sign-on address below them) SHALL put their
fields side by side in one row that wraps on a narrow screen, with the add button on its own row under the fields.

#### Scenario: Two fields in one row

- WHEN an administrator opens the Security tab on a wide screen
- THEN Name and Web address of Services to discover sit next to each other with Add service under them

### Requirement: Embed tokens and App catalogue are tables (REQ-ASET-029)

On the Security tab the approved apps of the App catalogue SHALL be a table with the columns App, Address and Visible
to and Edit and Remove per row, followed by Add app; the open requests SHALL be a table with Asked by, App and Note and
Approve and Decline per row. The embed tokens SHALL be a table with Name, Shows, Website, Expires and Status, with Edit
and Revoke on an active token and Restore on a revoked one, followed by New embed token. The token's name opens its
details.

#### Scenario: The token table as drawn

- GIVEN an active token "Website Zuiddrecht" for `https://www.zuiddrecht.nl` without an expiry and a revoked token
- WHEN an administrator opens the Security tab
- THEN the first row reads "Website Zuiddrecht", what it shows, "www.zuiddrecht.nl", "Never", "Active" with Edit and
  Revoke
- AND the revoked row offers Restore

### Requirement: Views per dashboard picks its period with radios (REQ-ASET-030)

The Views per dashboard card (board `LpBeheerAnalyse`) SHALL offer the period as a group of radios labelled Period: 7
days, 30 days (chosen at first) and 90 days. Choosing one SHALL reload the views and the tile clicks for that period.

#### Scenario: Choose 7 days

- WHEN an administrator chooses 7 days
- THEN the views and the tile clicks show the last 7 days
