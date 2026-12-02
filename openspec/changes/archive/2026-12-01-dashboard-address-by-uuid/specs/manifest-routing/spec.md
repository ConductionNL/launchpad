## MODIFIED Requirements

### Requirement: REQ-ROUTE-003 A dashboard has an address

`/dashboards/:id` MUST select that dashboard, so a dashboard can be linked,
bookmarked and reopened (`dashboard-deeplinking`). `:id` MAY be the dashboard's
numeric id or its uuid; a uuid MUST resolve through the dashboards the caller can
see and MUST NOT be passed to the by-id API, which reads only an integer.

An absent or unknown id MUST be left alone: the dashboard store's own resolver
already picks a sensible active dashboard, and overriding it would make a bad
link empty the page instead of falling back.

#### Scenario: Cold deep link

- GIVEN a user opens `/dashboards/<id>` in a fresh browser
- THEN that dashboard MUST become the active one

#### Scenario: Deep link by uuid

- GIVEN a dashboard with uuid `3f6b2d84-...` shared with the user
- WHEN the user opens `/dashboards/3f6b2d84-...`
- THEN that dashboard MUST become the active one, not the dashboard with id 3

#### Scenario: Unknown id

- GIVEN a user opens `/dashboards/does-not-exist`
- THEN the store's resolved dashboard MUST still render
