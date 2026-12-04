# Delta: manifest-routing

## ADDED Requirements

### Requirement: REQ-ROUTE-003a The page carries the addressed dashboard

When the page is opened at `/dashboards/<id or uuid>` and the caller can see
that dashboard, the page's initial state SHALL carry it as the active
dashboard, so the first load renders it without reading the reader's default
dashboard first. An address that names no dashboard the caller can see SHALL
fall back to the default resolver as before.

#### Scenario: A bookmarked board

- **GIVEN** pieter's default dashboard is "Today" and he can see "Project Havenpark"
- **WHEN** he opens `/dashboards/<uuid of Project Havenpark>`
- **THEN** the page carries "Project Havenpark" as the active dashboard
- **AND** no read of "Today" and no switch request is sent

#### Scenario: An address the reader cannot see

- **GIVEN** a uuid of a dashboard pieter cannot see
- **WHEN** he opens `/dashboards/<that uuid>`
- **THEN** the page carries the dashboard the default resolver picks
