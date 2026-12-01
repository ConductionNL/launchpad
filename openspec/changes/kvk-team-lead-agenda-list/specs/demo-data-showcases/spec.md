## ADDED Requirements

### Requirement: The team lead's agenda is a ruled list

The kvk-boards seed SHALL set `agendaLayout: list` and `colorByCalendar: false` on the Agenda card of the teamleider
dashboard, as board kvk/LpTeamLead draws it.

#### Scenario: The team lead views today's agenda

- **GIVEN** the kvk-boards seed is loaded and ruud.hofstede has two events today
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** the Agenda card shows each event as a time, a title and a second line, with a rule between the rows
- **AND** no day header and no coloured chip background show
