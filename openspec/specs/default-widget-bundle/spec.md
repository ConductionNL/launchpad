---
capability: default-widget-bundle
status: implemented
---

# Default Widget Bundle Specification

## Purpose

Every newly-created personal dashboard ships with a preconfigured set
of four widget placements so the user lands on a non-empty grid.
Empty grids on first-create were a documented friction point — the
"No dashboard yet" empty-state CTA flashed on every cold load and new
dashboards rendered as a blank canvas with no way to discover the
widget catalog.

This spec covers the seed bundle on user-initiated dashboard creation
plus the loading-shim that hides the empty-state during initial fetch.

## Context

Two related changes ship under one capability because they address
the same cold-load gap:

1. **Seed bundle** — three preconfigured `tile` widgets
   (Conduction, Sendent, Nextcloud) on the top row plus a `files`
   widget below, applied on every user-initiated dashboard creation.
2. **Loading shim** — `Views.vue` renders `NcLoadingIcon` while the
   store's `loading` flag is set and `activeDashboard` is null,
   hiding the empty-state until `loadDashboards()` resolves.

Admin-template dashboards intentionally bypass the seed (templates
ship the widget set their author intended) and the bootstrap
`tryCreateFromTemplate()` path keeps its own role-default-driven
seed.

## Requirements

### Requirement: REQ-DWB-001 Four widgets seeded on user-initiated create

WHEN a user creates a new dashboard via `POST /api/dashboard` (e.g. the sidebar's "+" button) the controller MUST call `DashboardService::createDashboard()` with `seedDefaults: true` AND the service MUST insert exactly four widget placements via the new private `seedDefaultWidgets()` helper:

| Position | widgetId | tileType | tileTitle | Grid (x,y,w,h) |
|---|---|---|---|---|
| 0 | `tile` | `preset` | `Conduction` | (0, 0, 4, 3) |
| 1 | `tile` | `preset` | `Sendent` | (4, 0, 4, 3) |
| 2 | `tile` | `preset` | `Nextcloud` | (8, 0, 4, 3) |
| 3 | `files` | NULL | NULL | (0, 3, 12, 5) |

Conduction tile MUST link to `https://conduction.nl`, Sendent tile
to `https://sendent.com` and Nextcloud tile to `https://nextcloud.com`.
Each seeded tile follows REQ-DWB-007. The dashboard also gets its title placement at (0, 0, 12, 2)
(dashboard-title-widget REQ-TTL-002), which moves these four down by 2 rows: the tiles land at y 2 and the files
widget at y 5.

#### Scenario: New dashboard ships four seeded placements
- **GIVEN** a user creates a new dashboard via `POST /api/dashboard`
- **WHEN** the create completes
- **THEN** the response MUST contain exactly four widget placements (Conduction, Sendent, Nextcloud tiles + files widget) beside the title, at the grid coordinates listed above moved down by 2

### Requirement: REQ-DWB-002 `tileType='preset'` is required for serialization

`WidgetPlacement::jsonSerialize()` MUST emit the flat `tile*`
columns when `tileType !== null`. The seeded tiles MUST set
`tileType='preset'` so the renderer's flat-column path receives the
title / icon / link fields.

The `'preset'` sentinel intentionally differs from the legacy
`'custom'` value used by `oc_launchpad_tiles` placements — `'custom'`
routes through the pre-registry tile path in `DashboardGrid.vue`,
while `'preset'` keeps the placements on the registry-backed
`TileWidget` renderer (REQ-WDG-022).

#### Scenario: Preset tiles serialize flat tile columns
- **GIVEN** a seeded tile placement with `tileType='preset'`
- **WHEN** `WidgetPlacement::jsonSerialize()` runs
- **THEN** the flat `tile*` columns (title / icon / link) MUST be emitted

### Requirement: REQ-DWB-003 Bootstrap path keeps `seedDefaults: false`

The first-login bootstrap (`DashboardService::tryCreateFromTemplate()`) MUST call `createDashboard(..., seedDefaults: false)` because it has its
own role-default-driven seed via
`RoleFeaturePermissionService::seedLayoutFromRoleDefaults()`. The
bootstrap fallback `createDefaultPlacements()` is now a thin
delegate to `seedDefaultWidgets()` so first-login users get the same
four-widget bundle when no admin template applies.

#### Scenario: Bootstrap does not seed the default bundle
@e2e exclude the seedDefaults flag is an internal call argument a browser cannot see; pinned by tests/Unit/Service/DashboardServiceCreateDefaultsTest.php (testCreateWithoutSeedFlagInsertsNoPlacements, testEnsureDefaultDashboardProvisionsAndSeedsWhenAbsent) and DashboardServiceCreationGoldenTest::testProvisionedDashboardPlacements
- **GIVEN** the first-login bootstrap runs `tryCreateFromTemplate()`
- **WHEN** no admin template applies
- **THEN** `createDashboard()` MUST be called with `seedDefaults: false` and the role-default seed MUST apply instead

### Requirement: REQ-DWB-004 Admin-template path bypasses the seed

WHEN an admin template applies (the `DashboardResolver::handleTemplateResult()` path) the resolver MUST seed the dashboard with the template's declared widget set, NOT the four-widget bundle. Template authors own the layout; the default bundle is for users who didn't get an admin template.

#### Scenario: Admin template overrides the default bundle
@e2e exclude covered by tests/Unit/Service/DashboardResolverGoldenTest.php::testTemplateRung and DashboardServiceCreationGoldenTest::testProvisionWithATemplateHandsItToTheResolver (phpunit): an applying template goes to handleTemplateResult(), whose recorded calls are only the copy from the template and its placement reads, so the dashboard gets the template's widgets and no bundle seed
- **GIVEN** an admin template applies during dashboard resolution
- **WHEN** `handleTemplateResult()` seeds the dashboard
- **THEN** the dashboard MUST receive the template's declared widget set, NOT the four-widget default bundle

### Requirement: REQ-DWB-005 Create response returns placements envelope

`POST /api/dashboard` MUST return the same envelope shape as
`GET /api/dashboard` (`getActive`):

```json
{
  "dashboard": { ... },
  "placements": [ ... ]
}
```

The frontend store reads `response.data.placements ?? []` and
populates `widgetPlacements` directly — no second round-trip to
fetch placements after create. Callers running against an older
backend that omits the `placements` key fall back to `[]`
gracefully.

#### Scenario: Create response includes placements envelope
- **GIVEN** a user creates a new dashboard
- **WHEN** `POST /api/dashboard` returns
- **THEN** the response MUST include both `dashboard` and `placements` keys, matching the `GET /api/dashboard` envelope shape

### Requirement: REQ-DWB-006 Loading shim hides empty-state during fetch

WHEN `Views.vue` is rendered AND `activeDashboard` is null AND the dashboard store's `loading` flag is true the component MUST render an `NcLoadingIcon` shim instead of the "No dashboard yet" empty-state.

Template precedence (top to bottom):

```
v-if="activeDashboard"          → DashboardGrid
v-else-if="loading"              → NcLoadingIcon (the shim)
v-else                           → NcEmptyContent (empty-state CTA)
```

This eliminates the flash where the empty-state rendered briefly
during the initial `loadDashboards()` call.

#### Scenario: Loading shim shown during initial fetch
- **GIVEN** the workspace is loading and `activeDashboard` is null
- **WHEN** `Views.vue` renders while `loading` is true
- **THEN** an `NcLoadingIcon` shim MUST be shown instead of the "No dashboard yet" empty-state

### Requirement: REQ-DWB-007 A default tile is the brand's white logo on the brand's colour

A seeded brand tile MUST show the organisation's logo mark as a white SVG
(`tileIconType: 'url'`, a file under `img/` that exists), without the
payoff and without a wordmark, on the brand's primary colour, with white text.
The Conduction and Sendent logos are the brands' own files, unchanged in shape
and proportion: Conduction's white hex avatar from
identity.conduction.nl/downloads and the S of Sendent's "Primary logo, white"
from sendent.com/press-kit. Sendent publishes that logo only as a PNG whose S
is in colour, so the SVG carries that PNG as is, crops it to the S with its
viewBox and draws it through a filter that keeps each pixel's opacity and
paints it white. Every brand tile therefore shows a white glyph on its colour,
as on board LpToday:

| Tile | Icon | Background |
|---|---|---|
| Conduction | `img/conduction-logo-white.svg` | `#21468B` |
| Sendent | `img/sendent-mark-white.svg` | `#141B62` |
| Nextcloud | `img/nextcloud-white.svg` | `#0082C9` |

A seeded tile MUST NOT name a CSS icon class or an image that is not
shipped. An existing seeded tile that still carries a previous seed
(the Conduction or Sendent PNG, the earlier `conduction-white.svg`,
`sendent-white.svg` or `sendent-logo-white.svg`, or the `icon-nextcloud`
class) MUST be restyled on upgrade; a tile its owner changed is kept.

#### Scenario: Every seeded tile icon is a shipped white SVG
- **GIVEN** the default widget seeds
- **WHEN** each brand tile is read
- **THEN** its icon MUST be a `url` naming an SVG file that exists under `img/`, on the brand colour above, with `#ffffff` text

@e2e exclude covered by DashboardServiceWidgetSeedsTest::testEverySeededTileIconIsAShippedWhiteSvg (phpunit)

#### Scenario: An old seeded tile is restyled, an edited one is kept
- **GIVEN** a placement seeded with `icon-nextcloud` and one whose owner set their own icon
- **WHEN** the post-migration repair runs
- **THEN** the first MUST show `nextcloud-white.svg` on `#0082C9` and the second MUST be unchanged

@e2e exclude covered by RestyleSeededTilesTest::testEachBrandIsRestyledOnlyWhereAnOldSeedIsLeft (phpunit): each update sets the shipped white SVG on the brand colour and matches only a legacy seeded icon, so an icon the owner set stays

#### Scenario: The Sendent tile shows the mark without the wordmark
- **GIVEN** a start page seeded before this change, whose Sendent tile carries `sendent-logo-white.svg`
- **WHEN** the app upgrades
- **THEN** the tile MUST carry `sendent-mark-white.svg`, so the Conduction, Sendent and Nextcloud tiles all show a mark only

@e2e exclude covered by RestyleSeededTilesTest::testEachBrandIsRestyledOnlyWhereAnOldSeedIsLeft and ::testTheLegacyPatternsMatchWhatOlderVersionsSeeded (phpunit)

#### Scenario: The Sendent mark draws white
- **GIVEN** the shipped `img/sendent-mark-white.svg`, which embeds Sendent's press kit PNG
- **WHEN** a brand tile draws it on the Sendent colour
- **THEN** every pixel of the S MUST be white, with the PNG's own opacity, and no fill or stop colour in any brand tile icon MAY be another colour than white

@e2e exclude covered by DashboardServiceWidgetSeedsTest::testEverySeededTileIconIsAShippedWhiteSvg (phpunit): it fails when a brand tile icon names a colour other than white or embeds a picture without the filter that paints it white; the rendered tile is shown in the change's PR screenshot at 1440 wide

### Requirement: REQ-DWB-008 The start page is the Vandaag layout

The dashboard everyone starts on (the `default` group's default dashboard, provisioned on install and upgrade) MUST be
the start page of board LpToday, not the four-widget bundle of REQ-DWB-001. It is named "Today" in the instance
language ("Vandaag" in Dutch), has the slug `start` and the icon `Home`, and holds, on a 12-column grid: the title
widget across the grid (dashboard-title-widget, in description mode, with More inside it), then a first row of three
rows high with the welcome banner (a header with `banner: true`, four columns, drawn as board LpIntranet's "Welkom": the brand
colour with the skyline, the organisation's name as kicker, the greeting as heading and the date and week as its line),
the default bundle's brand tiles beside it as two-column icon tiles in the order Conduction, Sendent, Nextcloud (whose
look REQ-DWB-007 sets) and the weather (two columns), all of equal height, with the banner's kicker, greeting and date
line fully visible;
the attention widget ("First thing today"); a heading "At work today" over unread mail, today's calendar and recent
work; and a heading "News and colleagues" over the announcements and the people widget. No apps bar closes the page:
the app menu already lists the apps. Neither the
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
- **THEN** the user MUST land on "Today" (slug `start`) with the board's placements, and no "My apps" heading or app
  tiles MUST close the page

#### Scenario: An untouched previous seed hands over the default

- **GIVEN** the `default` group's default is the unchanged previous seed
- **WHEN** the post-migration repair step runs
- **THEN** the start page MUST be created as the default, and the old dashboard MUST remain with `isDefault = 0`

@e2e exclude covered by tests/Unit/Service/DashboardServiceCreateDefaultsTest.php::testAnUntouchedPreviousSeedHandsTheDefaultToTheStartPage (phpunit; the repair step SeedDefaultDashboard runs DashboardService::ensureDefaultDashboard)

#### Scenario: A changed previous seed is kept as the start

- **GIVEN** the previous seed with one widget added, or renamed
- **WHEN** the post-migration repair step runs
- **THEN** nothing MUST change

@e2e exclude covered by tests/Unit/Service/DashboardServiceCreateDefaultsTest.php::testAChangedPreviousSeedIsLeftAlone (phpunit; the repair step SeedDefaultDashboard runs DashboardService::ensureDefaultDashboard)

#### Scenario: The brand tiles are two columns wide and no apps bar closes the page

- **GIVEN** the start page as the install seeded it
- **WHEN** a person opens it
- **THEN** the banner MUST take columns 0 to 3, Conduction, Sendent and Nextcloud two columns each from column 4, and
  the weather columns 10 and 11, in one row of three rows
- **AND** the page MUST hold no "My apps" heading, no app tile and no well

#### Scenario: A seeded My apps well becomes single tiles

- **GIVEN** a dashboard with the seeded "My apps" well, one pinned app and one tile a person added to it
- **WHEN** the post-migration repair step runs
- **THEN** the well's row MUST be the pinned app's tile at the well's top left cell, the default apps MUST follow as
  tiles of their own on the same row, and the added tile MUST follow as a widget of its own

@e2e exclude a repair step runs only on upgrade, and an e2e run cannot downgrade the instance under test to seed the old well; the unpacking (place, kept id, pinned first, added widgets kept, wrapping, titled wells left alone, idempotence) is asserted by tests/Unit/Repair/UnpackMyAppsWellTest.php

A start page whose first row is still as a seed or an earlier repair step left it (the banner seven columns wide and
two or three rows high under the title widget) MUST get that row on upgrade: the banner becomes four columns wide, the
banner and the weather, if still at their seeded place, become three rows high, each brand tile one column wide beside
the banner or still under "Working together" moves into the row in that order as a two-column tile in columns 4, 6
and 8 (a tile of which someone else's widget takes a cell stays where it is, and the next tile takes the next free
pair), every widget below a row that grows moves down by the rows it grows, and the "Working together" heading goes
only when nothing is left under it. A "My apps" bar on an existing start page stays. A start page whose title or
banner someone moved or resized is left alone; a second run changes nothing.

A start page (slug `start`) whose header is still the seeded greeting (ten columns on the first row, with exactly the
seeded greeting, date, week and greeting-line switches) MUST get the welcome banner on upgrade: the header becomes the
seven-column banner with its title kept (the step above then narrows it), each single-cell brand tile still on its seeded row under "Working together" moves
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
- **THEN** the banner (four columns), the three brand tiles (two columns each) and the weather MUST stand in one row of
  three rows under the title, the widgets below MUST move down by one, and the empty "Working together" heading MUST be
  removed

#### Scenario: An existing start page gets the wide brand tiles
@e2e exclude a repair step runs only on upgrade and an e2e run cannot downgrade the instance under test; narrowing the banner, widening the tiles, leaving the rest in place and idempotence are asserted by tests/Unit/Repair/ArrangeStartPageTopTest.php

- **GIVEN** a start page with the previous seed's row: a seven-column banner three rows high and single-column brand
  tiles in columns 7, 8 and 9
- **WHEN** the post-migration repair step runs
- **THEN** the banner MUST take four columns, the brand tiles MUST take columns 4, 6 and 8 two columns each, nothing
  below the row MUST move, and a second run MUST change nothing

#### Scenario: An existing start page gets the welcome banner and keeps what was changed

- **GIVEN** a start page with the seeded greeting header and one tile a person added under "Working together"
- **WHEN** the post-migration repair step runs
- **THEN** the header MUST be the banner, the seeded brand tiles MUST stand beside it, and the added tile and the
  heading over it MUST stay where they were

@e2e exclude a repair step runs only on upgrade and an e2e run cannot downgrade the instance under test to the old seed; moving the header and tiles, keeping changed placements and idempotence are asserted by tests/Unit/Repair/ShowWelcomeBannerOnStartPageTest.php

## Test coverage

- `tests/Unit/Service/DashboardServiceCreateDefaultsTest.php` —
  asserts the four placements ship with the correct widgetId,
  tileType, tileTitle, tileLinkValue, and grid coordinates.
- `tests/Unit/Service/DashboardServiceWidgetSeedsTest.php` — every
  seeded brand tile icon is a shipped white SVG (REQ-DWB-007).
- `tests/Unit/Repair/RestyleSeededTilesTest.php` — the upgrade restyle.
- `src/views/__tests__/Views.loadingState.spec.js` — asserts the
  loading shim renders when `loading=true` and the empty-state
  renders when `loading=false`.
- `tests/integration/launchpad.postman_collection.json` — Newman
  pins the create-response envelope: `placements.length === 4`
  with the per-tile shape and grid coordinates listed in
  REQ-DWB-001 above.
- `tests/Unit/Service/StartPageWidgetSeedsTest.php` and the
  `ensureDefaultDashboard` cases of `DashboardServiceCreateDefaultsTest`
  — the start page (REQ-DWB-008); `tests/e2e/start-page.spec.ts` live.

### Requirement: A welcome banner can wear the plain look (REQ-DWB-009)

A welcome banner placement (`widgetId: "header"`, `content.banner: true`) MAY set `content.bannerLook: "plain"`. It SHALL
then be drawn as board LpToday draws it: one deep brand colour (the house style's deep primary, else the primary colour)
for the card and its edge, no skyline, the text 20px in and centred in the card, a 13px kicker, a 24px greeting and a
14px line. Without the key the banner SHALL keep the look of board LpIntranet.

#### Scenario: Today's banner
- **GIVEN** the zuiddrecht seed's Today with its welcome banner set to `bannerLook: "plain"`
- **WHEN** Pieter opens Today
- **THEN** the banner is one deep blue card without the skyline, "Good morning, Pieter" 24px and centred

## References

- Implementation: PR #129 (default widget bundle + loading shim).
- Tile-renderer flat-column compatibility: `REQ-WDG-022` and
  `REQ-TILE-PLACEMENT` in the widgets capability.
- Frontend reference: [docs/features/default-widget-bundle.md](../../../docs/features/default-widget-bundle.md).
