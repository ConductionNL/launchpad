# Delta: dashboard-public-share

## ADDED Requirements

### Requirement: A signed-in user at the start page address gets their own start page (REQ-PSP-004)

A signed-in user who opens `/apps/launchpad/start` SHALL get the workspace on
the dashboard the root `/apps/launchpad/` opens for them (REQ-DASH-018), never
the public start page, whether the public start page is on or off.

#### Scenario: A user with a chosen start page

- **GIVEN** a signed-in user whose chosen start page is their team's dashboard
- **AND** the default group has a dashboard with the slug `start`
- **WHEN** they open `/apps/launchpad/start`
- **THEN** the workspace opens on their team's dashboard

#### Scenario: A user without a chosen start page

- **GIVEN** a signed-in user without a chosen start page
- **WHEN** they open `/apps/launchpad/start`
- **THEN** the workspace opens on the dashboard the root opens for them, the default group's start page
