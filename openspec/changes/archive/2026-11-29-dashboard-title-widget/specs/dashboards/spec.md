# Delta: dashboards

## MODIFIED Requirements

### Requirement: The header says what dashboard this is and what the reader may do (REQ-DPD-001)

The title widget's subline in description mode (dashboard-title-widget REQ-TTL-005) SHALL show one line under the
dashboard title: the dashboard's description when it has one, then the kind of dashboard with its icon
("Persoonlijk dashboard", "Groepsdashboard van {group}", "Gedeeld door {person}"), what the reader may do on it
("alleen bekijken", "u mag widgets toevoegen", or nothing extra with full rights), "opent als eerste" when it is the
reader's default, and when it last changed ("bijgewerkt 10:45" today, the weekday within the last week, the date
before that), separated by " · ". The line SHALL be rendered complete in the first paint (first-paint-shell
REQ-FPS-001), so nothing shifts when the page takes over.

#### Scenario: A view-only group dashboard

- **GIVEN** Pieter has view-only rights on the group dashboard Managementinformatie of Bedrijfsvoering, without a
  description, last changed today at 10:45, title widget in description mode
- **WHEN** he opens it
- **THEN** the subline reads "Groepsdashboard van Bedrijfsvoering · alleen bekijken · bijgewerkt 10:45"

#### Scenario: Pieter's own default dashboard

- **GIVEN** Mijn werkplek is Pieter's personal default dashboard with its title widget in description mode
- **WHEN** he opens it
- **THEN** the subline reads "Persoonlijk dashboard · opent als eerste" followed by when it last changed
