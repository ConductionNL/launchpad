# Delta: default-widget-bundle

## MODIFIED Requirements

### Requirement: REQ-DWB-008 The start page is the Vandaag layout

The dashboard everyone starts on (the `default` group's default dashboard, provisioned on install and upgrade) MUST be
the start page of board LpVandaag, not the four-widget bundle of REQ-DWB-001. It is named "Today" in the instance
language ("Vandaag" in Dutch), has the slug `start` and the icon `Home`, and holds, on a 12-column grid: the greeting
header with the weather; the attention widget ("First thing today"); a heading "At work today" over unread mail,
today's calendar and recent work; a heading "News and colleagues" over the announcements and the people widget; and
the headings "My apps" and "Working together", each over one row of square tiles that are each their own widget (no
well): under "My apps" one App or link tile in app mode per enabled default app (files, mail, calendar, talk,
contacts, deck, tasks, notes, in that order, without Launchpad, at most six), under "Working together" the default
bundle's brand tiles (whose look REQ-DWB-007 sets). No seed names a register, a wiki space or an organisation's own
text, and no seed places the multi-tile widget or a well, so the page works on a plain Nextcloud.

An install whose `default` group default is still the previous seed, unchanged (named "Dashboard", exactly the
Conduction, Sendent and Nextcloud tiles and the Files widget), MUST get the start page as its new default on upgrade;
the old dashboard stays, no longer the default. A changed dashboard, or an install that already has the start page, is
left alone, except that a multi-tile widget on it becomes a well of tiles (app-tile-widget REQ-APPTILE-007) and a
seeded "My apps" well becomes single tiles (below). A user's own choice of start dashboard still wins (dashboards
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
