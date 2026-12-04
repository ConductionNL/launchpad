## MODIFIED Requirements

### Requirement: The team lead's cards open their body at the board's distance under the title

The kvk-boards seed SHALL set `--cn-widget-header-gap` on the teamleider cards: 19px on "Werkvoorraad per medewerker"
and "Doorlooptijd per zaaktype", 12px on "Termijnen in gevaar", 9px on "Team vandaag" (its title row carries the
presence count).

#### Scenario: The team lead views Mijn team in the kvk set

- **GIVEN** the kvk-boards seed is loaded and the kvk token set is active
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** the first person row of "Team vandaag" starts about 22px under its title row
- **AND** cards on other pages keep the 8px header gap
