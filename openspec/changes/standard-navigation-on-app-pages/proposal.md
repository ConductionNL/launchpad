---
kind: code
depends_on: []
chain: []
---

# Proposal: standard-navigation-on-app-pages

## Why

The audit of page-specific shell overrides of 29 Nov 2026 (V2) found that LaunchPad has no app navigation on any page,
not only on the dashboard canvas. `src/App.vue` passes `hideMenu` to `CnAppRoot` on every route, so on Marketplace,
Reports, Flows and Features & roadmap the destinations sit in a More button floating at the top end of the content,
and `#app-content-vue:has(> .launchpad-page-menu)` adds end padding for it. Every other app's ordinary page has the
navigation panel and the normal content padding.

Ruben's decision of 29 Nov 2026 (rule of 28 Nov: no page differs from another in the shell): only the dashboard canvas
hides the app navigation, as core's Dashboard has none either. LaunchPad's other pages show the standard Nextcloud app
navigation like every app, and the floating More button only lives on the dashboard canvas.

## What changes

`runtime-shell`:

- **MODIFIED REQ-SHELL-009**: the dashboard canvas (the `Workspace` route `/` and `dashboard-detail` `/dashboards/:id`,
  also reached through `/start` and a dashboard's slug path) renders no navigation panel and carries its destinations
  in More, as today. Every other page of the app renders `CnAppNav` from the manifest menu, with the normal content
  padding and no floating More. The scenarios keep their names (the archive matches on them); their outcomes are the
  new ones.
- **MODIFIED REQ-SHELL-013**: More is the same menu on every dashboard canvas page (start page, any dashboard, the empty
  state) and is not rendered on the other pages. The "off the dashboard view" variant of the menu goes.
- **ADDED REQ-SHELL-020**: the navigation on LaunchPad's app pages, its entries and which one is active per route.

The navigation's entries come from the existing routes and menu entries (`src/manifest.json`):

| Route | Page (manifest id) | Active entry |
|---|---|---|
| `/store` | Marketplace (`Store`) | Marketplace |
| `/reports` | Reports (`Reports`) | Reports |
| `/reports/dashboards` | Dashboards report (`DashboardsReport`) | Reports |
| `/flows` | Flows (`Flows`) | Flows |
| `/flows/:id` | Flow (`FlowDetail`) | Flows |
| `/features-roadmap` | Features & roadmap (`FeaturesRoadmap`) | Features & roadmap |

The navigation (Ruben, 29 Nov 2026) has one main entry, Dashboards (back to the canvas). At the bottom come the
footer entries Documentation (external) and Features & roadmap, then the Settings foldout `CnAppNav` always draws,
grouped as the More menu groups them: Personal settings, Admin settings (administrators, a new tab), Marketplace,
Templates (administrators, the Templates tab of LaunchPad's admin page), Reports and Flows. On a page whose entry
sits in the foldout (Marketplace, Reports, Flows) the foldout is open when the page loads, so the active entry is
visible. Reports and Flows already sit in the manifest's `settings` section; Marketplace moves there from `footer`,
which is the only manifest menu change.

Templates and the admin pages are not app pages: they live in Nextcloud's settings (`/settings/admin/launchpad`),
which already shows Nextcloud's settings navigation (admin-settings REQ-ADM-036). They need no change.

## Boards

- launchpad/LpStore draws the Marketplace with More as the header's last button and no navigation panel. It needs a
  redraw with the standard app navigation and without More (follow-up for the design agent). Until then this change,
  as Ruben's later decision, wins over the board for those two points; the rest of LpStore stays canon.
- No board draws Reports (`/reports`, `/reports/dashboards`), Flows (`/flows`, `/flows/:id`) or Features & roadmap
  (`/features-roadmap`). Missing boards, listed as follow-ups: LpRapporten, LpFlows, LpFlow, LpFunctiesRoadmap (names
  proposed in the boards' Dutch naming).
- LpMeer, LpMeerAlle, LpMeerAlleenLezen, LpWerkplek and LpVandaag draw More on the dashboard canvas and stay canon.

## Impact

- `src/App.vue`: `hideMenu` only on the dashboard routes (and in a kiosk view); the `#header-actions` More, its
  `Teleport` to the page header, `watchPageMenuTarget` and the `.launchpad-page-menu` padding rules go.
- `src/manifest.json`: `StoreMenu` moves from `footer` to `settings`; the More menu builds its Settings group from the same
  entries and keeps its board order (`LAUNCHPAD_ORDER` in `moreMenuItems.js`), so More on the canvas does not change.
- The first-visit tour (REQ-SHELL-010) runs on the canvas and keeps pointing at More.
- e2e: `tests/e2e/no-navigation-panel.spec.ts` and `tests/e2e/store-more-menu-placement.spec.ts` change with the
  scenarios; `src/__tests__/App.pageMenuPlacement.spec.js` goes.

## Out of scope

- The look of the navigation itself: thematiq's shared navigation decides it (and nextcloud-vue's competing
  `cn-nav` rules are the audit's V3, a separate change).
- The dashboard canvas: unchanged.
- The kiosk view, public pages and print: not the signed-in shell.
