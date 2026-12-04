---
status: done
---

# Runtime Shell Specification

## Purpose

The `runtime-shell` capability owns the user-facing workspace page chrome — the mount point, the way to the dashboards through More, the empty-state branch, and the lifecycle hooks that bind it all together. It is the page-level orchestrator that coordinates four sibling capabilities (`dashboard-switcher`, `widget-add-edit-modal`, `widget-context-menu`, `grid-layout`) and gates editing affordances based on user role and active dashboard scope.

The shell deliberately holds NO source-of-truth data of its own — every key it consumes flows through the typed initial-state contract via `provide` / `inject`, and every persistence call routes through existing dashboard endpoints. Local state is restricted to UI-only fields (currently just `sidebarOpen` after `runtime-shell-trim` removed the toolbar's `saving` + `showAddDropdown` fields).

## Requirements

### Requirement: Single mount point (REQ-SHELL-001)

The system MUST render the workspace Vue app into exactly one DOM element (id `workspace-vue`, the id `src/main.js` mounts on), located inside a `<div id="app-workspace" class="launchpad-workspace">` provided by `templates/index.php`. Nextcloud's chrome MUST treat `#app-workspace` as the main content slot (`'id-app-content' => '#app-workspace'`). No left navigation slot MUST be allocated by the chrome (`'id-app-navigation' => null`) — the shell renders its own slide-in sidebar instead.

#### Scenario: Mount point present

- GIVEN the user has navigated to the workspace page
- WHEN the page HTML is rendered
- THEN the rendered HTML MUST contain exactly one `<div id="workspace-vue">`
- AND it MUST be a child of `<div id="app-workspace">`
- AND no Nextcloud chrome navigation panel MUST be rendered

### Requirement: REQ-SHELL-002 Edit affordances gated by canEdit

`canEdit` (`isAdmin || dashboardSource === 'user'`) MUST gate:

- The per-widget right-click context menu (REQ-WDG-015)
- GridStack's `staticGrid` mode (false when `canEdit`, true otherwise)
- More's edit entries: "Edit" and "Add widget" (REQ-SHELL-013), and with them the edit bar and its "Dashboard settings" (dashboards REQ-EDIT-001)

`canEdit` MUST NOT gate any toolbar (none exists) or any sidebar entries (the sidebar shows the same dashboards regardless; per-row create/delete affordances have their own gating per REQ-SWITCH-005).

#### Scenario: Non-edit user has no edit affordances visible

- **GIVEN** a non-admin user viewing a `group_shared` dashboard (`dashboardSource === 'group'`)
- **WHEN** they open the action menu
- **THEN** no "Edit" or "Add widget" entries MUST be visible
- **AND** right-clicking any widget MUST fall through to the browser's native context menu

#### Scenario: canEdit user sees full edit menu

- **GIVEN** an admin user viewing any dashboard
- **WHEN** they open the action menu
- **THEN** "Edit", "Add widget" and, under Settings, "Documentation" MUST all be present
- **AND** in edit mode, right-clicking a widget MUST open the widget context menu (REQ-WDG-015, which keeps view mode on the browser's native menu)

### Requirement: REQ-SHELL-003 Toolbar contents

When `canEdit` is true, the toolbar MUST render exactly two affordances: an **Add Widget** dropdown button (sourced from the widget type registry — see `widget-add-edit-modal`) and a **Save Layout** button. Selecting an Add Widget option opens the modal pre-filled with that type. The Save Layout button MUST be disabled while a save request is in flight, and on click it MUST call `saveLayout()` which PUTs to `/api/dashboards/{uuid}` with `{layout: layout.value}` then toasts success or error.

#### Scenario: Add-widget dropdown lists all widget types

@e2e exclude REQ-SHELL-003 was REMOVED by openspec/changes/archive/2026-05-03-runtime-shell-trim (the toolbar with its Add Widget dropdown and Save Layout button was deleted; layout edits save per placement), but this spec was never synced, so there is no control to drive. The toolbar's absence is pinned by src/views/__tests__/WorkspaceApp.spec.js "does not render an in-page edit toolbar even when canEdit=true".

- GIVEN the widget-type registry contains 5 entries
- WHEN the user opens the Add Widget dropdown
- THEN it MUST display 5 menu items, one per registered type
- AND each item MUST be labelled with the type's translated display name

#### Scenario: Save sends layout to correct endpoint

@e2e exclude REQ-SHELL-003 was REMOVED by openspec/changes/archive/2026-05-03-runtime-shell-trim (the toolbar with its Add Widget dropdown and Save Layout button was deleted; layout edits save per placement), but this spec was never synced, so there is no control to drive. The toolbar's absence is pinned by src/views/__tests__/WorkspaceApp.spec.js "does not render an in-page edit toolbar even when canEdit=true".

- GIVEN `dashboardSource: 'user'` and `activeDashboardId: 'abc'`
- WHEN the user clicks Save
- THEN the system MUST send `PUT /api/dashboards/abc` with body `{layout: <current widgets>}`
- AND show a success toast on 200
- AND show an error toast on 4xx or 5xx

#### Scenario: Save button disabled while in flight

@e2e exclude REQ-SHELL-003 was REMOVED by openspec/changes/archive/2026-05-03-runtime-shell-trim (the toolbar with its Add Widget dropdown and Save Layout button was deleted; layout edits save per placement), but this spec was never synced, so there is no control to drive. The toolbar's absence is pinned by src/views/__tests__/WorkspaceApp.spec.js "does not render an in-page edit toolbar even when canEdit=true".

- GIVEN a Save request is in flight
- WHEN the user attempts to click Save again
- THEN the button MUST be disabled (HTML `disabled` attribute set)
- AND no second request MUST fire

### Requirement: Empty state (REQ-SHELL-005)

When the resolver returned no active dashboard, the shell MUST render an empty-state UI inside the grid container, directly on the page ground with no card or panel of its own, as board LpFirstTime draws it. Its heading is "You have no dashboard yet" (nl "U heeft nog geen dashboard").

When `allowUserDashboards` is `true` the empty state MUST show, in this order:

- the explanation "A dashboard puts your apps, messages and appointments in one place. Start with a few starter widgets and then adjust it as you like." (nl "Een dashboard zet uw apps, berichten en afspraken op één plek. Begin met een paar startwidgets en pas het daarna aan zoals u wilt.");
- the starter widgets: Apps, Calendar, Mail, Files, Weather and News from the organisation (nl Apps, Agenda, E-mail, Bestanden, Weer, Nieuws van de organisatie);
- the note "These 6 starter widgets go on it. You can move or remove them later." (nl "Deze 6 startwidgets komen erop. U kunt ze later verplaatsen of weghalen.");
- a primary "Create my first dashboard (with starter widgets)" button (nl "Maak mijn eerste dashboard (met startwidgets)") and a secondary "Start empty" button (nl "Leeg beginnen").

Both buttons create a personal dashboard named "My workspace" (nl "Mijn werkplek", as board LpFirstTime titles it) through `POST /api/dashboard`, which takes an optional `widgets` choice. `starters` seeds the starter widgets (`lib/Service/StarterWidgetSeeds.php`), each one usable without configuration: an `app-tiles` grid of the person's apps, a `calendar` agenda on their personal calendar, Nextcloud Mail's `mail` dashboard widget through `nc-widget`, `files`, `weather` at their weather-status location, and the organisation's `announcements`. `none` seeds nothing. With no choice the create keeps the default widget bundle (default-widget-bundle), so the "+" new-dashboard flow does not change.

When `allowUserDashboards` is `false` no create button and no starter list MUST be shown, and the message MUST direct the user to contact their administrator.

#### Scenario: A first dashboard with starter widgets
- GIVEN a member without a dashboard, and personal dashboards are allowed
- WHEN they choose "Create my first dashboard (with starter widgets)"
- THEN the new dashboard MUST hold the six starter widgets, in the order listed above

@e2e openspec/specs/runtime-shell/spec.md#req-shell-005

#### Scenario: A first dashboard started empty
- GIVEN a member without a dashboard, and personal dashboards are allowed
- WHEN they choose "Start empty"
- THEN the new dashboard MUST hold no widgets

@e2e openspec/specs/runtime-shell/spec.md#req-shell-005

#### Scenario: Empty state with creation enabled

@e2e exclude Unreachable on a live instance: since #361 (c9e58089) SeedDefaultDashboard provisions a dashboard on the reserved `default` group that every account resolves to, so no account gets the empty state without deleting the shipped default on a shared instance (runtime-shell-canEdit.spec.ts keeps its attempt as fixme for this reason). The branch is pinned by src/views/__tests__/WorkspaceApp.spec.js "empty state with allowUserDashboards renders Create CTA" and WorkspaceApp.behaviour.spec.js "creates a first dashboard from the empty state" and "creates an empty first dashboard from Start empty"; what each button stores is proved against the live endpoint by tests/e2e/first-run-starter-widgets.spec.ts.

- GIVEN no active dashboard is resolved
- AND `allowUserDashboards` is `true`
- WHEN the workspace renders
- THEN the empty-state MUST render with the starter widgets, a "Create my first dashboard (with starter widgets)" button and a "Start empty" button
- AND the first MUST call `POST /api/dashboard` with the name "My workspace" and `widgets: "starters"`, the second with `widgets: "none"`

#### Scenario: Empty state with creation disabled

@e2e exclude Unreachable on a live instance: since #361 (c9e58089) SeedDefaultDashboard provisions a dashboard on the reserved `default` group that every account resolves to, so no account gets the empty state without deleting the shipped default on a shared instance (runtime-shell-canEdit.spec.ts keeps its attempt as fixme for this reason). The branch is pinned by src/views/__tests__/WorkspaceApp.spec.js "empty state without allowUserDashboards hides Create CTA".

- GIVEN no active dashboard is resolved
- AND `allowUserDashboards` is `false`
- WHEN the workspace renders
- THEN the empty-state MUST render with a message explaining personal dashboards are disabled
- AND no "Create" button MUST be present

### Requirement: Lifecycle hooks (REQ-SHELL-007)

The shell MUST register a global `document.click` listener on mount (delegated to the grid composable's `handleClickOutside`) and remove it on unmount. The GridStack instance MUST be initialised after `nextTick()` (so the grid container ref is non-null) and destroyed on unmount.

#### Scenario: Listener and grid registered after mount

@e2e exclude Internal mount/unmount wiring with no browser-observable outcome. The document listener the shell registers today is `keydown` (Escape closes the sidebar), not a `click`/`handleClickOutside` one, which no longer exists in src/; its add/remove is pinned by src/views/__tests__/WorkspaceApp.behaviour.spec.js "stops listening for Escape once unmounted". The grid is created and destroyed by the shared library's grid component inside Views.vue; no LaunchPad unit test pins that.

- GIVEN the shell component is being mounted
- WHEN the `onMounted` hook runs
- THEN `document.addEventListener('click', handleClickOutside)` MUST have been called
- AND after `nextTick()` the GridStack instance MUST be initialised against the grid container ref

#### Scenario: Listener cleanup on unmount

@e2e exclude Internal mount/unmount wiring with no browser-observable outcome. The document listener the shell registers today is `keydown` (Escape closes the sidebar), not a `click`/`handleClickOutside` one, which no longer exists in src/; its add/remove is pinned by src/views/__tests__/WorkspaceApp.behaviour.spec.js "stops listening for Escape once unmounted". The grid is created and destroyed by the shared library's grid component inside Views.vue; no LaunchPad unit test pins that.

- GIVEN the shell has mounted and registered the click listener
- WHEN the shell unmounts (e.g. user navigates away)
- THEN `document.removeEventListener('click', handleClickOutside)` MUST be called
- AND the GridStack instance MUST be destroyed (no DOM leftover, no memory leak)

### Requirement: REQ-SHELL-008 The first-open support note is for administrators

The shared library's first-open support note (`CnSupportDialog`: donate, get support, suggest a feature, review) MUST be mounted for administrators only. `App.vue` passes `:supportDialog="false"` to `CnAppRoot` for every account without the `admin` permission (`utils/permissions.js`), so a member never sees it; for an administrator the library's own once-per-user behaviour applies.

**Why.** Every new user got the note on top of the start page an administrator had just set for their group (#782, seen for three fresh users on 5 October 2026). The note asks for things only an administrator can act on.

**What this does not change.** The first-visit tour (REQ-SHELL-010) is the library's walkthrough and is declared in `src/manifest.json`. The library withholds the tour while the support note is open, so the two never stack.

#### Scenario: A member's first visit shows no support note
- GIVEN Pieter is not an administrator and has never opened LaunchPad
- WHEN he opens LaunchPad
- THEN no "Support LaunchPad" dialog MUST open

#### Scenario: An administrator's first visit keeps the note
- GIVEN Ruben is an administrator and has never opened LaunchPad
- WHEN he opens LaunchPad
- THEN the note MUST open once, as before

#### Scenario: On the administration page the admin tour comes first
- GIVEN Noor is an administrator who has never opened LaunchPad
- WHEN she opens the administration page (`/apps/launchpad/admin`)
- THEN the admin tour (REQ-SHELL-011) MUST start and no "Support LaunchPad" dialog MUST open on that page load
- AND the note MUST open on her next page load of another LaunchPad page

### Requirement: REQ-SHELL-009 No navigation panel; the destinations are in the More menu

LaunchPad MUST NOT render a left navigation panel on the dashboard canvas, and MUST render the standard app navigation
on every other page of the app. The dashboard canvas is the `Workspace` route (`/`) and the `dashboard-detail` route
(`/dashboards/:id`), also when reached through `/start` or a dashboard's slug path; there `App.vue` passes `hideMenu`
to `CnAppRoot`, so neither `CnAppNav` nor the `#menu` slot renders and `NcAppContent` takes the full width, as core's
Dashboard does. On every other page (Marketplace, Reports, the dashboards report, Flows, a flow, Features & roadmap)
`hideMenu` MUST be false, `CnAppNav` MUST render from the manifest menu (REQ-SHELL-020), the content MUST keep the
normal content padding, and no floating More button MUST be rendered.

On the dashboard canvas everything the navigation offers MUST stay reachable through the More menu: the manifest's
menu entries (after the same permission filter the navigation applies), the personal settings dialog, and the links
into Launchpad's admin page in Nextcloud's settings (admin-settings REQ-ADM-036).

- On the dashboard view the workspace's own More menu (`DashboardMoreMenu`) carries them under its expandable Settings
  item, beside the dashboards and the open dashboard's actions. A member without an active dashboard gets the same menu
  (`StartPageMenu`) in the empty state. Both are the one menu of REQ-SHELL-013 (board LpMore).
- On every other page the navigation carries them; `App.vue` renders no More through `CnAppRoot`'s `#header-actions`
  slot and adds no end padding for one.
- The admin page is not a page of the app: it is rendered by Nextcloud's settings framework, shows Nextcloud's settings
  navigation and neither the More menu nor Launchpad's header (admin-settings REQ-ADM-036).
- A kiosk view (`?kiosk=1`, REQ-KIOSK-001) renders neither the navigation nor More.

The menus and the navigation are keyboard reachable with visible focus and use no colour of their own. An external
destination opens in a new tab.

The admin option "Start page without navigation panel" is no longer offered. Neither the frontend nor the backend reads
or writes it any more; a stored `start_page_without_navigation` row stays unread (admin-settings REQ-ASET-001).

**Why.** Ruben's review of 22 Nov 2026: the left panel makes no sense on the dashboard canvas. Ruben's decision of
29 Nov 2026 (rule of 28 Nov, no page differs from another in the shell): only the canvas hides the navigation; the
other pages show it like every app. Ruben's review of 27 Nov 2026, item 19: the admin page belongs to Nextcloud's
settings framework, not to the app shell.

#### Scenario: More is the last button of the store page header

- **GIVEN** a member on the Marketplace page, whose header draws Publish
- **WHEN** the page renders
- **THEN** Publish MUST be the last button of the page header's action row and no More button MUST be rendered there or anywhere on the page
- **AND** the app navigation MUST be shown on the left with Marketplace as the active entry

@e2e openspec/specs/runtime-shell/spec.md#req-shell-009

#### Scenario: No route renders the panel

- **GIVEN** a member opens Launchpad
- **WHEN** they visit `/`, `/start`, `/dashboards/:id` or a dashboard's slug path
- **THEN** no navigation panel MUST be rendered and the canvas MUST take the full width
- **AND WHEN** they visit `/store`, `/reports`, `/reports/dashboards`, `/flows`, `/flows/:id` or `/features-roadmap`
- **THEN** the app navigation MUST be rendered and the content MUST keep the normal content padding

@e2e openspec/specs/runtime-shell/spec.md#req-shell-009

#### Scenario: The dashboard view carries its destinations in More

- **GIVEN** a member with an active dashboard
- **WHEN** they open More
- **THEN** the menu MUST offer, under Settings, Documentation, Marketplace, Reports, Flows, Features & roadmap and the
  personal settings, beside the dashboards

@e2e openspec/specs/runtime-shell/spec.md#req-shell-009

#### Scenario: Another page carries More at its top

- **GIVEN** a member on the Reports page
- **WHEN** the page renders
- **THEN** no More button MUST be at the top end of the content and no end padding MUST be reserved for one
- **AND** the navigation's Dashboards entry MUST lead back to the dashboard view

@e2e openspec/specs/runtime-shell/spec.md#req-shell-009

#### Scenario: No destination is lost

- **GIVEN** the app's manifest
- **WHEN** the navigation and the More menu are built for a member and for an administrator
- **THEN** every manifest menu entry that passes the permission filter MUST be a destination in both, every router
  destination MUST be a page the app declares, and Admin settings MUST link to `/settings/admin/launchpad`

@e2e openspec/specs/runtime-shell/spec.md#req-shell-009

### Requirement: REQ-SHELL-013 One More menu, the same on every page

The page header of the dashboard canvas MUST carry one control: More. There MUST be no "Startpagina aanpassen" button,
no Menu button, no Edit button, no "Add widget" button and no Download button in the header; editing starts from More,
and the edit bar carries the edit actions.

More MUST be the same menu on every dashboard canvas page (board `launchpad/LpMore`): on the start page, on any
dashboard and in the empty state. It MUST NOT be rendered on the app's other pages, which carry the app navigation
instead (REQ-SHELL-009, REQ-SHELL-020). It is a popover of 600 px with two columns and a footer: the left column holds
only Dashboards (REQ-SHELL-014), the right column This dashboard and below it Settings, the footer runs under both
columns (REQ-SHELL-017). Below 960 px it is one column in the order Dashboards, This dashboard, Settings, footer. In the
empty state there is no This dashboard group and Settings stands alone in the right column:

- **Dashboards** (left): REQ-SHELL-014 and REQ-SHELL-015.
- **This dashboard** (right, only where a dashboard is open): Edit, Add widget, Sharing, Copy link to this dashboard,
  Duplicate as new dashboard, Download, Set as default, and Delete last, in the error colour behind a rule. Each item
  keeps its rule: Edit and Add widget need edit rights, Sharing and Delete need ownership, Duplicate needs personal
  dashboards to be allowed and the quota not reached, Download is offered to everyone who can open the dashboard
  (REQ-DPD-003). Read receipts are not in this menu: they live on the Announcements tab of Launchpad's admin page
  (dashboard-acknowledgements REQ-ACK-008).
- **Settings** (right, at the bottom, below This dashboard's Delete and behind the same top rule): ONE menu item with a
  cog and a chevron, `aria-haspopup="true"` and `aria-expanded`. It starts folded each time the menu opens and unfolds
  in place as an indented group with a 2 px rule at its start: Personal settings, Admin settings (administrators
  only), Announcements (people who may manage announcements only; the Announcements tab of launchpad's admin page),
  Marketplace, Templates, Reports, Flows, Integrations, Documentation, Features and roadmap (nl Persoonlijke
  instellingen, Beheerinstellingen, Aankondigingen, Marktplaats, Sjablonen, Rapporten, Flows, Koppelingen,
  Documentatie, Functies en roadmap). An entry the board does not name follows at the end.

More MUST NOT offer Versions (a tab of the dashboard settings, REQ-DASH-039), Schedule or Unpublish (the Publication
tab), or a second Settings item under This dashboard; the dashboard settings open from the edit bar.

The shell MUST NOT render a sidebar-toggle (hamburger) button, a title strip with the active dashboard's name, a
dashboards sidebar or a standalone "Active dashboard" select.

The menu is a WAI-ARIA menu: the arrow keys move through every visible item over both columns in the visual order
(Dashboards, This dashboard, Settings and its unfolded group, the footer links last), Home and End jump to the first
and last, Right unfolds Settings and Left folds it, and Escape closes the menu and returns focus to More.

**Why.** Ruben's decisions of 22 and 23 Nov 2026 (one menu, identical everywhere on the canvas) and of 27 Nov 2026,
items 4 to 8: no sidebar, favourites in the menu, the logos in its footer and Download as a menu action (boards LpMore,
LpMoreAll, LpWorkspace, LpToday). Ruben's decision of 29 Nov 2026: More lives on the dashboard canvas only.

#### Scenario: The header carries only More

- **GIVEN** a member on the start page
- **WHEN** the page renders
- **THEN** the only control at the top MUST be More, with no "Startpagina aanpassen", Menu, Edit, Add widget or
  Download button
- **AND** no dashboards sidebar and no sidebar toggle MUST be rendered

#### Scenario: Settings unfolds in place

- **GIVEN** a member with More open
- **WHEN** they choose Settings
- **THEN** Settings, at the bottom of the right column below Delete, MUST report `aria-expanded="true"` and its
  destinations MUST show indented below it in that column, while the menu stays open

#### Scenario: This dashboard ends in Delete

- **GIVEN** the owner of the open dashboard with More open
- **WHEN** they read This dashboard
- **THEN** it MUST list Edit, Add widget, Sharing, Copy link to this dashboard, Duplicate as new dashboard, Download,
  Set as default and Delete, in that order, and no Versions or Settings item

#### Scenario: Escape returns focus to More

- **GIVEN** a member moving through More with the arrow keys
- **WHEN** they press Escape
- **THEN** the menu MUST close and focus MUST be on More

#### Scenario: Announcements for a manager only

- **GIVEN** Femke may manage announcements and is not an administrator, and Pieter may not
- **WHEN** each opens More and unfolds Settings
- **THEN** Femke MUST see Announcements and no Admin settings, and Pieter MUST see neither

#### Scenario: More stays on the canvas

- **GIVEN** a member on the start page who opens Flows from More
- **WHEN** the Flows page renders
- **THEN** no More button MUST be rendered and the app navigation MUST show Flows as the active entry

### Requirement: REQ-SHELL-010 First-visit tour

LaunchPad MUST declare one guided tour in `src/manifest.json` (`walkthrough`), and the shell MUST hand that manifest to the shared library's `CnAppRoot` (`src/App.vue`), which draws the tour with `CnWalkthrough`. The tour SHALL be `launchpad:getting-started`, titled "Getting started", triggered on a user's first visit. It teaches the four things a person does with dashboards, each step anchored on the real control in the More menu (REQ-SHELL-013), in this order (en / nl):

1. **Open More**, on the More button (`launchpad-more-menu`): "Your dashboards are under More" / "Uw dashboards staan onder Meer", "Open More to switch, star, create and edit dashboards." / "Open Meer om dashboards te wisselen, een ster te geven, te maken en te bewerken.", task "Open More" / "Open Meer". It moves on when the person opens More and offers no Next before that.
2. **Switch**, on the dashboard list (`launchpad-more-menu-dashboard-list`): "Switch dashboards" / "Wissel van dashboard", "Choose a dashboard in this list to open it. The open one is marked." / "Kies een dashboard in deze lijst om het te openen. Het open dashboard is gemarkeerd."
3. **Favourite**, on the first star (`launchpad-more-menu-star`, REQ-SHELL-016): "Star your favourites" / "Geef uw favorieten een ster", "Choose the star next to a dashboard. Starred dashboards come first in this list." / "Kies de ster naast een dashboard. Dashboards met een ster staan bovenaan in deze lijst."
4. **Create**, on New dashboard (`launchpad-more-menu-item-new-dashboard`, REQ-SHELL-015): "Create a dashboard" / "Maak een dashboard", "Choose New dashboard to start a dashboard of your own." / "Kies Nieuw dashboard om een eigen dashboard te beginnen."
5. **Edit**, on Edit in This dashboard (`launchpad-more-menu-item-edit`): "Edit a dashboard" / "Bewerk een dashboard", "Choose Edit to add, move and resize widgets. Save dashboard ends editing." / "Kies Bewerken om widgets toe te voegen, te verplaatsen en van formaat te veranderen. Met Dashboard opslaan stopt u met bewerken.", task "Choose Edit" / "Kies Bewerken". Choosing Edit enters edit mode and ends the tour; Finish ends it too.

Steps 2 to 5 move on with Next. Steps 3, 4 and 5 are optional: a person who lacks the control (no star on any row, creating not allowed, the open dashboard cannot be changed) skips that step. While a tour is on screen, the More menu MUST stay open on a click outside it (the tour's Next) and MUST open with the full dashboard list, so New dashboard is there; without a tour it folds and closes as REQ-SHELL-013 and REQ-SHELL-015 say. Escape and the More button still close it.

Completion MUST be stored per user under `walkthrough_completed_version` against the declared tour `version` (3), so raising the version shows the tour again. The version went from 2 to 3 when the tour changed from "dashboards and Flows" to these steps, so a person who finished the old tour sees the new one once. Drawing, dimming, skipping and reopening the tour belong to the library; this requirement covers only what LaunchPad declares and how its More menu behaves during the tour. The tour does not visit the admin settings.

Rewritten on 29 November 2026 (change user-tour-teaches-the-dashboards, REVIEW-LAUNCHPAD 50): the two-step tour (dashboards, then Flows) did not teach a person how to use their dashboards.

#### Scenario: A first visit starts the tour
- GIVEN Pieter has never completed the LaunchPad tour
- WHEN he opens LaunchPad
- THEN step 1, "Your dashboards are under More", MUST open on the Workspace page

#### Scenario: The tour points at More
- GIVEN the tour shows step 1
- WHEN Pieter reads it
- THEN the step MUST ring the More button, not the centre of the page, and offer no Next until he opens More

#### Scenario: The tour walks switch, star, create and edit
- GIVEN Pieter may create dashboards and is on a dashboard he can edit
- WHEN he opens More from step 1 and chooses Next on each step
- THEN the tour MUST ring, in order, the dashboard list, a star, New dashboard and Edit, and More MUST stay open throughout

#### Scenario: Choosing Edit ends the tour
- GIVEN the tour shows the Edit step
- WHEN Pieter chooses Edit
- THEN the dashboard MUST be in edit mode and the tour MUST end

#### Scenario: A finished tour stays closed
- GIVEN Pieter completed tour version 3
- WHEN he opens LaunchPad again
- THEN the tour MUST NOT start

### Requirement: The admin area has its own first-visit tour (REQ-SHELL-011)

LaunchPad MUST declare a second guided tour, `launchpad:admin-getting-started`, for the LaunchPad admin settings page. It MUST start on an administrator's first visit to that page and walk through six stops, in this order, as board LpAdminGeneral draws it ("Rondleiding door het beheer, stap 1 van 6"): the tabs General ("Algemeen"), Templates ("Sjablonen"), Roles and rights ("Rollen en rechten"), Sharing ("Delen"), Kiosk and Demo data ("Demogegevens"). Each stop MUST name its tab and say in one line what is set there; the first stop MUST say the tour is shown once. Each stop MUST offer Skip and Next. Completion MUST be stored per user like the Workspace tour (REQ-SHELL-010). A person who is not an administrator never sees it.

#### Scenario: An administrator's first visit to the admin page

- **GIVEN** Noor is a Nextcloud administrator who never opened the LaunchPad admin page
- **WHEN** she opens it
- **THEN** the admin tour starts on the General tab with "step 1 of 6"

#### Scenario: The tour visits the six tabs in order

- **GIVEN** Noor is on the first stop of the admin tour
- **WHEN** she chooses Next five times
- **THEN** the tour has visited General, Templates, Roles and rights, Sharing, Kiosk and Demo data, in that order

#### Scenario: A finished admin tour stays closed

- **GIVEN** Noor completed the admin tour
- **WHEN** she opens the admin page again
- **THEN** the admin tour does not start

### Requirement: The board grid sits on the page ground (REQ-SHELL-012)

LaunchPad MUST draw its pages on the page ground, not on the white content panel. `App.vue` passes `pageGround` to `CnAppRoot`, which paints the content area with the NL Design System content-surface token (`--nldesign-component-content-surface-background-color`), falling back to Nextcloud's `--color-background-hover`, in light and dark mode alike. Widgets keep their own surfaces (`.grid-stack-item-content` and the widget wrappers). LaunchPad adds no colour of its own for this.

**Why.** Ruben's review of 22 Nov 2026: the grid sat on a white card. The drawn boards (`launchpad/LpToday`, `launchpad/LpWorkspace`) put the grid on the page ground with white widget cards.

#### Scenario: The grid on the page ground
- GIVEN a member opens a dashboard
- WHEN the page renders
- THEN the content area MUST carry the page ground token, not the main background, and each widget MUST keep its own surface

@e2e openspec/specs/runtime-shell/spec.md#req-shell-012

### Requirement: The page header holds only launchpad's own actions (REQ-SHELL-NOBQ)

The row above the dashboard grid SHALL hold launchpad's own actions only, right-aligned: Meer, and Download and the
period control when the dashboard has them. It SHALL carry no title and no meta line: the dashboard's title is the
title widget inside the grid (dashboard-title-widget REQ-TTL-001, board `launchpad/LpTitleWidget`). On a narrow
screen the row SHALL keep the Meer icon button. Launchpad's pages SHALL NOT show the Buildiq in-app edit button, also
where Buildiq is enabled; the manifest SHALL set `openbuildEditable: false`.

#### Scenario: Buildiq is enabled

- **GIVEN** an instance with Buildiq enabled
- **WHEN** a person opens a launchpad dashboard
- **THEN** the page header shows no Buildiq edit button

#### Scenario: Only Meer above the grid

- **GIVEN** Pieter opens "Mijn werkplek", which has no period field and no download
- **WHEN** the page renders
- **THEN** the row above the grid holds the Meer button and no heading text, and the `h1` "Mijn werkplek" is inside
  the grid

### Requirement: The Dashboards column lists the favourite dashboards (REQ-SHELL-014)

The left column of More (board LpMore) MUST list the person's favourite dashboards, in the order they starred them, as
radio items (`role="menuitemradio"`) with the open one checked and highlighted, each with its icon, its name, the
marker default, shared or group where it applies, and its star (REQ-SHELL-016). Below the list, behind a rule, MUST
stand the entry More with the number of other dashboards ("8 more dashboards"), which expands the column
(REQ-SHELL-015).

Before the person has starred any dashboard, the column MUST show the open dashboard (checked), one line saying that a
starred dashboard appears here, and More (Ruben, 27 Nov 2026, launchpad#2204). Off the dashboard view no dashboard is
checked, and choosing one opens it on the dashboard view.

Opening More MUST NOT send a request: the favourites and the dashboards the person can open come with the page's
initial state.

#### Scenario: Pieter's favourites

- **GIVEN** Pieter starred Vandaag, Mijn werkplek, Team Vergunningen and Intranet Zuiddrecht, in that order, and can
  open twelve dashboards
- **WHEN** he opens More on Vandaag
- **THEN** the Dashboards column MUST list those four in that order, Vandaag checked and marked default, each with a
  filled star
- **AND** below them MUST stand More with "8 more dashboards"

#### Scenario: No favourites yet

- **GIVEN** Noor has starred nothing and is on "Mijn werkplek"
- **WHEN** she opens More
- **THEN** the column MUST show "Mijn werkplek" checked, the line that a starred dashboard appears here, and More

#### Scenario: Opening the menu fetches nothing

- **GIVEN** a member on a dashboard after the page has loaded
- **WHEN** they open More and press More in the Dashboards column
- **THEN** no request MUST be sent, except the one-time read of the detail fields for Filter by detail
  (REQ-SHELL-019) on the first unfold, and only when that read has not happened yet

### Requirement: More turns the column into the list of every dashboard (REQ-SHELL-015)

More at the foot of the Dashboards column MUST replace the column's content, in place inside the menu, with every
dashboard the person can open (board LpMoreAll), titled "All dashboards": the favourites first in starring order, then
the others (own, shared, group), each with its star, empty or filled. The column MUST scroll inside the menu with nine
rows visible while the menu keeps its size. Below the list, outside the scrolling area, MUST stand "New dashboard"
(nl "Nieuw dashboard"), offered only when personal dashboards are allowed and the person's quota is not reached: it
MUST create a personal dashboard named "My workspace" (`POST /api/dashboard`) and open it (Ruben, 27 Nov 2026; board
follow-up for LpMoreAll). The foot MUST read Less ("favourites only"), which returns the column to the favourites.
Closing the menu MUST also return it to the favourites. No separate page or sidebar MUST open.

#### Scenario: Expand and collapse

- **GIVEN** Pieter with four favourites and twelve dashboards
- **WHEN** he opens More and chooses More in the Dashboards column
- **THEN** the column MUST be titled "All dashboards", list all twelve with the four favourites first, and scroll
  inside the menu
- **AND** choosing Less MUST show the four favourites again

#### Scenario: New dashboard from the full list

- **GIVEN** personal dashboards are allowed and Pieter is under his quota
- **WHEN** he opens More, chooses More in the Dashboards column and then New dashboard
- **THEN** a personal dashboard "My workspace" MUST be created and opened

#### Scenario: No New dashboard without personal dashboards

- **GIVEN** an administrator turned personal dashboards off
- **WHEN** Pieter expands the Dashboards column
- **THEN** New dashboard MUST NOT be shown

#### Scenario: Open a dashboard from the full list

- **GIVEN** the expanded list
- **WHEN** Pieter chooses "Project Havenpark"
- **THEN** "Project Havenpark" MUST open and the menu MUST close

### Requirement: A star makes a dashboard a favourite, per person (REQ-SHELL-016)

Every dashboard row in the Dashboards column, short or expanded, MUST carry a star button with `aria-pressed`. An empty
star means not a favourite; pressing it MUST fill the star yellow (`#f0b400`) and add the dashboard to the end of the
person's favourites. Pressing a filled star MUST empty it and remove the dashboard from the favourites. The star's
accessible name MUST say what pressing it does ("Add to favourites: <name>", "Remove from favourites: <name>").
Pressing the star MUST NOT open the dashboard or close the menu.

The favourites MUST be stored per person on the server (`POST` and `DELETE /api/dashboards/{uuid}/favourite`, the
preference `favourite_dashboards`), so they follow the person to another browser. The server MUST answer 404 for a
dashboard the person cannot open. A favourite whose dashboard was deleted or is no longer visible MUST be dropped.
Set as default (This dashboard) MUST stay a separate action; starring MUST NOT change the start dashboard.

#### Scenario: Star a dashboard

- **GIVEN** Pieter has the expanded list open
- **WHEN** he presses the empty star of "Managementinformatie"
- **THEN** the star MUST be filled yellow with `aria-pressed="true"` and the menu MUST stay open
- **AND** after a reload, More MUST list "Managementinformatie" last among his favourites

#### Scenario: Unstar a dashboard

- **GIVEN** "Team Vergunningen" is one of Pieter's favourites
- **WHEN** he presses its filled star
- **THEN** it MUST leave the short list, and his start dashboard MUST be unchanged

#### Scenario: A dashboard the person cannot open

- **WHEN** Pieter sends `POST /api/dashboards/{uuid}/favourite` for a group dashboard he is not a member of
- **THEN** the response MUST be 404 and his favourites MUST be unchanged

### Requirement: The More menu ends in the Powered by footer (REQ-SHELL-017)

Under both columns of More MUST run a footer, behind a rule, with "Powered by" and the logos of sendent and Conduction
from the brand assets (board LpMore). The logos are the brands' own files, bundled in the app: sendent's primary logo
and Conduction's full logo, its cobalt hex mark beside its cobalt wordmark, on a light theme, their white versions on
a dark theme (Conduction's gold wordmark is for Conduction Certified partners only), at their own proportions with
clear space around each; Conduction's hex mark stands as high as the sendent logo. Each logo MUST link to
its company's site with `target="_blank" rel="noopener noreferrer"` and have the company name as its accessible name.
The footer MUST show on every page that shows More.

#### Scenario: The logos are in the menu

- **GIVEN** a member opens More
- **THEN** the menu's footer MUST show Powered by with the sendent and Conduction logos, each a link that opens in a new
  tab with `rel="noopener noreferrer"`

### Requirement: The default dashboard carries a Default pill (REQ-SHELL-018)

Ruben (27 Nov 2026, launchpad#2204; board LpMore after design-system#1215): the dashboard that opens automatically (the
effective default of REQ-EDM-001..005) MUST be marked in the More menu's Dashboards column, folded and expanded, with a
pill (badge) reading "Default" (nl "Standaard"), not with a star: the yellow star is the favourite (REQ-SHELL-016). The
pill MUST carry the tooltip "Opens automatically" (nl "Opent automatisch") and the accessible name "Default
dashboard". Exactly one row carries it. Set as default MUST move it to the chosen dashboard without a reload.

#### Scenario: The pill marks the effective default

- **GIVEN** Pieter pinned "Vandaag" as his default
- **WHEN** he opens More and More in the Dashboards column
- **THEN** the "Vandaag" row MUST show the Default pill with the tooltip "Opens automatically", and no other row MUST

#### Scenario: Set as default moves the pill

- **GIVEN** Pieter on "Team Vergunningen", whose row has no pill
- **WHEN** he chooses Set as default under This dashboard
- **THEN** the pill MUST move to "Team Vergunningen" without a page reload

### Requirement: The full list keeps the sidebar's icons, tree and detail filter (REQ-SHELL-019)

Ruben (27 Nov 2026, launchpad#2204; board LpMoreAll after design-system#1215): the expanded "All dashboards" list MUST
take over what only the removed sidebar offered. Each row MUST show the dashboard's icon through the shared icon
renderer (dashboard-icons). A dashboard with a parent MUST be listed indented under its parent, and a parent MUST carry an
expand control that shows or hides its children (REQ-TREEUI-001). When the administrator defined detail fields, "Filter
by detail" MUST stand above the list: choosing a field and a value MUST leave only the dashboards with that value
(REQ-MDUI-003), and clearing it MUST show every dashboard again. The detail fields MUST be read only the first time the
list is expanded, not when the page loads.

#### Scenario: Children under their parent

- **GIVEN** Sanne owns "Afdeling" with the child "Team Noord"
- **WHEN** she expands the Dashboards column
- **THEN** "Team Noord" MUST be listed indented under "Afdeling", and the expand control on "Afdeling" MUST hide and show
  it

#### Scenario: Filter by detail

- **GIVEN** the detail field Department, with Payroll set to Finance and Onboarding to HR
- **WHEN** Pieter expands the Dashboards column and filters on Department Finance
- **THEN** only Payroll MUST be listed

### Requirement: A dashboard the person cannot change says why in More (REQ-SHELL-021)

When a dashboard is open that the person cannot change (`canEdit` false, REQ-SHELL-002), the This dashboard group of
More (REQ-SHELL-013) MUST open, directly under its heading and before its actions, with one short notice that names
why (board `launchpad/LpMoreReadOnly`). The notice MUST be in the information style (light primary background,
information icon), MUST be a note (`role="note"`), not a menu item, and the arrow keys MUST NOT stop on it.

The notice MUST lead with what matters to the person: "You don't have permission to change this dashboard." / "Je
hebt geen rechten om dit dashboard aan te passen." It MUST then name the first reason that applies, in this order,
with these texts (en / nl):

1. Screen view: "It is open in screen view." / "Het staat open in schermweergave."
2. Shared with view rights only (the share's `permissionLevel` is `view_only`): "It was shared with you to view." /
   "Het is met je gedeeld om te bekijken."
3. A dashboard the administrator provides for everyone (source `default`): "Your administrator provides it for
   everyone." / "Je beheerder stelt het voor iedereen beschikbaar."
4. A group dashboard (source `group`): "Only the group's managers can change it." / "Alleen de beheerders van de groep
   kunnen het aanpassen."

When Duplicate as new dashboard is offered and the page is not the screen view, the notice MUST end with what the
person can do instead: "Make a copy to create your own version." / "Maak een kopie om je eigen versie te maken."

Below the notice This dashboard MUST list only the actions that do not change the dashboard: Copy link to this
dashboard, Duplicate as new dashboard (under its own rule: personal dashboards allowed and the quota not reached) and
Download. Edit, Add widget, Sharing, Set as default and Delete MUST be absent. Settings stays folded at the bottom of
the column as on every page.

A person who can change the dashboard MUST see no notice and the full list of REQ-SHELL-013. The reason MUST come from
what the page already holds (initial state and the active dashboard); opening More MUST NOT send a request for it.

**Why.** Ruben's review of 29 Nov 2026, launchpad item 28: actions disappeared without a word. Board
LpMoreReadOnly (design-system#1225) draws the notice and the reduced list. Item 47 of the same review: the notice
leads with the permission sentence, since that is what matters to the person, and the reason follows it.

#### Scenario: A group dashboard says why

- **GIVEN** Pieter, not an administrator, on the group dashboard Vandaag
- **WHEN** he opens More
- **THEN** directly under This dashboard MUST stand "You don't have permission to change this dashboard. Only the
  group's managers can change it. Make a copy to create your own version."
- **AND** This dashboard MUST list Copy link to this dashboard, Duplicate as new dashboard and Download, in that
  order, and no Edit, Add widget, Sharing, Set as default or Delete

#### Scenario: A dashboard shared to view

- **GIVEN** Noor opens a dashboard Femke shared with her with view rights only
- **WHEN** she opens More
- **THEN** the notice MUST start with "You don't have permission to change this dashboard. It was shared with you to
  view."

#### Scenario: The dashboard the administrator provides

- **GIVEN** Pieter on the dashboard the administrator provides for everyone
- **WHEN** he opens More
- **THEN** the notice MUST start with "You don't have permission to change this dashboard. Your administrator provides
  it for everyone."

#### Scenario: The owner sees no notice

- **GIVEN** Femke on her own dashboard
- **WHEN** she opens More
- **THEN** no notice MUST be shown and This dashboard MUST list the full set of REQ-SHELL-013

#### Scenario: The arrow keys skip the notice

- **GIVEN** Pieter on the group dashboard with More open
- **WHEN** he moves down from the last Dashboards item with the arrow keys into This dashboard
- **THEN** focus MUST land on Copy link to this dashboard, not on the notice

### Requirement: The workspace entry carries only what the first screen runs (REQ-SHELL-022)

The workspace entry bundle (`launchpad-main.js`) MUST NOT carry code that only
runs after a user action: dialogs and editors that open on demand, widget
forms and the toast library. Each MUST load
on first use, as its own chunk. Code the first screen runs (the dashboard
view, the grid, the widget frame and the renderers of the first viewport)
stays in the entry.

#### Scenario: a reader opens the Workspace
- GIVEN a person opens the Workspace and does nothing else
- THEN the browser does not load the add-widget dialog, the style editor, the widget forms or `@nextcloud/dialogs`

#### Scenario: the first toast of a page
- GIVEN a page on which no toast has been shown yet
- WHEN launchpad shows a toast
- THEN the toast library loads and the toast shows, in the order the calls were made

### Requirement: The navigation on LaunchPad's app pages (REQ-SHELL-020)

On every page of the app other than the dashboard canvas, LaunchPad MUST render `CnAppNav` from the manifest menu,
like every Conduction app. The main section MUST hold one entry, Dashboards (to the `Workspace` route). The footer
MUST hold Documentation (external, new tab) and Features & roadmap (`/features-roadmap`). The Settings foldout
`CnAppNav` draws MUST hold, in the order the More menu groups them: Personal settings, Admin settings for an
administrator (`/settings/admin/launchpad`, new tab), Marketplace (`/store`), Templates for an administrator (the
Templates tab of that page), Reports (`/reports`) and Flows (`/flows`). Exactly one entry MUST be active per route,
and when that entry sits in the Settings foldout the foldout MUST be open when the page loads:

| Route | Active entry |
|---|---|
| `/store` | Marketplace |
| `/reports`, `/reports/dashboards` | Reports |
| `/flows`, `/flows/:id` | Flows |
| `/features-roadmap` | Features & roadmap |

Labels MUST be translated (nl Dashboards, Marktplaats, Rapporten, Flows, Documentatie, Functies en roadmap,
Persoonlijke instellingen, Beheerinstellingen, Sjablonen), and the navigation's look MUST be the shared one thematiq
and nextcloud-vue draw for every app, with no LaunchPad rule of its own.

#### Scenario: The Marketplace shows the navigation

- **GIVEN** Pieter, a member, on `/store`
- **WHEN** the page renders
- **THEN** the navigation's main section shows only Dashboards
- **AND** its footer shows Documentation and Features & roadmap
- **AND** its Settings foldout is open and shows Personal settings, Marketplace, Reports and Flows, with Marketplace active and without Admin settings or Templates

#### Scenario: A flow keeps Flows active

- **GIVEN** Pieter on `/flows/12`
- **WHEN** the page renders
- **THEN** the Settings foldout is open and Flows is the active entry

#### Scenario: An administrator sees the admin links

- **GIVEN** Noor, an administrator, on `/reports/dashboards`
- **WHEN** she opens the Settings foldout
- **THEN** it shows Personal settings, Admin settings, Marketplace, Templates, Reports and Flows in that order
- **AND** Admin settings opens `/settings/admin/launchpad` in a new tab, and Reports is the active entry

#### Scenario: Dashboards leads back to the canvas

- **GIVEN** Pieter on `/features-roadmap`
- **WHEN** he chooses Dashboards in the navigation
- **THEN** the dashboard view opens without the navigation and with More in its header

#### Scenario: The same navigation as another app

- **GIVEN** thematiq's light layout on the instance
- **WHEN** Pieter opens `/store` and then `/apps/deck/`
- **THEN** the navigation has the same width, row height and selected-entry look on both pages

@e2e exclude a cross-app shell measurement owned by thematiq's same-shell-every-page e2e; this change adds /apps/launchpad/store to that spec's page list (tasks.md 4.3) instead of duplicating it here
