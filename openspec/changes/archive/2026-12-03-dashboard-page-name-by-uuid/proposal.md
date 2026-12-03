# A dashboard opened by its uuid publishes its name

## Why
A dashboard's address may name it by id or by uuid (`dashboardIdForAddress`). The page name published for
the chrome (`data-page-name`) compared only the numeric id with the route parameter, so a dashboard opened
by its uuid (a seeded link such as `/apps/launchpad/dashboards/3f6b2d84-...`) never published its name, and a
theme reading the name (top-bar brand, search wording, no current pin) kept the start page's chrome.

## What changes
- The page name is published when the open dashboard matches the route by id or by uuid.

## Impact
- `src/views/WorkspaceApp.vue` (`pageName`), its behaviour test. No option, no visual change without a theme
  that reads `data-page-name`.
