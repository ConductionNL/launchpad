## MODIFIED Requirements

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
