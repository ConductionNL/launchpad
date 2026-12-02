## ADDED Requirements

### Requirement: The team lead's lead time chart refuses quietly

The kvk-boards seed SHALL set `endpointSource.refusedLabel` "Je hebt geen toegang tot deze cijfers." on the teamleider
"Doorlooptijd per zaaktype" chart.

#### Scenario: A reader without the reporting role

- **GIVEN** the kvk-boards seed is loaded and the reader lacks Dossiq's reporting role
- **WHEN** the reader opens "Mijn team"
- **THEN** "Doorlooptijd per zaaktype" shows "Je hebt geen toegang tot deze cijfers." as a muted line
- **AND** no English warning card is drawn
