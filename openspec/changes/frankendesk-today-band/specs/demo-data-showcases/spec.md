## ADDED Requirements

### Requirement: REQ-DEMO-024 The La Frankendesk Today page opens on a greeting band with figures

The seed `frankendesk-boards` SHALL open dashboard `today` with one full-width `title` placement: the
greeting as the heading, the date line, a summary with live counts and figures for the cases in the
user's name and the deadlines this week, as board frankendesk-LpToday draws it.

#### Scenario: Inês opens her Today page

- **GIVEN** `occ launchpad:demo:load --seed=frankendesk-boards` ran
- **WHEN** `ines` opens `/apps/launchpad/`
- **THEN** the first row is one full-width title widget with the greeting, the date and two figures
- **AND** no weather or clock widget sits beside it
