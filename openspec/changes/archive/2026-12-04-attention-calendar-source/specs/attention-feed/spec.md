# Delta: attention-feed

## ADDED Requirements

### Requirement: REQ-ATT-CALENDAR-001 A widget source can list the reader's calendar events

An attention widget's own source with `kind: "calendar"` SHALL count the
reader's events from the calendars its placement names (`internalCalendars`,
`externalIcsUrls`), inside the source's window (`from`, `to`; default `@now`
to `@today+1d`), keeping only events whose title contains `titleContains`
when set. Each event SHALL be a record whose row reads its fields through
`recordTitle` / `recordReason`, whose "when" column reads its start, and whose
link opens the Calendar app. A failed read SHALL fail the source, never count
as zero.

#### Scenario: A work instruction session in Vandaag eerst

- **GIVEN** a "Vandaag eerst" placement with `internalCalendars: ["personal"]` and a calendar source with `titleContains: "Werkinstructie"`, `recordTitle: "{title} lezen"`, `recordReason: "{description}"`
- **AND** the reader has the events "Weekstart team registratie" at 09:30 and "Werkinstructie UBO-opgave 2.3" at 15:30 today
- **WHEN** the list loads at 08:30
- **THEN** it shows one calendar row "Werkinstructie UBO-opgave 2.3 lezen" with "15:30" in its when column, linking to the Calendar app

#### Scenario: The calendar cannot be read

- **GIVEN** a calendar source
- **WHEN** the events endpoint fails
- **THEN** the source is failed and named, not shown as nothing to do
