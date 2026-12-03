# A dashboard opened by its slug address publishes its name

## Why
LaunchPad serves a dashboard under its slug chain (`/apps/launchpad/<slug>`, dashboard-deeplinking) and
moves `/dashboards/<uuid>` there. The page name published for the chrome (`data-page-name`) was only set for
the `/dashboards/:id` route, so a dashboard opened by its slug address kept the start page's chrome in a theme
that reads the name: the top-bar brand named the app ("Intranet") instead of the dashboard ("Dashboard"), and
the app's pin stayed current (board kvk/Dashboard: name "Dashboard", no current pin; report 20261203-1134,
one high with four flags on "header: app link Intranet").

## What changes
- The page name is also published when the route is a slug chain (the catch-all `pathMatch`) whose last slug
  is the open dashboard's slug.

## Impact
- `src/views/WorkspaceApp.vue` (`pageName`), its behaviour test. No option, no visual change without a theme
  that reads `data-page-name` (only thematiq's kvk set does: `--thematiq-brand-name: menu` and
  `--thematiq-pin-current-on-named-page: none`). Zuiddrecht and La Frankendesk unchanged.
