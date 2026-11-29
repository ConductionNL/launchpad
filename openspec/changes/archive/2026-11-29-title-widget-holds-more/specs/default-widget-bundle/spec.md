# Delta: default-widget-bundle

## MODIFIED Requirements

### Requirement: REQ-DWB-008 The start page is the Vandaag layout

The dashboard everyone starts on (the `default` group's default dashboard, provisioned on install and upgrade) MUST be
the start page of board LpVandaag, not the four-widget bundle of REQ-DWB-001. It is named "Today" in the instance
language ("Vandaag" in Dutch), has the slug `start` and the icon `Home`, and holds, on a 12-column grid: the title
widget across the grid (dashboard-title-widget, in description mode, with More inside it), then a first row of three
rows high with the welcome banner (a header with `banner: true`, seven columns, drawn as board LpIntranet's "Welkom": the brand
colour with the skyline, the organisation's name as kicker, the greeting as heading and the date and week as its line),
the default bundle's brand tiles beside it as single-column tiles in the order Conduction, Sendent, Nextcloud (whose
look REQ-DWB-007 sets) and the weather, all of equal height, with the banner's kicker, greeting and date line fully
visible;
the attention widget ("First thing today"); a heading "At work today" over unread mail, today's calendar and recent
work; a heading "News and colleagues" over the announcements and the people widget; and the heading "My apps" over one
row of square tiles that are each their own widget (no well): one App or link tile in app mode per enabled default app
(files, mail, calendar, talk, contacts, deck, tasks, notes, in that order, without Launchpad, at most six). Neither the
banner nor the weather card shows an inner scrollbar. No seed names a register, a wiki space or an organisation's own
text, and no seed places the multi-tile widget or a well, so the page works on a plain Nextcloud.

An install whose `default` group default is still the previous seed, unchanged (named "Dashboard", exactly the
Conduction, Sendent and Nextcloud tiles and the Files widget), MUST get the start page as its new default on upgrade;
the old dashboard stays, no longer the default. A changed dashboard, or an install that already has the start page, is
left alone, except that a multi-tile widget on it becomes a well of tiles (app-tile-widget REQ-APPTILE-007), a
seeded "My apps" well becomes single tiles (below), and a start page whose greeting header is still exactly as seeded
gets the welcome banner row (below). A user's own choice of start dashboard still wins (dashboards
REQ-DASH-018); the bundle for a new dashboard (REQ-DWB-001) is unchanged.

A seeded "My apps" well (a well without a title whose dynamic app list leaves Launchpad out, as the start page and the
starter set seeded it) MUST become single App or link tiles at the well's place on upgrade: its pinned apps first, then
the enabled default apps up to its limit, then every widget a person added to the well, each its own widget, filling
the well's width row by row. The well's own row MUST become the first of them, so its id stays; nothing is deleted. A
titled well is left alone.

#### Scenario: A fresh install starts on Vandaag

- **GIVEN** an instance without a `default`-group dashboard
- **WHEN** the install repair step runs and a new user opens Launchpad
- **THEN** the user MUST land on "Today" (slug `start`) with the board's placements, "My apps" being one row of single
  App or link tiles

#### Scenario: An untouched previous seed hands over the default

- **GIVEN** the `default` group's default is the unchanged previous seed
- **WHEN** the post-migration repair step runs
- **THEN** the start page MUST be created as the default, and the old dashboard MUST remain with `isDefault = 0`

#### Scenario: A changed previous seed is kept as the start

- **GIVEN** the previous seed with one widget added, or renamed
- **WHEN** the post-migration repair step runs
- **THEN** nothing MUST change

#### Scenario: My apps is one row of single app tiles

- **GIVEN** the start page as the install seeded it
- **WHEN** a person opens it
- **THEN** every "My apps" tile MUST be its own widget on the row under the "My apps" heading, one per column, and the
  page MUST hold no well

#### Scenario: A seeded My apps well becomes single tiles

- **GIVEN** a dashboard with the seeded "My apps" well, one pinned app and one tile a person added to it
- **WHEN** the post-migration repair step runs
- **THEN** the well's row MUST be the pinned app's tile at the well's top left cell, the default apps MUST follow as
  tiles of their own on the same row, and the added tile MUST follow as a widget of its own

@e2e exclude a repair step runs only on upgrade, and an e2e run cannot downgrade the instance under test to seed the old well; the unpacking (place, kept id, pinned first, added widgets kept, wrapping, titled wells left alone, idempotence) is asserted by tests/Unit/Repair/UnpackMyAppsWellTest.php

A start page whose first row is still as a seed or an earlier repair step left it (the banner seven columns wide and
two rows high under the title widget) MUST get that row on upgrade: the banner and the weather, if still at their
seeded place, become three rows high, each brand tile beside the banner or still under "Working together" moves into
the row in that order as a single-column tile (a tile whose cell someone else's widget takes stays where it is), every
widget below the row moves down by one, and the "Working together" heading goes only when nothing is left under it. A
start page whose title or banner someone moved or resized is left alone; a second run changes nothing.

A start page (slug `start`) whose header is still the seeded greeting (ten columns on the first row, with exactly the
seeded greeting, date, week and greeting-line switches) MUST get the welcome banner on upgrade: the header becomes the
seven-column banner with its title kept, each single-cell brand tile still on its seeded row under "Working together" moves
beside the banner (a wider one waits for the row above), and the "Working together" heading is removed only when nothing is left under it. A changed or moved
header, tile or heading is kept as it is.

#### Scenario: The start page opens on the welcome banner row

- **GIVEN** the start page as the install seeded it
- **WHEN** a person opens it
- **THEN** the welcome banner MUST show the organisation, the greeting and the date line at fewer than the full
  columns, with the Conduction, Sendent and Nextcloud tiles and the weather beside it in the same row, and neither the
  banner nor the weather card MUST show an inner scrollbar

#### Scenario: The title widget heads the banner row

- **GIVEN** the start page as the install seeded it, or an existing start page after the upgrade
- **WHEN** a person opens it
- **THEN** the title widget with More MUST span the grid at the top
- **AND** under it the banner, Conduction, Sendent, Nextcloud and the weather MUST stand in that order in one row of
  equal height, with the banner's kicker and date line inside the banner

#### Scenario: An existing start page gets one row under the title
@e2e exclude a repair step runs only on upgrade and an e2e run cannot downgrade the instance under test; moving only what is still in its seeded place, the move down by one, the heading removal and idempotence are asserted by tests/Unit/Repair/ArrangeStartPageTopTest.php

- **GIVEN** a start page after the title repair, with the banner two rows high and the two-wide brand tiles still under
  "Working together"
- **WHEN** the post-migration repair step runs
- **THEN** the banner, the three brand tiles and the weather MUST stand in one row of three rows under the title, the
  widgets below MUST move down by one, and the empty "Working together" heading MUST be removed

#### Scenario: An existing start page gets the welcome banner and keeps what was changed

- **GIVEN** a start page with the seeded greeting header and one tile a person added under "Working together"
- **WHEN** the post-migration repair step runs
- **THEN** the header MUST be the banner, the seeded brand tiles MUST stand beside it, and the added tile and the
  heading over it MUST stay where they were

@e2e exclude a repair step runs only on upgrade and an e2e run cannot downgrade the instance under test to the old seed; moving the header and tiles, keeping changed placements and idempotence are asserted by tests/Unit/Repair/ShowWelcomeBannerOnStartPageTest.php
