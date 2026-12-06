# Delta: calendar-widget

## ADDED Requirements

### Requirement: REQ-CAL-024 Only the calendars a placement names are searched

The events read SHALL NOT search a calendar the placement does not name (by
key, uri or name) when the placement names its calendars. The events it
answers SHALL be the same as when every calendar was searched and the others'
matches were dropped.

#### Scenario: A widget on personal on an instance with register calendars

- **GIVEN** OpenRegister offers calendars for its calendar-enabled schemas to `ines`
- **AND** her calendar widget names only `personal`
- **WHEN** the widget reads its events
- **THEN** none of OpenRegister's calendars is searched
- **AND** the widget lists the same events from `personal` as before
