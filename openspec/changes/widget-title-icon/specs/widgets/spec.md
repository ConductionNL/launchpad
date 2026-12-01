## ADDED Requirements

### Requirement: REQ-WDG-055 A placement can carry its own title icon

A placement whose `content.titleIcon` is a non-empty string SHALL show that icon (registry key, URL or SVG path) left of
the card title. A placement without one SHALL render as before.

#### Scenario: A card with its own icon

- **GIVEN** a placement with `content.titleIcon` `"Calendar"` and the title "Agenda"
- **WHEN** the dashboard renders it
- **THEN** a calendar icon shows left of "Agenda"

#### Scenario: A card without one

- **GIVEN** a placement without `content.titleIcon`
- **WHEN** the dashboard renders it
- **THEN** the card header is unchanged
