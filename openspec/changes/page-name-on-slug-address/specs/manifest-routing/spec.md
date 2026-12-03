## MODIFIED Requirements

### Requirement: A Dashboard Opened By Its Address Publishes Its Name
While the workspace shows the dashboard its route addresses (`/dashboards/:id`, by id or by uuid, or the slug address
the server resolved to that dashboard), LaunchPad MUST set `data-page-name` on the root element to that dashboard's
name; on the start page, while another dashboard is shown, on an address the server did not resolve, and after the
workspace unmounts, the attribute MUST be absent.

#### Scenario: The KCC dashboard by its slug
- GIVEN the dashboard "Dashboard" whose slug path is /demo-kcc, opened at /apps/launchpad/demo-kcc
- THEN the root element MUST carry `data-page-name="Dashboard"`

#### Scenario: A dashboard opened by its uuid
- GIVEN the dashboard "Dashboard" opened at /apps/launchpad/dashboards/<its uuid>
- THEN the root element MUST carry `data-page-name="Dashboard"`

#### Scenario: The start page
- GIVEN /apps/launchpad/ showing the start dashboard, whose slug path the server also sends
- THEN the root element MUST NOT carry `data-page-name`

#### Scenario: An address the server did not resolve
- GIVEN /apps/launchpad/start while the server resolved /vandaag
- THEN the root element MUST NOT carry `data-page-name`
