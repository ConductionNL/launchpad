# today-first-widget Specification

## Purpose
The Today-first welcome banner on a launchpad dashboard: its greeting, its background and the image in its leading cell.

## Requirements

### Requirement: The welcome banner may draw the heartbeat hex grid

The Today-first widget MUST draw nextcloud-vue's `CnHexWaveBackground` behind the whole banner, instead
of the static mesh, when its content carries `hexWave: true`, and draw no grid otherwise. The origin cell
MUST lead the greeting (62px from the start, mid-height; 50px, 54px under 720px), and the greeting MUST
make room for it. `hexWaveEmblem` MUST be an app path or an https address to be drawn; anything else is
left out.

#### Scenario: The setting is on
- GIVEN a Today-first placement with `hexWave: true`
- WHEN the Workspace renders
- THEN the hex grid runs behind the greeting and the card, from the cell before the greeting
- AND the static mesh is not drawn

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/TodayFirstWidget.spec.js 'draws the heartbeat hex grid instead of the mesh only with the hexWave setting' (vitest)

#### Scenario: The setting is off
- GIVEN a placement without `hexWave`
- THEN no hex grid is drawn

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/TodayFirstWidget.spec.js 'draws the heartbeat hex grid instead of the mesh only with the hexWave setting' (vitest)

#### Scenario: An unsafe emblem
- GIVEN `hexWaveEmblem: javascript:alert(1)`
- THEN the origin cell draws no emblem

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/TodayFirstWidget.spec.js 'leaves out an emblem that is neither an app path nor an https address' (vitest)

#### Scenario: The Conduction start page draws it
- GIVEN the shipped template `conduction` and the demo seed `conduction-boards`
- THEN their Today-first hero sets `hexWave: true` with the white Conduction emblem (`/apps/launchpad/img/conduction-logo-white.svg`) in the origin cell, as board conduction/LpTodayAnimated draws it

@e2e exclude covered by ConductionBoardsTest::testTheConductionHeroDrawsTheHexWave (phpunit)

#### Scenario: An app image emblem
- GIVEN `hexWaveEmblem: /apps/launchpad/img/conduction-logo-white.svg` and launchpad installed under custom_apps
- THEN the origin cell loads the image from the app's own web root (`imagePath`), not from `/apps/`

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/TodayFirstWidget.spec.js "resolves an app image emblem through the app's web root" (vitest)

### Requirement: REQ-TFW-010 Nothing stands above the today-first hero
A dashboard that holds the today-first hero SHALL NOT be given a title widget by an install, seed or import, and the read
view SHALL leave out a title widget such a dashboard already stores, moving the widgets below it up by its rows.

#### Scenario: A seeded dashboard with a stored title
- GIVEN a dashboard with a title widget at row 0, two rows high, and the today-first hero at row 2
- WHEN the reader opens it
- THEN no title row is drawn and the hero is at row 0

@e2e exclude covered by src/views/__tests__/Views.templateWiring.coverage.spec.js 'leaves a stored title out above the today-first hero, and moves the widgets up' (vitest)

#### Scenario: A template install
- GIVEN the `conduction` template, whose first widget is the today-first hero
- WHEN it is installed
- THEN no title widget is stored

@e2e exclude Needs a seeded instance; pinned by TitlePlacementServiceTest and Views.templateWiring.coverage.spec.js.
