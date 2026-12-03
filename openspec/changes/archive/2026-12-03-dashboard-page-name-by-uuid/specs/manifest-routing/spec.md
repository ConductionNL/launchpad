## MODIFIED Requirements

### Requirement: A Dashboard Opened By Its Address Publishes Its Name
While the workspace shows the dashboard its route addresses (`/dashboards/:id`, by id or by uuid), LaunchPad
MUST set `data-page-name` on the root element to that dashboard's name; on the start page, while another
dashboard is shown, and after the workspace unmounts, the attribute MUST be absent.

#### Scenario: The KCC dashboard
- GIVEN the dashboard "Dashboard" opened at /apps/launchpad/dashboards/<its id>
- THEN the root element MUST carry `data-page-name="Dashboard"`

#### Scenario: A dashboard opened by its uuid
- GIVEN the dashboard "Dashboard" opened at /apps/launchpad/dashboards/<its uuid>
- THEN the root element MUST carry `data-page-name="Dashboard"`

#### Scenario: The start page
- GIVEN /apps/launchpad/start
- THEN the root element MUST NOT carry `data-page-name`
