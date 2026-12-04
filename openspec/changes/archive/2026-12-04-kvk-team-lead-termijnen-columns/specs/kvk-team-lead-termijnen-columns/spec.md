## ADDED Requirements

### Requirement: The kvk team lead's deadline table uses the board's column widths

The kvk teamleider dashboard SHALL give its "Termijnen in gevaar" columns the board's widths, so case types and
company names are not cut off at the default even split.

#### Scenario: The team lead views Mijn team in the kvk set

- **GIVEN** the kvk-boards seed is loaded
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** the Zaak column is 240px wide and the Onderneming column 320px, as on board kvk/LpTeamLead
- **AND** "Doorlooptijd per zaaktype" shows the grey note "werkdagen, afgesloten in de afgelopen maand" right of its title
