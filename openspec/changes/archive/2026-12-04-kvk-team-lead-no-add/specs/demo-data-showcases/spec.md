## ADDED Requirements

### Requirement: The team lead's deadlines list is read-only

The kvk-boards seed SHALL set `allowCreate: false` on the teamleider "Termijnen in gevaar" object-list placement.

#### Scenario: The team lead views Mijn team in the kvk set

- **GIVEN** the kvk-boards seed is loaded
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** "Termijnen in gevaar" shows its rows and the "Open in Dossiq" link
- **AND** no "Toevoegen" button is drawn under the table
