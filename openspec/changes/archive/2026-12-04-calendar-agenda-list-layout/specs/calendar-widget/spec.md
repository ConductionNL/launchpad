## ADDED Requirements

### Requirement: REQ-CAL-022 The agenda can draw ruled two-line rows

A calendar placement whose `content.agendaLayout` is `list` SHALL draw each agenda event as a row with the start time in
a fixed column, the title, and under it the event's location, else its calendar's name, else nothing. Rows SHALL be
separated by a 1px rule and carry no chip background. Day headers SHALL be omitted when every event falls on one day. A
placement without `agendaLayout: list` SHALL render the agenda as before.

#### Scenario: One day as a list

- **GIVEN** a placement with `agendaLayout` `list` and today's events "Weekstart" at 09:30 in "kamer 3.08" and
  "Afspraak" at 11:00 without a location in calendar "Work"
- **WHEN** the agenda renders
- **THEN** no day header shows, the rows read "09:30 Weekstart / kamer 3.08" and "11:00 Afspraak / Work"

#### Scenario: Several days keep their headers

- **GIVEN** a placement with `agendaLayout` `list` and events on two days
- **WHEN** the agenda renders
- **THEN** each day's rows sit under that day's header

#### Scenario: Default stays compact

- **GIVEN** a placement without `agendaLayout`
- **WHEN** the agenda renders
- **THEN** it shows day headers and compact rows with the calendar name chip, as before
