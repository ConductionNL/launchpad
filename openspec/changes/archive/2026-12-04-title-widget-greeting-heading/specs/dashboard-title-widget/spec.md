## ADDED Requirements

### Requirement: REQ-TTL-009 The title widget can greet as its heading

A title widget whose content has `heading: 'greeting'` SHALL show the greeting for the time of day with the reader's
first name as its heading, the date written out on a line above it when `showDate` is on, and no greeting line under it.
A title widget without that key SHALL keep the dashboard's name as its heading.

#### Scenario: A role start page greets its reader

- **GIVEN** a dashboard whose title widget has `heading: 'greeting'` and `showDate: true`
- **WHEN** Sanne opens it in the morning
- **THEN** the heading reads "Goedemorgen, Sanne" and the line above it reads today's date

#### Scenario: Any other dashboard

- **GIVEN** a title widget without `heading`
- **WHEN** the dashboard opens
- **THEN** the heading is the dashboard's name, as before
