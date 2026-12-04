# Tasks: standard-navigation-on-app-pages

## 1. The navigation off the canvas (REQ-SHELL-009, REQ-SHELL-020)

- [x] 1.1 `src/App.vue`: `hideMenu` becomes a computed that is true on `DASHBOARD_ROUTES` (`Workspace`, `dashboard-detail`) and in a kiosk view, false elsewhere
- [x] 1.2 `src/App.vue`: remove the `#header-actions` More (`StartPageMenu` in a `Teleport`), `pageMenuTarget`, `watchPageMenuTarget` and the `.launchpad-page-menu` and `#app-content-vue:has(> .launchpad-page-menu)` rules; delete `src/utils/pageMenuTarget.js` if nothing else uses it
- [x] 1.3 (done-launchpad 4 Dec: gate-107 STORE placement exception for launchpad per the 29 Nov decision, ConductionNL/.github patch parked on the state branch; e2e navigation-off-the-canvas, app-chrome, store-more-menu-placement, admin-menu-permissions 22/22 on NC 34 + PostgreSQL 16; App.navigationPanel.spec 13/13) `src/manifest.json`: move `StoreMenu` from `footer` to `settings`; `ReportsMenu`, `FlowsMenu` and `admin-templates` stay in `settings`, `Documentation` and `FeaturesRoadmapMenu` in `footer`, so `dashboards` is the only main entry; foldout order Personal settings, Admin settings, Marketplace, Templates, Reports, Flows (the More menu's order)
- [x] 1.4 (CnAppNav marks the entry whose page route is a path prefix: /reports/dashboards, /reports/library, /flows/:id; no manifest change needed, unit-tested in App.navigationPanel.spec.js) Active entry per route: `DashboardsReport` marks Reports, `FlowDetail` marks Flows (child routes or the entry's `activeRoutes`, whichever `CnAppNav` supports; build it in nextcloud-vue if neither exists)
- [x] 1.4a (nextcloud-vue#2479, released 2.255.0: CnAppNav opens the foldout on its active entry; unit test there) The Settings foldout opens on load when the active entry sits in it (Marketplace, Reports, Flows); build it in nextcloud-vue `CnAppNav` if it cannot, with a unit test there
- [x] 1.5 `src/components/Workspace/moreMenuItems.js`: More on the canvas keeps the board order of its Settings group after the section move (`LAUNCHPAD_ORDER`, `SECTIONS`); unit test that the item list is unchanged
- [x] 1.6 First paint: a cold load of `/store` or `/reports` shows the navigation without a layout shift (first-paint-shell REQ-FPS-003); if the server skeleton has no navigation slot, it paints none for those routes
- [x] 1.7 Translations: nl for every entry label (every shipped locale)

## 2. Unit tests

- [x] 2.1 `src/__tests__/App.hideMenu.spec.js`: `hideMenu` per route (canvas routes, the six other routes, kiosk)
- [x] 2.2 Delete `src/__tests__/App.pageMenuPlacement.spec.js`
- [x] 2.3 Update the REQ-SHELL-009 citations in `src/App.vue` to this change

## 3. e2e

- [x] 3.1 (live 29 Nov on NC 34 + MariaDB + Redis: 7/7, and 7/7 with StoreMenu moved to `settings` locally; the spec reads Store's section from the manifest while 1.3 waits) `tests/e2e/no-navigation-panel.spec.ts` becomes `tests/e2e/navigation-off-the-canvas.spec.ts`: the canvas routes render no panel and More; `/store`, `/reports`, `/reports/dashboards`, `/flows`, `/flows/:id` and `/features-roadmap` render the navigation with the active entry, no More and no end padding. Cites `runtime-shell::no-route-renders-the-panel`, `::another-page-carries-more-at-its-top`, `::no-destination-is-lost`, `::the-dashboard-view-carries-its-destinations-in-more`, `::more-stays-on-the-canvas`, `::the-marketplace-shows-the-navigation`, `::a-flow-keeps-flows-active`, `::an-administrator-sees-the-admin-links`, `::dashboards-leads-back-to-the-canvas`
- [x] 3.2 (live 29 Nov: 1/1) `tests/e2e/store-more-menu-placement.spec.ts`: Publish is the header's last button and no More (`runtime-shell::more-is-the-last-button-of-the-store-page-header`)
- [x] 3.3 (live 29 Nov: app-chrome + admin-menu-permissions 14/14) `tests/e2e/app-chrome.spec.ts` and `tests/e2e/admin-menu-permissions.spec.ts`: read the destinations from the navigation off the canvas, from More on it

## 4. Boards and shell checks (follow-ups)

- [x] 4.1 (design-system#1228: LpStore draws the Marketplace with the part LpSidebar, Marktplaats active in the Instellingen foldout, and no More in the header) Design agent: redraw launchpad/LpStore with the standard app navigation and without More in the header
- [x] 4.2 (design-system#1228: LpReports, LpFlows and LpFlow drawn with LpSidebar; LpFunctiesRoadmap not drawn, Features & roadmap reads LpSidebar's footer entry. The build side is done: tasks 1.1 to 1.7 render CnAppNav on these routes. Two board points do not change the build: LpSidebar orders the foldout Marktplaats, Rapporten, Flows, Persoonlijke instellingen, Beheerinstellingen, Sjablonen, while REQ-SHELL-020 fixes the More menu's order (Personal settings, Admin settings, Marketplace, Templates, Reports, Flows), and its 264 px / 34 px rows are nextcloud-vue's shared look, which REQ-SHELL-020 forbids a LaunchPad rule for; the board follows the spec there, design-system follow-up) Design agent: draw the missing pages, LpReports (`/reports`, `/reports/dashboards`), LpFlows (`/flows`), LpFlow (`/flows/:id`) and LpFunctiesRoadmap (`/features-roadmap`), each with the standard app navigation
- [x] 4.3 (thematiq#2331, written, runs in nightly) thematiq: add `/apps/launchpad/store` to the same-shell-every-page e2e page list, so the navigation is measured against `/apps/deck/`
- [x] 4.4 Live check on the reference stack: `/apps/launchpad/store` beside `/apps/deck/upcoming`, result in the PR (29 Nov, NC 34 + MariaDB + Redis + APCu, deck 1.18.7: same structure; launchpad's navigation is 263 px vs 300, opaque vs translucent, 40-42 px vs 34 px entries, toggle on the edge vs in the header, all from nextcloud-vue's board look; follows 4.1's LpStore redraw)
