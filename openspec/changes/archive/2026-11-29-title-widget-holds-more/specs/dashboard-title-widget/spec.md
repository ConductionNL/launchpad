# Delta: dashboard-title-widget

## MODIFIED Requirements

### Requirement: The dashboard title is a widget (REQ-TTL-001)

Launchpad SHALL have a built-in widget type `title` that renders the dashboard's name as the page's `h1` and one
subline under it, inside the dashboard grid at its own grid position (board `launchpad/LpTitelWidget`). The widget
SHALL have no title text of its own: it SHALL show the dashboard's name and description in the reader's language
(dashboard-language-content REQ-LANGUI-002), and renaming SHALL stay in Dashboard settings. A dashboard with a title
widget SHALL show no other heading with its name: the language heading SHALL then show only its note that the primary
language is shown. The widget SHALL draw no card: its text SHALL sit on the page ground like the greeting row on
`launchpad/LpVandaag`. Its content SHALL be `{subline: 'greeting' | 'description' | 'none', greeting: bool, showDate:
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
