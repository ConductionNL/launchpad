## ADDED Requirements

### Requirement: The team lead's agenda uses the start page agenda rows

The kvk-boards seed SHALL give the teamleider "Agenda" card `agendaLayout: 'start'` and a 14px `--cn-widget-header-gap`.

#### Scenario: The team lead views Mijn team in the kvk set

- **GIVEN** the kvk-boards seed is loaded and the kvk token set is active
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** the Agenda card draws its rows like the registratie start page's Agenda
- **AND** its first row starts about 25px under the title
