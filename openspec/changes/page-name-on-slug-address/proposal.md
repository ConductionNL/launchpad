# A dashboard opened by its slug address publishes its name

## Why
A dashboard is also served under its slug address (`/apps/launchpad/<slug>`, REQ-DDL-002; `/dashboards/<uuid>`
redirects there). The page name published for the chrome (`data-page-name`) was set only for `/dashboards/:id`, so a
dashboard opened by its slug kept the start page's chrome: a theme that drops the current pin on a named page
(thematiq `--thematiq-pin-current-on-named-page: none`) still marked the app's pin current. Board kvk/Dashboard
(measured at `/apps/launchpad/demo-kcc`) shows no current pin; live showed the Intranet pin current (1 high flag).

## What changes
- On the catch-all route, the page name is the active dashboard's name when the route's path equals the slug path
  the server resolved (`deepLinkPath`) and the active dashboard is the one the server resolved (`activeDashboardId`).

## Impact
- `src/views/WorkspaceApp.vue` (`pageName`, `slugAddressedName`), its behaviour test. No option, no visual change
  without a theme that reads `data-page-name` (today only the kvk set does). The start page (`/`) names nothing.
