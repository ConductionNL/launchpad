# dashboard-title-widget Specification

## Purpose
The dashboard's title as a compulsory widget in the grid (board `launchpad/LpTitleWidget`): the dashboard's name as
the page's `h1` with one subline, exactly one per dashboard, moved and resized like any widget, never removed,
doubled or hidden, the same on the page, the first paint, the kiosk, the share and the embed.

## Requirements

### Requirement: The dashboard title is a widget (REQ-TTL-001)

Launchpad SHALL have a built-in widget type `title` that renders the dashboard's name as the page's `h1` and one
subline under it, inside the dashboard grid at its own grid position (board `launchpad/LpTitleWidget`). The widget
SHALL have no title text of its own: it SHALL show the dashboard's name and description in the reader's language
(dashboard-language-content REQ-LANGUI-002), and renaming SHALL stay in Dashboard settings. A dashboard with a title
widget SHALL show no other heading with its name: the language heading SHALL then show only its note that the primary
language is shown. The widget SHALL draw no card: its text SHALL sit on the page ground like the greeting row on
`launchpad/LpToday`. Its content SHALL be `{subline: 'greeting' | 'description' | 'none', greeting: bool, showDate:
bool, showWeek: bool}`, with subline `greeting` and the three switches true by default.

#### Scenario: The title renders in the grid

- **GIVEN** Pieter's dashboard "Mijn werkplek" with its title widget at column 1, row 1, 6 wide, 2 high in greeting mode
- **WHEN** he opens it on Tuesday 24 November 2026 at 09:10
- **THEN** the grid's first item is the `h1` "Mijn werkplek" with the subline "Goedemorgen, Pieter · dinsdag 24 november 2026 · week 48"
- **AND** the page has no other `h1`

#### Scenario: Renaming the dashboard renames the widget

- **GIVEN** the same dashboard
- **WHEN** Pieter renames it to "Werkplek Ruimte" in Dashboard settings and saves
- **THEN** the title widget reads "Werkplek Ruimte" without any change to the placement

#### Scenario: A dashboard in the reader's language has one heading
@e2e exclude needs a dashboard with a second language version and a reader in that language on the shared instance; asserted by src/components/Workspace/__tests__/DashboardLanguageHeading.spec.js (no heading with the title widget, the translation handed over, the fallback note kept) and src/utils/__tests__/titleWidget.spec.js (translatedDashboard)

- **GIVEN** "My Dashboard" with a Dutch version "Mijn dashboard" and its title widget
- **WHEN** Pieter, who reads Dutch, opens it
- **THEN** the title widget's `h1` reads "Mijn dashboard"
- **AND** no `h2` above the grid repeats the name

### Requirement: Every dashboard has exactly one title widget (REQ-TTL-002)

Every dashboard SHALL have exactly one title placement. Every path that creates a dashboard (user create, bootstrap,
template copy, fork, showcase import, demo load) SHALL add it at x 0, y 0, the dashboard's column count wide and 2
high when the source carries none, moving the other placements down by 2; a greeting header on the page ground in
the source SHALL become the title in place instead (as REQ-TTL-008). The widget picker SHALL NOT list the type;
`POST /api/dashboard/{id}/widgets` with `widgetId: title` SHALL answer 409 when the dashboard has one. Restoring a
version from before the title widget SHALL add one the same way. When a dashboard reaches the page without one, the
page SHALL show one in memory at the top outside edit mode, until the repair step (REQ-TTL-008) stores it.

#### Scenario: A new dashboard gets its title

- **GIVEN** Marieke creates the dashboard "Projecten" from the empty state
- **WHEN** the create response arrives
- **THEN** its placements hold one `title` widget at `(x:0, y:0, w:12, h:2)` before any other placement

#### Scenario: A second title is refused

- **GIVEN** "Projecten" has its title widget
- **WHEN** a client posts a second placement with `widgetId: title`
- **THEN** the API answers 409 and the dashboard still has one title widget

#### Scenario: A showcase without a title gets one on import
@e2e exclude installing a showcase on the shared test instance adds a dashboard for every user there; the move down by 2 on import is asserted by tests/Unit/Service/TitlePlacementServiceTest.php::testAShowcaseWithoutTitleMovesItsWidgetsDownByTwo

- **GIVEN** the showcase zip gemeente-duin whose dashboard has tiles at row 0 and a calendar at row 4 and no title
- **WHEN** an administrator imports it
- **THEN** the imported dashboard has a title widget at row 0 and the tiles at row 2 and the calendar at row 6

### Requirement: The title widget cannot be removed, duplicated or hidden (REQ-TTL-003)

The title placement SHALL be compulsory for everyone, owner and administrator included: `DELETE` on it SHALL answer
409 with the compulsory message (admin-templates REQ-TMPL-023), the duplicate action SHALL refuse the type, the
personal layer SHALL NOT hide it, conditional visibility rules SHALL skip it, and `PlacementUpdater` SHALL ignore
`isVisible`, `isCompulsory` and `widgetId` on it while accepting position, size and `content`. In edit mode its
action menu SHALL offer Instellen only, with the note that moving and resizing is possible and removing and
duplicating is not, and the widget SHALL carry the `Vast` pill (permissions REQ-PERM-004). The reader cog with "Hide for
me" SHALL NOT render on the title widget, also when its placement is not flagged compulsory.

#### Scenario: The owner cannot remove the title

- **GIVEN** Pieter owns "Mijn werkplek" and is in edit mode
- **WHEN** he opens the title widget's menu
- **THEN** it shows Instellen and the note, and no Verwijderen, Dupliceren or Insluittoken maken

#### Scenario: Delete through the API is refused

- **GIVEN** the title placement id 10 on Pieter's dashboard
- **WHEN** he sends `DELETE /api/widgets/10`
- **THEN** the system answers 409 and the placement still exists

#### Scenario: Hide for me skips the title
@e2e exclude needs a second account on a group dashboard of the shared instance; asserted by tests/Unit/Service/ConditionalServiceRenderTest.php::testTheTitleIsNeverHidden, the personal layer's compulsory rule (PersonalLayerService::isCompulsory) and src/components/__tests__/WidgetWrapper.compulsory.spec.js

- **GIVEN** a member on a group dashboard
- **WHEN** she opens the hide action on the title widget
- **THEN** there is none, and `PUT` on her personal layer naming the title placement leaves it visible

#### Scenario: A seeded title on a shared dashboard

- **GIVEN** a member views a group dashboard whose title placement has isCompulsory 0
- **WHEN** the page renders
- **THEN** the title widget shows no "Widget options" cog

### Requirement: The title widget moves and resizes like any widget (REQ-TTL-004)

In edit mode the title placement SHALL have the drag grip, the selection ring, the resize corner and the keyboard
move and resize of grid-layout (REQ-GRID-002, REQ-GRID-003, REQ-GRID-KBD-002), with a minimum size of 3 columns by
1 row. At 1 row the widget SHALL show the title only, on one line with an ellipsis; from 2 rows it SHALL show title
and subline. Its position and size SHALL persist like every placement (REQ-GRID-005) and SHALL be part of the draft
of edit mode and of every version.

#### Scenario: Counters beside the title

- **GIVEN** Pieter's title widget is 12 wide at row 1
- **WHEN** he resizes it to 6 wide and drops three 2-wide counters at columns 7, 9 and 11 of row 1, then saves
- **THEN** after a reload the title and the three counters share row 1 as board `launchpad/LpTitleWidget` draws it

#### Scenario: One row shows the title only

- **GIVEN** the title widget in greeting mode
- **WHEN** Pieter resizes it to 1 row
- **THEN** it shows "Mijn werkplek" on one line and no subline, and the subline returns at 2 rows

### Requirement: The subline is a choice per dashboard (REQ-TTL-005)

The Titel instellen window SHALL offer the subline as one choice: `greeting` (the greeting with first name, the date
and the week number, each with its own switch, by the rules of lpvandaag-start-page), `description` (the kind of
dashboard as a chip with its icon, as the page header drew it (REQ-DPD-001): personal, with "opens first" when it
does, the group it belongs to, or shared; then the dashboard's description when it has one, what the reader may do and
when it last changed), or `none`. The kind SHALL be the chip only, never repeated as text in the line. The window
SHALL say that the title is the dashboard's name and where to change it. The window SHALL be the widget's only
setting.

#### Scenario: Greeting mode without the week
@e2e exclude the text depends on the clock of the run; asserted with a fixed moment by src/utils/__tests__/titleWidget.spec.js and tests/Unit/Service/FirstPaintMetaTest.php::testTheTitleSubline

- **GIVEN** the title widget in greeting mode with Weeknummer switched off
- **WHEN** Pieter opens the dashboard on Tuesday 24 November 2026 at 09:10
- **THEN** the subline reads "Goedemorgen, Pieter · dinsdag 24 november 2026"

#### Scenario: Description mode on a group dashboard
@e2e exclude needs a view-only member of a group dashboard on the shared instance; asserted by src/components/Widgets/Renderers/__tests__/TitleWidget.spec.js (the group chip), src/utils/__tests__/titleWidget.spec.js (the line without the kind) and tests/Unit/Service/FirstPaintMetaTest.php::testTheTitleChip

- **GIVEN** the group dashboard "Managementinformatie" of Bedrijfsvoering with the description "Cijfers van deze maand", view-only for Pieter, last changed today at 10:45, title in description mode
- **WHEN** Pieter opens it
- **THEN** the subline starts with the chip "Groepsdashboard van Bedrijfsvoering" with the group icon
- **AND** the text after it reads "Cijfers van deze maand · alleen bekijken · bijgewerkt 10:45"

#### Scenario: The kind of dashboard is a chip

- **GIVEN** Pieter's own dashboard with its title widget in description mode
- **WHEN** he opens it
- **THEN** the title widget shows the chip "Persoonlijk dashboard" with the person icon before the line
- **AND** the first paint shows the same chip in the title frame

### Requirement: On a narrow screen the title comes first (REQ-TTL-006)

On a grid of four columns or fewer (grid-layout REQ-GRID-007) the title placement SHALL be the first item, whatever
its x and y on the wide grid, followed by the other placements in reading order, each at full width. The server
shell (first-paint-shell REQ-FPS-002) SHALL use the same order for its narrow frames.

#### Scenario: The title stood right of the counters

- **GIVEN** a dashboard where the title widget is at columns 7 to 12 of row 1 and three counters at columns 1 to 6
- **WHEN** Pieter opens it at 390 px wide
- **THEN** the title is the first item, then the three counters, each at full width

### Requirement: Every route renders the title widget the same (REQ-TTL-007)

The dashboard page, the first paint (first-paint-shell REQ-FPS-001), the kiosk render and playlist
(dashboard-kiosk-mode REQ-KIOSK-001), the public share (dashboard-public-share REQ-PSHR-004) and the dashboard embed
(embedded-analytics REQ-EMB-002) SHALL render the title widget at the same grid position with the same text. On the
dashboard page and in its first paint the title widget SHALL hold launchpad's own controls at its right, vertically
centred: More, and the period control beside it when the dashboard has one (Download is in More); on a narrow screen
the More icon button. There SHALL be no row above the grid for them; in edit mode they stay at the end of the edit bar,
and while an older version is shown its version line stays above the grid. Kiosk, share and embed SHALL have no More,
so there the title widget holds the title only.

#### Scenario: Kiosk and page agree on the title

- **GIVEN** "Vandaag" with its title widget at columns 1 to 6 of row 1 and an active screen link
- **WHEN** Pieter opens the dashboard page and a screen opens the kiosk link, both at 1920 by 1080
- **THEN** the title widget's bounding box relative to the grid is equal within 1 px on both, and both read "Vandaag"

#### Scenario: The title widget holds More

- **GIVEN** any dashboard page with its title widget
- **WHEN** it renders, and when its first paint renders before any script
- **THEN** More stands inside the title widget at its right
- **AND** there is no row above the grid and no heading text other than the title

### Requirement: Existing dashboards get the title widget on upgrade (REQ-TTL-008)

A repair step SHALL run on every upgrade over every dashboard and template. A header placement whose
`content.ground` is true SHALL become the title placement in greeting mode with the header's greeting, date
and week switches, keeping its position and size. Every other dashboard SHALL get a title placement at x 0, y 0, the
dashboard's column count wide and 2 high in description mode, and every other placement SHALL move down by 2 (one
tree for every language, widget-texts-per-language). The step SHALL skip a dashboard that already has a title placement, SHALL write
no version, and SHALL leave the page looking as it did before the upgrade until someone moves the widget.

#### Scenario: The start page keeps its greeting row
@e2e exclude a repair step runs only on upgrade and an e2e run cannot downgrade the instance under test; the conversion, the move down by 2 and idempotence are asserted by tests/Unit/Repair/MoveTitleIntoGridTest.php

- **GIVEN** Pieter's start page whose first placement is a header with `ground: true`, `greeting: true`, `showWeek: true` at `(0, 0, 6, 2)`
- **WHEN** the repair step runs
- **THEN** that placement is a `title` widget in greeting mode with the week on, at `(0, 0, 6, 2)`, and no other placement moved

#### Scenario: A plain dashboard moves down by two
@e2e exclude a repair step runs only on upgrade and an e2e run cannot downgrade the instance under test; asserted by tests/Unit/Repair/MoveTitleIntoGridTest.php

- **GIVEN** Marieke's "Projecten" with widgets at rows 0 and 4 and no header
- **WHEN** the repair step runs
- **THEN** it has a `title` widget at `(0, 0, 12, 2)` in description mode and the widgets at rows 2 and 6

#### Scenario: A second run changes nothing
@e2e exclude a repair step runs only on upgrade; asserted by tests/Unit/Repair/MoveTitleIntoGridTest.php

- **GIVEN** the repair step has run
- **WHEN** it runs again
- **THEN** no placement is added or moved

### Requirement: The figures' labels and captions show in the reader's language (REQ-TTL-012)

The `title` widget SHALL resolve each figure's `label` and `caption` in the reader's language, with the primary
language as fallback, as it does for the summary sentence.

#### Scenario: A caption stored as a language map

- **GIVEN** a title placement whose figure has `caption` `{"nl": "open zaken"}`
- **WHEN** a Dutch reader opens the page
- **THEN** the figure shows "open zaken" under its number

#### Scenario: Both sides list the same texts

- **GIVEN** `lib/widget-text-paths.json` lists the `title` paths
- **WHEN** the frontend registry is loaded
- **THEN** the `title` entry declares the same translatable paths

### Requirement: The title widget chooses how the page's More button reads
The title widget's `content.menuButton` SHALL choose the label and icon of the button that opens the page's More menu:
`more` (default) shows dots and "More", `customize` shows a pencil and "Customize widgets". The menu it opens and its
permission rules SHALL be the same for both. An unknown value SHALL read as `more`.

#### Scenario: Default
- GIVEN a dashboard whose title widget has no `menuButton`
- WHEN the page renders
- THEN the More button shows dots and reads "More"

#### Scenario: Customize
- GIVEN a dashboard whose title widget has `content.menuButton: "customize"`
- WHEN the page renders
- THEN the More button shows a pencil and reads "Customize widgets" ("Widgets aanpassen" in Dutch)
- AND clicking it opens the same More menu

#### Scenario: An edit keeps the option
- GIVEN a title widget with `menuButton: "customize"`
- WHEN its content is normalised for an edit
- THEN `menuButton` is kept
