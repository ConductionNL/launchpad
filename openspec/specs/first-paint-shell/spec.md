---
status: done
---

# First Paint Shell Specification

## Purpose

The server renders a dashboard's first screen (header, every widget frame in its declared placeholder shape) as HTML, so the page is usable before the scripts arrive; the page then takes over without a layout shift and each widget fills its own frame when its data arrives. Built by the changes first-paint-skeleton and widget-declared-placeholders.

## Requirements

### Requirement: The server renders the page header as text (REQ-FPS-001)

When the workspace opens on a dashboard, the server SHALL render the dashboard's title widget (dashboard-title-widget
REQ-TTL-001) in the page's HTML, before any script runs (board `launchpad/LpLoading`): the dashboard's name as the
page's `h1` with its subline, at the title placement's grid position and size like every other frame (REQ-FPS-002).
In greeting mode the subline SHALL carry the greeting, the reader's first name and today's date in the reader's
language and time zone (lpvandaag-start-page), and the week number when the placement sets `showWeek`; in
description mode the description and the line of dashboards REQ-DPD-001; in mode `none` nothing. The page header row
above the grid SHALL carry no title: its actions (Meer, Download, the period control) SHALL be drawn as boxes of
their mounted size with their label, `aria-hidden` and not focusable, until the page takes over. The title SHALL be
real text, styled by an inline style block in the workspace template so it paints without waiting for a stylesheet
or script. Every value SHALL be escaped; the shell SHALL NOT print HTML from the database.

#### Scenario: Vandaag paints its greeting before the script runs

- **GIVEN** Pieter Jansen, language Dutch, time zone Europe/Amsterdam, whose start page is Mijn werkdag with its title
  widget in greeting mode at columns 1 to 6 of row 1
- **WHEN** he opens the start page on Monday 5 October 2026 at 13:10 with JavaScript disabled
- **THEN** the page shows the title "Vandaag" and "Goedemiddag, Pieter · maandag 5 oktober 2026" as text, inside the
  first grid frame at the widget's position
- **AND** the screen reader reads them as the page's heading and text

#### Scenario: A dashboard without a greeting paints its name

- **GIVEN** Marieke opens her dashboard "Projecten" with the description "Lopende projecten van team Ruimte" and the
  title widget in description mode
- **WHEN** the page's HTML arrives, before the script has run
- **THEN** the page shows the heading "Projecten" and the description at the title widget's position, and no heading
  above the grid

#### Scenario: A dashboard name with markup stays text
@e2e exclude an escaping property of the server template; pinned by tests/Unit/Service/FirstPaintShellTest.php::testEscapesEveryPrintedValue (a dashboard named `<img src=x onerror=alert(1)>` and a widget title with markup come out escaped)

- **GIVEN** a dashboard named `<b>Team</b>`
- **WHEN** the workspace opens on it
- **THEN** the heading reads `<b>Team</b>` as text and no element is created from it

### Requirement: The server renders every widget frame in place (REQ-FPS-002)

The server SHALL render a frame for every placement the mounted page will show, and only those, at the position and size
the grid will give it at every breakpoint (the dashboard's column count at 1400 px and wider, 8 columns from 1100 px,
4 below, with the same scaling and reading order as REQ-GRID-007), with the cell height and margin of REQ-GRID-012, and
on a dashboard that fills the screen with the same sharing of the height as lpvandaag-start-page. Each frame SHALL show
the widget's real title (its custom title, else the widget's catalogue title; none when `showTitle` is off) and a
placeholder in the shape the widget declares (REQ-FPS-009): rows for lists, lines for text, a block for a field, table,
chart or other single area, one square per tile for app tiles, a number block for counters. A section heading SHALL show
its title as text without a placeholder. The shell SHALL be built from the placements the page's initial state carries
for the same dashboard (REQ-INIT-006, after role permissions, visibility rules and the reader's personal layer), and
SHALL NOT read anything the page does not already read.

#### Scenario: Every widget sits at its place in the first paint

- **GIVEN** Pieter's start page Mijn werkdag as board LpToday draws it
- **WHEN** he opens it at 1440 × 900 and the first paint happens
- **THEN** every widget of LpToday has its frame at its own position and size, with its real title
- **AND** the calendar and mail show rows, the announcement shows lines, the search field shows a block and the app
  tiles show twelve squares

#### Scenario: The narrow layout is the grid's narrow layout

- **GIVEN** the same start page
- **WHEN** Pieter opens it at 1100 × 800 and at 390 × 844
- **THEN** every frame of the first paint has the position and size its grid item has once the page has loaded, at
  8 columns and at 4 columns in reading order

#### Scenario: A widget the reader may not see is not drawn

- **GIVEN** a group dashboard with a payroll widget that Pieter's role may not see, and a news widget he hid for himself
- **WHEN** he opens it
- **THEN** the first paint has no frame for the payroll widget and none for the news widget

#### Scenario: A view-only share draws only the widgets the viewer gets

- **GIVEN** a dashboard shared view-only with Olga, holding an app tile, a widget a visibility rule hides from her and
  Nextcloud widgets of which only some are in her catalogue
- **WHEN** she opens it before the page's scripts run
- **THEN** the shell has a block frame for the tile, no frame for the hidden widget, and a frame in its declared shape for
  each Nextcloud widget in her catalogue and none for the others
- **AND** once the scripts run the page takes over

#### Scenario: A group template dashboard draws its frames

- **GIVEN** a group template dashboard with an app tile and a Nextcloud widget
- **WHEN** a member of the group opens it before the page's scripts run
- **THEN** the shell has a block frame for the tile and a rows frame for the Nextcloud widget
- **AND** once the scripts run the page takes over

#### Scenario: The shell and the initial state name the same widgets

- **GIVEN** any dashboard the workspace opens on
- **WHEN** the page renders
- **THEN** the shell's frames name exactly the placements the page draws first (the `dashboardFirstLoad` envelope's, or a deep-linked dashboard's own), in the same order

@e2e exclude covered by PageControllerIndexTest::testTheShellFramesAreTheFirstLoadPlacementsAndCostNoExtraReads (phpunit; frames equal the dashboardFirstLoad placements, in order, for an owned and a group dashboard) and PageControllerIndexTest::testTheShellDrawsWhatThePageDrawsFirst (phpunit; a deep-linked dashboard's own placements)

### Requirement: The page takes over without a layout shift (REQ-FPS-003)

The mounted page SHALL take over from the shell without moving anything: until the dashboard grid has laid out, the
shell SHALL stay on screen and the mounting page SHALL stay out of sight, out of the accessibility tree and out of
keyboard focus; then the
page SHALL show the grid and remove the shell in the same frame. Every frame SHALL have the same position and size in
the shell as its grid item in the mounted page, within 1 px. The cumulative layout shift from first paint to the
hand-over SHALL be 0. Focus SHALL NOT move during the hand-over.

#### Scenario: Nothing moves when the page takes over

- **GIVEN** Pieter opens his start page
- **WHEN** the page takes over from the shell
- **THEN** every widget's frame keeps its position and size within 1 px
- **AND** the layout shift measured from first paint to the hand-over is 0

#### Scenario: Tab does not reach the page that is still mounting
@e2e exclude a focus event inside the boot window of about one second, which a Playwright run cannot time reliably; pinned by src/utils/__tests__/firstPaintHandover.spec.js 'keeps focus out of the held page without inert, and gives it back on the swap'

- **GIVEN** Pieter opens his start page and presses Tab while the shell shows
- **WHEN** focus would land on a control of the page that is still mounting
- **THEN** that control does not keep focus while it is out of sight
- **AND** after the hand-over it has focus, unless Pieter moved focus elsewhere meanwhile

#### Scenario: The page never flashes blank

- **GIVEN** Pieter opens his start page on a slow connection
- **WHEN** the script loads and the page mounts
- **THEN** every captured frame from first paint to the hand-over shows the header and the widget frames

@e2e exclude pinned by src/utils/__tests__/firstPaintHandover.spec.js 'hides the mount point while the shell shows, then swaps in one frame' (vitest: the shell stays until the one frame in which the page shows, so neither is ever blank); a captured-frame run on a slow connection is a timing measurement, not a pass or fail in a shared CI runner

### Requirement: Each widget fills its own frame when its data arrives (REQ-FPS-004)

No widget SHALL hold up the first paint or the hand-over. A widget whose data comes with the page (tiles, app tiles,
headings, text widgets, the announcement, the first page of a Files widget, through `workspaceBootReads`,
`workspaceApiReads` or its placement) SHALL render filled in the page's first render. Every other widget SHALL keep its
placeholder until its own content is there, then swap it for the content inside the same frame, independently of every
other widget. A waiting widget whose content fails SHALL show its error state (REQ-WDG-046) and count as done.

#### Scenario: What Nextcloud delivers comes first

- **GIVEN** Pieter's start page with app tiles, the announcement and a dossiq counter, and dossiq answers slowly
- **WHEN** the page has taken over
- **THEN** the app tiles and the announcement show their content in the first render
- **AND** the dossiq counter keeps its placeholder until dossiq answers, while the rest is usable (board LpLoadingPartial)

@e2e exclude covered in two halves: what comes with the page (tiles, acknowledgements, the default dashboard) is read without a request by tests/e2e/workspace-boot-reads-initial-state.spec.ts, and a widget that waits on its own data keeps its placeholder while the rest is filled by tests/e2e/first-paint-shell.spec.ts 'a slow widget keeps its placeholder while the others fill' (a held-back Nextcloud API widget stands in for the dossiq counter). The announcement frame carrying its card while the counter frame keeps its placeholder is pinned by tests/Unit/Service/FirstPaintShellTest.php::testWhatNextcloudDeliversComesFirst (phpunit).

#### Scenario: A slow widget does not hold up the others

- **GIVEN** Pieter's start page with the OpenProject work packages widget, and OpenProject takes 5 seconds to answer
- **WHEN** he opens the start page
- **THEN** every other first-screen widget shows its content as soon as its own data is there
- **AND** the work packages frame keeps its placeholder until OpenProject answers

### Requirement: The loading state is calm and accessible (REQ-FPS-005)

Every placeholder SHALL be `aria-hidden="true"`. A widget that is waiting SHALL carry `aria-busy="true"` on its card
and a frame in the design-system token `work-field` (AA for non-text); a loaded widget a frame in `work-line`. The page
SHALL have one status line with `role="status"`, next to Meer, that reads "Widgets worden geladen" (en "Loading
widgets") in the shell and then counts down the first-screen widgets still waiting, "Nog 7 widgets worden geladen" (en
"Still loading 7 widgets"), changing its text at most once every 2 seconds. When the last first-screen widget has loaded it SHALL announce "Alle
widgets geladen" (en "All widgets loaded") once, and SHALL then be emptied. The status line SHALL be the same element from the shell to the mounted page. Nothing SHALL be announced per
widget. The placeholders' shimmer SHALL be subtle (1.8 s) and SHALL NOT run under `prefers-reduced-motion: reduce`. The
shell SHALL use design-system tokens only, so dark mode and the NL Design themes apply.

#### Scenario: A screen reader hears one status line

- **GIVEN** Fatima uses a screen reader and opens her start page
- **WHEN** the page loads its widgets
- **THEN** she hears "Widgets worden geladen" once and later counts, not one announcement per widget
- **AND** no placeholder is read, and the waiting widgets are reported busy

#### Scenario: The status line counts down and goes

- **GIVEN** Pieter's start page with 7 first-screen widgets that wait on other apps
- **WHEN** the Nextcloud widgets have loaded
- **THEN** the status line reads "Nog 7 widgets worden geladen"
- **AND** when the last of the 7 is there, the status line announces "Alle widgets geladen" once and then is empty

#### Scenario: No shimmer with reduced motion

- **GIVEN** Henk has set his system to reduce motion
- **WHEN** he opens his start page
- **THEN** the placeholders show without a moving shimmer

### Requirement: No dashboard, no shell (REQ-FPS-006)

When the workspace opens without a dashboard to show (the caller has none, or may not read the active dashboard, so the
page carries no `dashboardFirstLoad`), the server SHALL render no header, frames or status line, and the page SHALL
mount as before (its empty state, REQ-SHELL-005). The shell SHALL never draw widgets the page will not show.

#### Scenario: A new user without a dashboard
@e2e exclude covered by FirstPaintTemplateTest::testANewUserWithoutADashboardGetsNoFramesAndNoStatusLine (phpunit): the page HTML for a reader without a dashboard holds no frame and no status line; and src/views/__tests__/Views.loadingState.spec.js::renders the empty-state CTA once loading=false and activeDashboard is still null (vitest) for the empty state once the page has mounted

- **GIVEN** Noor has no dashboard and no template applies to her
- **WHEN** she opens the workspace
- **THEN** the page's HTML holds no widget frames and no status line
- **AND** the empty state shows once the page has mounted

### Requirement: First paint is measured against the speed rule (REQ-FPS-007)

The performance suite SHALL measure on the reference stack, warm, before and after this change: first paint, first
useful content (the header text and every first-screen frame with its title painted), total (the status line emptied,
every first-screen widget loaded) and the Nextcloud floor (the workspace page itself with every script, style and translation bundle launchpad ships to the browser blocked, on the same reference stack, warm, in the same run), and
the layout shift from first paint to total. The workspace SHALL show its first useful content within 300 ms, SHALL be
complete within the Nextcloud floor plus 150 ms, and SHALL have a layout shift of 0 between the shell and the mounted
page.

On a GitHub-hosted runner (the run has `GITHUB_ACTIONS` set) the first useful content limit SHALL be 400 ms instead of
300 ms (Ruben, 24 Dec 2026): plain Nextcloud alone, with launchpad's bundles blocked, paints its first content at about
334 ms there, so 300 ms cannot pass whatever launchpad does. Local and other runs keep 300 ms. The limit is one named
constant in tests/e2e/support/firstPaintBudget.ts (`FIRST_CONTENT_LIMIT_GITHUB_RUNNER_MS`), and a failing run names the
limit that was in force.

A reading over any of these limits SHALL be measured once more, with the same two warm-up loads and the median of ten
loads, before the check fails (Ruben, 24 Dec 2026, launchpad#4674; the ADR-124 page budget re-measures the same way). The
check SHALL fail only when both readings are over, and its message SHALL name both readings and the limits that applied.
A first reading within its limits is the only one taken.

The floor carries the same core Nextcloud scripts as the workspace page (core-main, core-common, the unsupported-browser
check and its parser chunk, notifications, user_status), so floor and workspace differ only by launchpad's own browser
work (Ruben, 13 Dec 2026). The bare Dashboard floor it replaces runs a different set of core work, so the budget could carry up to about
250 ms of core script time on launchpad's side of the budget. The document response, launchpad's server-rendered shell
included, is in both floor and workspace, so the budget judges launchpad's browser cost.
The floor page is named in tests/performance/budget.json (`floor`) and blocked by
tests/e2e/support/launchpadFreeFloor.ts.

#### Scenario: The start page meets the speed rule
@e2e exclude a timing budget on the reference stack, not a pass or fail in a shared CI runner; measured by tests/e2e/performance.spec.ts (budget entry `workspace-first-paint` in tests/performance/budget.json) in the nightly sweep, and before and after in the PR on the reference stack

- **GIVEN** the reference stack, warm, with Mijn werkdag as the start page, and the floor measured in the same run on
  the workspace page with launchpad's own browser bundles blocked
- **WHEN** the start page is opened ten times
- **THEN** the median first useful content is at most 300 ms (400 ms on a GitHub-hosted runner)
- **AND** the median total is at most the Nextcloud floor plus 150 ms, and the layout shift is 0
- **AND** a reading over a limit is measured once more, and the start page fails only when both readings are over

### Requirement: REQ-FPS-007a The shell draws the title in the widget's weight

The first-paint shell SHALL draw a board's title heading in the same font weight as the mounted title widget, so the
mounted heading paints the same box as the shell's heading and the page's first useful content stays the shell's
paint (REQ-FPS-007).

#### Scenario: A board whose largest text is its title
@e2e exclude covered by src/components/Widgets/Renderers/__tests__/TitleWidget.firstContent.style.spec.js::both title rules name the same font-weight (vitest)

- **GIVEN** Hanneke's start board "Management information", whose title is the largest text on the first screen
- **WHEN** the page loads and the title widget mounts over the shell
- **THEN** the heading MUST keep its weight, and the page's largest contentful paint MUST remain the shell's heading


### Requirement: The shell says when the page could not load (REQ-FPS-008)

When the page has not taken over from the shell 15 seconds after the shell was painted (the scripts did not load or did
not run), the shell SHALL say "De pagina kon niet worden geladen" (en "The page could not load") with a Reload link that
opens the same address again (board `launchpad/LpLoadingFailed`). As the board draws it, the message SHALL be one notice
across the full width directly under the page title, not a dialog and not a bar at the bottom: an icon and a left edge in
accent-deep, the message in bold followed by "Controleer je verbinding en laad de pagina opnieuw." (en "Check your
connection and reload the page."), and Reload as a primary button; the widgets below it move down to make room. At the
same moment the status line goes and the placeholders stop shimmering. The message SHALL be announced once to a screen
reader and the link SHALL be reachable by keyboard. The shell SHALL do this without script. A page that takes over within
the 15 seconds SHALL never show the message.

#### Scenario: The scripts do not arrive

- **GIVEN** Pieter opens his start page and the launchpad scripts are blocked
- **WHEN** 15 seconds have passed
- **THEN** the shell says "De pagina kon niet worden geladen" with a Reload link
- **AND** the notice stands across the full width between the title and the widgets, with "Controleer je verbinding en
  laad de pagina opnieuw." and Reload as a primary button
- **AND** the status line is gone and no placeholder shimmers
- **AND** choosing Reload opens the start page again

#### Scenario: A normal load never shows the message

- **GIVEN** Pieter opens his start page and the scripts load
- **WHEN** the page takes over and 15 seconds pass
- **THEN** the message has never been shown

### Requirement: The placeholder shape comes from the widget's declaration (REQ-FPS-009)

The shape of a frame's placeholder, in the shell and in the mounted page alike, SHALL be the first of: the manifest
declaration the placement carries (`widgetDef.placeholder`); the declaration of the placement's widget type in
nextcloud-vue's widget registry, read on the server from the package's `widget-placeholders.json`; for a placement that
shows a Nextcloud dashboard widget, the value that widget's class returns from `getPlaceholder()`, carried as
`placeholder` in the widget catalogue; and otherwise `rows` from `first-paint-kinds.json`. A declared value that is not
one of `rows`, `lines`, `block`, `tiles`, `counter` or `heading` SHALL be ignored. `first-paint-kinds.json` SHALL NOT
hold an entry for a type that has a declaration. The shell SHALL print nextcloud-vue's placeholder markup, and the
mounted page SHALL draw it through `CnWidgetWrapper`, so both show the same shape for the same placement.

#### Scenario: A Conduction Nextcloud widget draws its declared shape

- **GIVEN** Pieter's start page has a Nextcloud dashboard widget of shillinq, "Revenue this month", whose class declares
  `rows`, and opencatalogi's "Retention review", whose class declares `counter`
- **WHEN** the first paint happens and when the page has taken over
- **THEN** the shillinq frame shows rows and the opencatalogi frame shows a number block, both times

@e2e exclude covered by tests/Unit/Service/FirstPaintShellPlaceholderTest.php::testTheShellResolvesTheFixture (first paint: the fixture cases "a Conduction Nextcloud widget declaring rows" and "... declaring counter") (phpunit) and src/components/__tests__/WidgetWrapper.declaredPlaceholder.spec.js (after the take-over: the mounted card hands CnWidgetWrapper rows for shillinq and counter for opencatalogi) (vitest)

#### Scenario: Another vendor's widget draws rows

- **GIVEN** Pieter's start page has the Nextcloud Talk widget, which declares nothing
- **WHEN** the first paint happens
- **THEN** its frame shows rows

@e2e exclude covered by FirstPaintShellTest::testKindOf (phpunit)

#### Scenario: A registry type uses the library's declaration

- **GIVEN** a placement of type `chart`, which nextcloud-vue's registry declares as `block`
- **WHEN** the first paint happens and when the page has taken over
- **THEN** the frame shows one block, both times

@e2e exclude covered by tests/Unit/Service/FirstPaintShellPlaceholderTest.php::testTheShellResolvesTheFixture (first paint: the fixture case "a registry type uses the library's declaration", chart -> block) (phpunit) and src/components/__tests__/WidgetWrapper.declaredPlaceholder.spec.js (after the take-over: a chart card waits in one block) (vitest)

#### Scenario: An invalid declaration falls back to rows

- **GIVEN** a Nextcloud widget whose class returns `spinner` from `getPlaceholder()`
- **WHEN** the catalogue is built
- **THEN** its descriptor carries no placeholder and its frame shows rows

@e2e exclude a server-side validation of a widget class's return value; pinned by tests/Unit/Service/WidgetFormatterTest.php::testInvalidPlaceholderIsDropped (a widget returning `spinner` gets no placeholder in its descriptor and draws rows)

#### Scenario: The mounted card keeps the shell's shape

- **GIVEN** a dashboard with widgets that wait as rows, lines, a block and squares
- **WHEN** it is opened once with the scripts held back and once normally
- **THEN** every widget's frame in the shell and its card on the mounted page carry the same placeholder shape

#### Scenario: The shell and the mounted page agree
@e2e exclude a parity property of two resolvers; pinned by the shared fixture tests/fixtures/widget-placeholders.json in tests/Unit/Service/FirstPaintShellPlaceholderTest.php and src/utils/__tests__/widgetPlaceholder.fixture.spec.js

- **GIVEN** the shared fixture of placements with a manifest declaration, a registry type, a declaring Nextcloud
  widget, a silent Nextcloud widget and an unknown type
- **WHEN** both resolvers run on it
- **THEN** they give the same shape for every placement

### Requirement: A list waits in the rows it loads into (REQ-FPS-010)

A placement's placeholder SHALL be, in order: its own `placeholder` declaration, the shape its content asks for under
`first-paint-kinds.json` `byContent`, its type's registry declaration, the Nextcloud widget's, the fallback table, and
`rows`. The server's first paint and the mounted card SHALL resolve the same shape.

#### Scenario: Vandaag eerst waits in dated rows

- GIVEN an `attention` placement with `content.layout` `list`
- WHEN the page is first painted and when the card mounts
- THEN both draw `dated` rows

#### Scenario: Mijn werkvoorraad waits in marked rows

- GIVEN an `object-list` placement whose content has a `rowMark`
- WHEN the page is first painted
- THEN it draws `marked` rows

#### Scenario: Agenda waits in timed rows

- GIVEN a `calendar` placement in agenda view (or without a view mode)
- WHEN the page is first painted
- THEN it draws `timed` rows; in month or week view a block

### Requirement: REQ-FPS-011 The shell draws the loaded page's ground and card shape

The first-paint shell SHALL draw its region on the same page ground the mounted app root draws
(`--nldesign-component-content-surface-background-color`, falling back to `--color-background-hover`), and its cards
with the corner radius `--lp-first-paint-card-radius` (default `12px`) and the top border `--lp-first-paint-card-accent`
(default the card's own 1px frame), so a house style that squares its cards or gives them a top line can make the
loading page look like the loaded page. Without these options the shell looks as before. The shell's region SHALL
also carry the class the mounted app's content region carries (`app-content`), so a house style that repaints the
content region (for example thematiq's design systems, which paint it `--color-main-background` and leave a set
without a content surface white) repaints the shell the same way.

#### Scenario: A house style with square cards and a top line
@e2e exclude covered by src/utils/__tests__/firstPaintShellHouseStyle.spec.js::draws square cards with the 4px line along the top on the style's content surface (vitest): the shell's inline card and ground rules resolved with and without the house-style custom properties

- **GIVEN** a house style that sets `--lp-first-paint-card-radius: 0px` and `--lp-first-paint-card-accent: 4px solid <highlight>`
- **WHEN** a start page loads and the shell shows "Widgets worden geladen"
- **THEN** the shell's cards MUST be square with the 4px line along the top, on the style's content surface

#### Scenario: A house style that sets nothing
@e2e exclude covered by src/utils/__tests__/firstPaintShellHouseStyle.spec.js::keeps 12px corners and the 1px frame on --color-background-hover when the house style sets nothing (vitest): the shell's inline card and ground rules resolved with and without the house-style custom properties

- **GIVEN** a house style that names neither option nor a content surface
- **WHEN** the shell shows
- **THEN** its cards MUST keep 12px corners and the 1px frame, on `--color-background-hover`

#### Scenario: A house style that repaints the content region
@e2e exclude covered by src/utils/__tests__/firstPaintShellGround.spec.js::draws the ground the mounted app root draws (pageGround) (vitest) and src/utils/__tests__/firstPaintShellGround.spec.js::carries the content region class, so a house style that repaints the loaded content region repaints the shell (vitest)

- **GIVEN** a house style whose design system paints the app's content region (`.app-content`) itself, and that names no content surface (rijkshuisstijl: white)
- **WHEN** a start page loads and the shell shows
- **THEN** the shell's region MUST carry `app-content` and draw the same ground as the loaded page's `#app-content-vue`, so the page does not change colour at hand-over


### Requirement: REQ-FPS-012 The shell draws an announcement card's text

For a placement that wears the announcement frame (`content.frame: "announcement"`) and shows its announcements in
full without a toolbar, the first-paint shell SHALL draw the first announcement the mounted widget shows (its
category chip, title and body, in the mounted card's sizes) from the announcements and read-state reads the page
already carries, so the mounted card paints the same box and the page's first useful content stays the shell's paint
(REQ-FPS-007). The shell SHALL apply the widget's own choice: no notices, none the reader closed, only the
placement's category when it names one, none of its excluded categories. Without such an announcement the frame
keeps its placeholder.

#### Scenario: Today's announcement card

- **GIVEN** Pieter's board Today with the announcement frame showing category "Announcement", one item
- **WHEN** the page loads
- **THEN** the shell MUST show that announcement's chip, title and body in the frame
- **AND** the page's largest contentful paint MUST remain the shell's paint when the widget mounts

#### Scenario: The reader closed the announcement

- **GIVEN** the only announcement in the category is closed by the reader
- **WHEN** the page loads
- **THEN** the frame MUST show its placeholder rows, as the widget will show no card

### Requirement: REQ-FPS-013 On a phone the shell draws the notices in the title's frame

On a screen narrower than 768 px, on a dashboard with a title widget, the first-paint shell SHALL draw the install
offer (REQ-PLB-009) and the hidden-widgets notice (REQ-MRA-007) inside the title widget's frame, under the title, as
the mounted page does (board LpMobile). The title's frame SHALL keep the height of its content, in the grid's rows,
and every frame under it SHALL move by what the title's frame grows or shrinks against its authored rows, so each frame
sits where the mounted grid puts its card. The page SHALL take over from the shell only once the title's cell has its
content's height. On a wider screen nothing changes.

#### Scenario: The install offer on a phone

- **GIVEN** Pieter opens his dashboard with a title widget at 390 px in a browser tab
- **WHEN** the page paints before its scripts arrive
- **THEN** the offer to put Launchpad on the home screen is drawn under the title, inside the title's frame
- **AND** every other frame sits within 1 px of where the mounted page draws its card, and nothing moves at the
  hand-over

### Requirement: REQ-FPS-014 The shell keeps the loaded page's column

The first-paint shell SHALL read two CSS options a house style may set, so the loading page sits where the loaded
page sits: `--lp-first-paint-column-width` (default the full width) centres the shell's region in a column of that
width with the 20px side inset inside it, and `--lp-first-paint-item-margin` (default `8px`) is the space each frame
keeps around its card. Without them the shell looks as before.

#### Scenario: A house style with a 1280px column and 10px between cards

- **GIVEN** a house style that sets `--lp-first-paint-column-width: 1280px` and `--lp-first-paint-item-margin: 10px`, and holds the loaded page in the same column
- **WHEN** a start page loads at 1440px and the shell shows "Loading widgets"
- **THEN** every frame MUST sit where the grid puts its widget, within 1 px, and the title MUST not move at hand-over

@e2e exclude pinned by src/utils/__tests__/firstPaintPageColumn.spec.js (vitest: the 1280px column and 10px margin options and their defaults) and the geometry of tests/e2e/first-paint-shell.spec.ts 'every frame sits where the grid puts its widget' (playwright, within 1 px, no shift at hand-over)

#### Scenario: A house style that sets neither

- **GIVEN** a house style that names neither option
- **WHEN** the shell shows
- **THEN** its region MUST run the full width with the 20px inset and its frames MUST keep 8px around their cards

@e2e exclude pinned by Vitest firstPaintPageColumn.spec (the options and their defaults); the geometry is first-paint-shell.spec.ts 'every frame sits where the grid puts its widget'
