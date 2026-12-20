# dashboards delta

## ADDED Requirements

### Requirement: REQ-DASH-040 One resolution order for the page and the API
The page shell and `GET /api/dashboard` SHALL resolve the dashboard a user opens in one order: the user's explicit
default, their primary group's default, the organisation default (`default` group), their own dashboards, the first
visible dashboard. No admin template SHALL be served as a live dashboard.

#### Scenario: The list shows what you get
- GIVEN a user whose group has a default group dashboard "Vandaag"
- WHEN they open `/apps/launchpad`
- THEN "Vandaag" opens
- AND "Vandaag" is in their dashboard switcher with the default badge

### Requirement: REQ-DASH-041 Portal-only users get no Launchpad dashboard
A user whose every group is listed in the app config `portal_groups`, and who is not an admin, SHALL get no dashboard
and no organisation default from Launchpad, and Launchpad SHALL NOT appear in their navigation.

#### Scenario: A portal resident signs in
- GIVEN `portal_groups` is `["portal-residents"]`
- AND a user is only in `portal-residents`
- WHEN they request `GET /api/dashboard`
- THEN no dashboard is returned
- AND Launchpad is not in their navigation
