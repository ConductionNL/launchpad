# Proposal: dead, duplicate and redirect pages are removed or folded in

## Why

Every page of the app is becoming manifest configuration over shared widgets. The page
`dashboard-detail` (`/dashboards/:id`) is the same component as `Workspace` addressed by an id, so the
manifest carries a second custom page that nothing needs.

## What changes

- The manifest no longer declares a `dashboard-detail` page.
- `routesFromManifest` registers one named route `dashboard-detail` at `/dashboards/:id` for the start
  page's component, next to the Workspace alias. It carries the start page's permission.
- The first-paint hand-over still counts that route as the dashboard view.
- The getting-started walkthrough starts on `Workspace`.
- Every name-based link (`StartPageMenu.openDashboard`, `runtimeDashboardMenu.linkRuntimeMenu`,
  `App.DASHBOARD_ROUTES`) keeps working, because the route name is unchanged.

## Out of scope

Other pages of the cleanup audit are separate stories.
