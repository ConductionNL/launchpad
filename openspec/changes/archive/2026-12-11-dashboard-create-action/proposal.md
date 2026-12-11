# Proposal: dashboard-create-action

## Why

The zuidwaard start pages (boards `zuidwaard/LpSales`, `LpPlanner`, `LpFinance`, design-system main) write the top bar's create button as the role's object: Nieuwe lead, Nieuwe klus, Nieuwe factuur. `LpOwner` and `LpTechnician` draw none. The top bar's button is thematiq's: with the set's `--thematiq-quick-add-own-only` it is drawn only where the open app has a create button of its own (`#app-navigation-vue .app-navigation-new`), and it is named after that button. A Launchpad dashboard has no app navigation (runtime-shell REQ-SHELL-009), so on every start page the button is missing, whatever the board says. Nothing on the page tells the top bar what this start page lets its reader create.

## What changes

- A dashboard may store one create action `{label, href}` (REQ-DCA-001): the label a text or a language map, the href a path on this Nextcloud. NULL (every existing dashboard) means none. A copy of a dashboard keeps it.
- A demo seed may name it per dashboard as `createAction`; the label is written in every language the seed ships, like the dashboard's other texts (REQ-DCA-002). The zuidwaard seed names Nieuwe lead (pipelinq's leads, create dialog open), Nieuwe klus (planninq) and Nieuwe factuur (shillinq's sales invoices, create dialog open) on the three boards that draw them.
- The start page declares the open dashboard's action as one hidden `[data-page-create]` link, its label in the reader's language (REQ-DCA-003). It draws nothing itself.
- thematiq (its own change): the top bar reads `[data-page-create]` as the open page's own create action where the app navigation has none, so the written button shows the role's object and follows the link.

## What does not change

Dashboards without the field, every widget, the grid and the navigation. The dashboard update API does not accept the field yet: only a seed writes it. No new UI in Launchpad.

## Impact

- New column `launchpad_dashboards.create_action` (TEXT NULL), `Version002029Date20261211020000`.
- `lib/Db/Dashboard.php` (`createAction` in the wire format), `lib/Service/DashboardCreateAction.php` (validator), `DemoSeedDashboards`, `DemoSeedService`, `DashboardService` (fork copy).
- `src/components/Workspace/DashboardCreateAction.vue`, `src/views/WorkspaceApp.vue`.
- `data/demo-seed/zuidwaard-boards.json` and `.en.json`.
