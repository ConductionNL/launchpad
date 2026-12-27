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

@e2e exclude creating a dashboard on the shared test instance adds one for every user there; the title placement at (0, 0, 12, 2), compulsory, is asserted by tests/Unit/Service/TitlePlacementServiceTest.php::testANewDashboardGetsItsTitleAtTheTopFullWidth


#### Scenario: A second title is refused

- **GIVEN** "Projecten" has its title widget
- **WHEN** a client posts a second placement with `widgetId: title`
- **THEN** the API answers 409 and the dashboard still has one title widget

@e2e exclude covered by tests/Unit/Service/TitlePlacementServiceTest.php::testASecondTitleIsRefused (phpunit: nothing is inserted, TitleWidgetException) and tests/Unit/Controller/WidgetApiControllerTitleAndTileTest.php::testAddingASecondTitleWidgetAnswers409 (phpunit: the controller answers 409 with the reason)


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

@e2e exclude covered by tests/Unit/Service/TitlePlacementServiceTest.php::testTheTitleIsNotRemoved (phpunit: nothing is deleted) and tests/Unit/Controller/WidgetApiControllerTitleAndTileTest.php::testRemovingTheTitleWidgetAnswers409 (phpunit: the controller answers 409)


#### Scenario: Hide for me skips the title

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
setting. The window SHALL be the board LpTitleWidget's own window, not the shared widget settings window: 360 px wide,
anchored under the title widget with its right edge on the grid's right edge, titled "Configure title", ending in
Cancel and Apply. Apply SHALL write the choice onto the title's stored content (keeping every key the window does not
show); Cancel and Escape SHALL leave it unchanged.

#### Scenario: Configure title opens under the title

- **GIVEN** the owner in edit mode on a dashboard whose title shows the greeting line
- **WHEN** they choose Configure in the title's widget menu
- **THEN** the Configure title window opens under the title, 360 px wide, and no "Set up widget" window opens
- **WHEN** they choose Nothing and Cancel
- **THEN** the stored subline is still `greeting`
- **WHEN** they open it again, choose Nothing and Apply
- **THEN** the window closes and the title shows no line under it

#### Scenario: Greeting mode without the week
@e2e exclude the text depends on the clock of the run; asserted with a fixed moment by src/utils/__tests__/titleWidget.spec.js and tests/Unit/Service/FirstPaintMetaTest.php::testTheTitleSubline

- **GIVEN** the title widget in greeting mode with Weeknummer switched off
- **WHEN** Pieter opens the dashboard on Tuesday 24 November 2026 at 09:10
- **THEN** the subline reads "Goedemorgen, Pieter · dinsdag 24 november 2026"

#### Scenario: Description mode on a group dashboard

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

@e2e exclude covered by src/constants/__tests__/widgetTextPaths.spec.js 'every type declares the paths the server knows' (vitest; `title` is one of the compared types)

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

### Requirement: The title's centred block can be offset vertically

A title placement with `content.blockOffset` a non-zero number from -32 to 32 SHALL move its centred text and figures
that many pixels down (positive) or up (negative) inside the placement. Without it, or with a value outside that range,
the block SHALL stay centred.

#### Scenario: Offset up

- **GIVEN** a title placement with `blockOffset` -12
- **WHEN** the page renders
- **THEN** the greeting is 12px higher than it would be centred, and the placement's size is unchanged

#### Scenario: Default unchanged

- **GIVEN** a title placement without `blockOffset`
- **WHEN** the page renders
- **THEN** the greeting and figures are centred in the placement as before

### Requirement: Figure lines can stay on one line

A title placement with figures and `content.figureLinesOneLine` `true` SHALL keep each figure's caption and note on one
line, so each tile is as wide as its longest line (at least its minimum width). Without it the lines SHALL wrap at the
tile's minimum width, as before.

#### Scenario: One line

- **GIVEN** a title placement with the figure caption "werkdagen doorlooptijd" and `figureLinesOneLine` `true`
- **WHEN** the page renders
- **THEN** the caption stands on one line and the tile is wider than its 128px minimum

#### Scenario: Default unchanged (figure lines can stay on one line)

- **GIVEN** a title placement with figures and without `figureLinesOneLine`
- **WHEN** the page renders
- **THEN** a caption longer than the tile wraps

### Requirement: The title's inline inset is configurable

A title placement with `content.inlineInset` a number from 0 to 64 SHALL inset its text and figures by that many
pixels at the start and end. Without it, or with a value outside that range, the inset SHALL stay 8px.

#### Scenario: Inset set

- **GIVEN** a title placement with `inlineInset` 16
- **WHEN** the page renders
- **THEN** the greeting starts 16px from the placement's left edge

#### Scenario: Default unchanged (title's inline inset is configurable)

- **GIVEN** a title placement without `inlineInset`
- **WHEN** the page renders
- **THEN** the greeting starts 8px from the placement's left edge

### Requirement: The title block offset applies outside edit mode

The title widget's `content.blockOffset` SHALL move the centred text and figures on a page in view mode as it does in
edit mode; the view-mode padding of the title SHALL keep `--lp-title-block-start-padding` and
`--lp-title-block-end-padding`.

#### Scenario: A placement with a negative offset
- **GIVEN** a title placement with `content.blockOffset: -15`
- **WHEN** the dashboard renders outside edit mode
- **THEN** the title block's bottom padding is 30px and the block sits 15px higher in its cell

#### Scenario: A placement without an offset
- **GIVEN** a title placement without `blockOffset`
- **WHEN** the dashboard renders outside edit mode
- **THEN** the block has no vertical padding, as before

### Requirement: A title can end its ground before its grid cell ends

The title widget SHALL write `content.cellEndTrim` (px, greater than 0 and at most 64) on its grid item as the CSS
variable `--lp-cell-end-trim`, and SHALL write nothing when the option is left out or out of range.

#### Scenario: A placement with a trim
- **GIVEN** a title placement with `content.cellEndTrim: 19.4`
- **WHEN** the dashboard renders
- **THEN** the title's grid item carries `--lp-cell-end-trim: 19.4px`

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/TitleWidget.cellEndTrim.spec.js "writes the trim on the grid item" (vitest: the property on the grid item reads 19.4px)


#### Scenario: A placement without a trim
- **GIVEN** a title placement without `cellEndTrim`
- **WHEN** the dashboard renders
- **THEN** the grid item carries no `--lp-cell-end-trim` and the page looks as before

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/TitleWidget.cellEndTrim.spec.js "writes nothing when left out or out of range" (vitest: no property when the key is left out, out of range or not a number)


### Requirement: REQ-TTL-015 A title can hide the page's controls

A title placement with `content.showControls` `false` SHALL NOT show the page's controls (More, the status line, the
period control) while the page is read, and SHALL NOT move them to another row or let them float. A placement without
it, or with `true`, SHALL show them at the title's top right as before. Edit mode SHALL keep its controls in the edit
bar.

#### Scenario: Band without More

- **GIVEN** a role start page whose title placement sets `showControls` `false`
- **WHEN** the reader opens the page
- **THEN** no "Meer" button shows in the greeting band, nor above or beside it

#### Scenario: Default unchanged (title can hide the page's controls)

- **GIVEN** a title placement without `showControls`
- **WHEN** the page renders
- **THEN** More shows at the title's top right, as before

### Requirement: REQ-TTL-013 The date line above a greeting heading can name who the page is for and the week

The `title` widget with the greeting as its heading SHALL write, when the date is on, the text of
`dateLineContext` and, with `dateLineWeek` true, the ISO week after the date, joined by " · ".
Without them the date line SHALL be the date alone.

#### Scenario: A team lead's date line
- **GIVEN** a title with `heading` "greeting", `dateLineContext` "team registratie Utrecht" and `dateLineWeek` true
- **WHEN** a Dutch reader opens the page on Monday 30 November 2026
- **THEN** the line above the greeting reads "maandag 30 november 2026 · team registratie Utrecht · week 49"

@e2e exclude the text depends on the clock of the run; asserted with a fixed moment by src/utils/__tests__/titleWidget.spec.js "adds the context and the week after the date when asked" (vitest, Tuesday 24 November 2026: the date, the context and week 48 in that order)


#### Scenario: Nothing asked
- **GIVEN** a title with `heading` "greeting" and neither key
- **WHEN** the page renders
- **THEN** the line above the greeting is the date alone

@e2e exclude the text depends on the clock of the run; asserted with a fixed moment by src/utils/__tests__/titleWidget.spec.js "writes only the date by default" (vitest)


#### Scenario: The date is off
- **GIVEN** a title with `showDate` false and both keys set
- **WHEN** the page renders
- **THEN** no date line is drawn

@e2e exclude covered by src/utils/__tests__/titleWidget.spec.js "writes no date line when the date is off, whatever else is asked" (vitest: the date line is empty with the context and the week set)


### Requirement: REQ-TTL-014 A figure's second line shows in the reader's language

The `title` widget SHALL resolve each figure's `note` and its `dateLineContext` in the reader's language.

#### Scenario: The context part in the reader's language
- **GIVEN** a title with `heading` "greeting", `dateLineWeek` true and `dateLineContext` with a Dutch "team registratie Utrecht" and an English "registration team Utrecht"
- **WHEN** a reader with language nl opens the page on Monday 30 November 2026, and again with language en and locale en_GB
- **THEN** the line reads "maandag 30 november 2026 · team registratie Utrecht · week 49" the first time
- **AND** "Monday, 30 November 2026 · registration team Utrecht · week 49" the second time

#### Scenario: Both sides list the same texts (figure's second line shows in the reader's language)
- **GIVEN** `lib/widget-text-paths.json` lists the `title` paths
- **WHEN** the frontend registry is loaded
- **THEN** the `title` entry declares the same translatable paths

@e2e exclude covered by src/constants/__tests__/widgetTextPaths.spec.js 'every type declares the paths the server knows' (vitest; `title` is one of the compared types)

### Requirement: A title can size its figures' note lines

The title widget SHALL accept `content.figureNoteSize`, a number of pixels from 8 to 24. When it is set and the title
draws figures, the note line under each figure's caption SHALL use that font size and the caption SHALL keep the
library's size. When it is left out, out of range or not a number, the title SHALL render exactly as before.

#### Scenario: A team lead band with smaller notes
- **GIVEN** a title placement with figures and `"figureNoteSize": 12`
- **WHEN** the start page renders
- **THEN** each figure's note line is 12px and its caption keeps its size

#### Scenario: A placement without the option
- **GIVEN** a title placement with figures and no `figureNoteSize`
- **WHEN** the start page renders
- **THEN** no note-size class or variable is set and the notes keep the library's size

### Requirement: REQ-TTL-014 The figures can always stand under the text

A title placement with figures and `content.figuresBelow` `true` SHALL lay out its figures on a row of their own under
the text, starting at the text's left edge, whether or not both would fit side by side, and SHALL keep the page's
controls at the top right. A placement without it SHALL lay out as before.

#### Scenario: Figures under a short sentence

- **GIVEN** a title placement with five figures, `figuresBelow` `true` and a sentence that fits beside them
- **WHEN** the page renders at 1440 wide
- **THEN** the figures form a row under the sentence, starting at the text's left edge

#### Scenario: Default unchanged (figures can always stand under the text)

- **GIVEN** a title placement with figures and no `figuresBelow`
- **WHEN** the page renders
- **THEN** the figures stand beside the text, or wrap under it only with `figuresWrap`, as before

### Requirement: REQ-TTL-011 The figures can wrap under the text

A title placement with figures and `content.figuresWrap` `true` SHALL lay out its text and figures on a wrapping row, so
the figures sit under the text, at its left, when both do not fit side by side. A placement without it SHALL keep the
figures beside the text.

#### Scenario: Figures under a long sentence

- **GIVEN** a title placement with four figures, `figuresWrap` `true` and a sentence wider than the room beside them
- **WHEN** the page renders
- **THEN** the figures form a row under the sentence, starting at the text's left edge

#### Scenario: Default stays beside

- **GIVEN** a title placement with figures and no `figuresWrap`
- **WHEN** the page renders
- **THEN** the figures stand beside the text, as before

### Requirement: REQ-TTL-011 The title widget can show figures beside the title

A title widget whose `content.figures` holds figures SHALL draw them at its right, read as the header widget reads its
figures; a one-row title and a title without figures SHALL draw none. Editing the title SHALL keep its figures.

#### Scenario: A role start page with figures
- **GIVEN** a title widget with `heading` "greeting" and four figures, three rows high
- **WHEN** the dashboard renders
- **THEN** the greeting is the page's h1 and the four figures stand to its right

#### Scenario: Editing the subline
- **GIVEN** that title widget
- **WHEN** its subline is changed in the edit form
- **THEN** its figures are still stored

### Requirement: REQ-TTL-009 The title widget can greet as its heading

A title widget whose content has `heading: 'greeting'` SHALL show the greeting for the time of day with the reader's
first name as its heading, the date written out on a line above it when `showDate` is on, and no greeting line under it.
A title widget without that key SHALL keep the dashboard's name as its heading.

#### Scenario: A role start page greets its reader

- **GIVEN** a dashboard whose title widget has `heading: 'greeting'` and `showDate: true`
- **WHEN** Sanne opens it in the morning
- **THEN** the heading reads "Goedemorgen, Sanne" and the line above it reads today's date

#### Scenario: Any other dashboard

- **GIVEN** a title widget without `heading`
- **WHEN** the dashboard opens
- **THEN** the heading is the dashboard's name, as before

### Requirement: REQ-TTL-010 The title widget can say a sentence with live counts

A title widget whose content has `summary.text` and `summary.counts` SHALL show, under its heading, the text with each
`{name}` placeholder replaced by the live count of that named OpenRegister source the reader may read, written in the
count's `one` form for 1 and its `other` form otherwise, `{n}` being the number. The sentence SHALL show only once every
count is read, and SHALL be left out when any count does not answer. A title widget without a summary SHALL ask for no
count.

#### Scenario: The KCC page says what is waiting

- **GIVEN** a title widget whose summary counts the reader's open cases and KCC questions
- **WHEN** Esmee, with 7 open cases and 1 open question, opens the dashboard
- **THEN** the line under the greeting reads "Vandaag staan er 7 zaken op jouw naam, 1 vraag van het KCC ..."

#### Scenario: A count does not answer

- **GIVEN** a summary whose questions source is not installed
- **WHEN** the dashboard opens
- **THEN** no sentence is shown and no number is guessed

### Requirement: REQ-TTL-017 A title can carry its own kind chip text
The title widget's content MAY carry `kindText`, a reader text. In description mode, at two or more rows high, a
non-blank `kindText` SHALL be drawn as the kind chip instead of the computed kind of dashboard. A blank or absent
`kindText` SHALL keep the computed chip; in greeting or none mode no chip SHALL be drawn.

#### Scenario: A department dashboard names itself and who shared it
- GIVEN a title in description mode with kindText "Department dashboard · shared by Marieke Jansen"
- WHEN the dashboard opens
- THEN the chip reads "Department dashboard · shared by Marieke Jansen"

#### Scenario: Without kindText nothing changes
- GIVEN a title in description mode without kindText on the reader's default personal dashboard
- THEN the chip reads "Personal dashboard · opens first"

#### Scenario: The seed's department dashboard
- GIVEN the zuiddrecht demo seed is loaded
- WHEN the Permits team dashboard opens
- THEN its title row shows the name and the chip "Department dashboard · shared by Marieke Jansen", not the greeting

@e2e exclude covered by DemoSeedScenarioFactsTest::testThePermitsTeamTitleNamesItsKind (phpunit, the seeded title) and src/components/Widgets/Renderers/__tests__/TitleWidget.spec.js 'draws a configured kind text as the chip instead of the computed kind (REQ-TTL-017)' (vitest)

### Requirement: REQ-TTL-018 The space between the title and its line is configurable
The title widget's content MAY carry `textGap`, a number of pixels from 0 to 48. The widget SHALL draw that space
between the title and its line. An absent, non-numeric or out-of-range `textGap` SHALL keep the stylesheet's gap
(4px, 6px for a greeting heading).

#### Scenario: A department dashboard with its chip under the name
- GIVEN a title in description mode with textGap 16
- WHEN the dashboard opens
- THEN the kind chip stands 16px under the name

#### Scenario: Without textGap nothing changes
- GIVEN a title without textGap
- THEN the title and its line stand 4px apart

### Requirement: A ground header keeps its title layout when it becomes the title widget
When a header placement with `content.ground` true becomes the title placement, its numeric `inlineInset`,
`blockOffset` and `textGap` SHALL be kept in the title's content. A value that is not a number SHALL be dropped.

#### Scenario: The start page title keeps its offset
@e2e exclude the conversion runs server side on read and upgrade; asserted by tests/Unit/Service/TitlePlacementServiceTest.php

- **GIVEN** Pieter's start page whose header has `ground: true`, `blockOffset: -16` and `textGap: 6`
- **WHEN** the header becomes the title widget
- **THEN** the title's content has `blockOffset: -16` and `textGap: 6`

#### Scenario: A non-number is dropped

- **GIVEN** a ground header with `blockOffset: "x"`
- **WHEN** it becomes the title widget
- **THEN** the title's content has no `blockOffset`

@e2e exclude covered by TitlePlacementServiceTest::testAGroundGreetingKeepsItsTitleLayout (phpunit)
