# Delta: widgets

## ADDED Requirements

### Requirement: The first-screen renderers load while the app starts (REQ-WDG-053)

When the Workspace page carries its first dashboard load (`dashboardFirstLoad.active`), the renderers of the widgets
on the first screen (REQ-WDG-047) MUST be requested before the app's first render, from those placements, not only once
the dashboard view mounts. A renderer that is already loading or loaded MUST NOT be requested again. A page without a
carried dashboard requests nothing at start.

#### Scenario: A Workspace load

- **GIVEN** a Workspace page that carries the active dashboard
- **WHEN** launchpad-main starts
- **THEN** the renderer chunks of the widgets on the first screen are requested before the dashboard view mounts

#### Scenario: A page without a carried dashboard

- **GIVEN** a page of launchpad-main that does not carry a dashboard (Marketplace, Reports)
- **WHEN** launchpad-main starts
- **THEN** no renderer chunk is requested at start
