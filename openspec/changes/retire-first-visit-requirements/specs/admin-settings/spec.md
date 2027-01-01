## MODIFIED Requirements

### Requirement: Allow Multiple Dashboards Setting (REQ-ASET-004)

When `allow_multiple_dashboards` is false, users MUST be limited to one dashboard.

#### Scenario: Second dashboard creation blocked
- GIVEN `allowMultipleDashboards` is set to `false`
- AND user "alice" already has 1 dashboard
- WHEN she sends POST /api/dashboard with body `{"name": "Second Dashboard"}`
- THEN the system MUST return HTTP 403 with a message indicating multiple dashboards are not allowed
- AND no dashboard MUST be created

#### Scenario: First dashboard creation allowed
- GIVEN `allowMultipleDashboards` is set to `false`
- AND user "bob" has no dashboards
- WHEN he sends POST /api/dashboard with body `{"name": "My Dashboard"}`
- THEN the system MUST allow the creation (this is his first dashboard)
- AND the response MUST return HTTP 201

#### Scenario: Multiple dashboards allowed (default)
- GIVEN `allowMultipleDashboards` is set to `true` (default)
- AND user "alice" already has 3 dashboards
- WHEN she sends POST /api/dashboard with body `{"name": "Fourth Dashboard"}`
- THEN the system MUST allow the creation
- AND the response MUST return HTTP 201

#### Scenario: Existing dashboards preserved when setting is disabled
- GIVEN user "alice" has 3 dashboards
- AND the admin sets `allow_multiple_dashboards` to `false`
- WHEN alice views her dashboards via GET /api/dashboards
- THEN all 3 existing dashboards MUST still be returned
- AND alice MUST NOT be able to create additional dashboards
- AND alice MUST be able to delete dashboards to get down to 1

#### Scenario: A new template makes no copy when a member opens LaunchPad
- GIVEN `allowMultipleDashboards` is set to `false`
- AND user "alice" has 1 dashboard
- AND a new admin template targets the group of alice and of "bob", who has never opened LaunchPad
- WHEN alice and bob open LaunchPad
- THEN the system MUST NOT create a dashboard from the template for either of them: opening LaunchPad never copies a template (admin-templates REQ-TMPL-025), whatever this setting says
- AND alice MUST keep exactly her 1 dashboard
- AND a member who wants the template starts from it through New from a template (REQ-TMPL-025); an admin who wants it on the copies members already carry uses re-sync (REQ-RESYNC-001)

