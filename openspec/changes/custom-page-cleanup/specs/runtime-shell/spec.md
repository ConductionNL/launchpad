## MODIFIED Requirements

### Requirement: The dashboard by id is one named route next to the start page

The manifest MUST NOT declare a `dashboard-detail` page. `routesFromManifest` MUST register one route named
`dashboard-detail` at `/dashboards/:id`, rendering the start page's component, with the start page's permission,
so every link by name keeps working.

#### Scenario: Opening a dashboard by its id

- **GIVEN** a manifest with a start page at `/` and no `dashboard-detail` page
- **WHEN** a user or a link opens `/dashboards/7` or the route named `dashboard-detail` with id 7
- **THEN** the start page's component opens that dashboard through the named route

#### Scenario: No start page

- **GIVEN** a manifest without a page at `/`
- **WHEN** the routes are built
- **THEN** no `dashboard-detail` route is registered and the catch-all redirects to `/`
