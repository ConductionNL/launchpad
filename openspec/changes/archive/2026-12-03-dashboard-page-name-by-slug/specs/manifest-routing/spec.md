## MODIFIED Requirements

### Requirement: A Dashboard Opened By Its Address Publishes Its Name
While the workspace shows the dashboard its route addresses (`/dashboards/:id` by id or by uuid, or its slug
chain), LaunchPad MUST set `data-page-name` on the root element to that dashboard's name; on the start page,
while another dashboard is shown, and after the workspace unmounts, the attribute MUST be absent.

#### Scenario: A dashboard opened by its slug address
- GIVEN the dashboard "Dashboard" with slug `demo-kcc`, opened at /apps/launchpad/demo-kcc
- THEN the root element MUST carry `data-page-name="Dashboard"`

#### Scenario: A slug chain names its last dashboard
- GIVEN the dashboard "Mijn team" with slug `team` under a parent with slug `afdeling`, opened at /apps/launchpad/afdeling/team
- THEN the root element MUST carry `data-page-name="Mijn team"`

#### Scenario: A slug address that is not the open dashboard's
- GIVEN the open dashboard has slug `demo-vandaag` and the address's last slug is `start`
- THEN the root element MUST NOT carry `data-page-name`

#### Scenario: A dashboard opened by its uuid
- GIVEN the dashboard "Dashboard" opened at /apps/launchpad/dashboards/<its uuid>
- THEN the root element MUST carry `data-page-name="Dashboard"`
