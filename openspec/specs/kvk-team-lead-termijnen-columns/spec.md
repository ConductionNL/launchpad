# kvk-team-lead-termijnen-columns Specification

## Purpose
Coordinator fix list kvk 20261202-2158 for board kvk/LpTeamLead: the "Termijnen in gevaar" table splits its width
evenly (about 203px a column), so case types and company names are cut off, where the board gives Zaak about 240px and
Onderneming about 320px. "Doorlooptijd per zaaktype" misses its grey note right of the title.

## Requirements

### Requirement: The kvk team lead's deadline table uses the board's column widths

The kvk teamleider dashboard SHALL give its "Termijnen in gevaar" columns the board's widths, so case types and
company names are not cut off at the default even split.

#### Scenario: The team lead views Mijn team in the kvk set
@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadDeadlineColumnsHaveTheBoardsWidths (phpunit, the seeded placements): Zaak 240px, Onderneming 320px and the lead-time chart's headerNote 'werkdagen, afgesloten in november'

- **GIVEN** the kvk-boards seed is loaded
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** the Zaak column is 240px wide and the Onderneming column 320px, as on board kvk/LpTeamLead
- **AND** "Doorlooptijd per zaaktype" shows the grey note "werkdagen, afgesloten in november" right of its title
