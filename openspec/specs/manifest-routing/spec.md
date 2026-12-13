# manifest-routing Specification

## Purpose
Make a page LaunchPad declares a page LaunchPad serves.

Before this change the app had no `vue-router` at all — `createRouter` appeared
nowhere in `src/` — and navigation was Pinia state that never touched the URL.
`src/manifest.json` declared nine pages and the app served one: `/store`,
`/reports` and `/flows` each redirected to `/dashboard`.

## Requirements

### Requirement: REQ-ROUTE-001 The route table is derived, not written

The router MUST build its routes from `manifest.pages`, so a declared page is a
routed page by construction and the two cannot drift.

The catch-all MUST use vue-router 4's named-parameter form
(`path: '/:pathMatch(.*)*'`). The bare `'*'` wildcard was removed in v4 and does
not warn — it simply never matches, and an unknown URL renders the shell with an
empty content area.

#### Scenario: A declared page resolves

- GIVEN `src/manifest.json` declares a page with a `route`
- WHEN a user navigates to that route
- THEN the router MUST match it
- AND the declared page type MUST render

### Requirement: REQ-ROUTE-002 The router base accepts both URL forms

Nextcloud serves an app under both `/apps/launchpad/…` and
`/index.php/apps/launchpad/…`. The router base MUST be read from the location,
falling back to `generateUrl`. A base that assumes one form makes every route on
the other miss, which presents as an empty content area rather than an error.

#### Scenario: index.php form

- GIVEN a visitor arrives on `/index.php/apps/launchpad/reports`
- THEN the Reports page MUST render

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

#### Scenario: An owner's new dashboard reaches their manifest

- **GIVEN** the administrator creates a dashboard with slug `e2e-owned` through OpenRegister
- **WHEN** they ask `GET /api/manifest` within the manifest cache's minute
- **THEN** its pages include the route `/e2e-owned`

### Requirement: REQ-ROUTE-003a The page carries the addressed dashboard

When the page is opened at `/dashboards/<id or uuid>` and the caller can see
that dashboard, the page's initial state SHALL carry it as the active
dashboard, so the first load renders it without reading the reader's default
dashboard first. An address that names no dashboard the caller can see SHALL
fall back to the default resolver as before.

#### Scenario: A bookmarked board

- **GIVEN** pieter's default dashboard is "Today" and he can see "Project Havenpark"
- **WHEN** he opens `/dashboards/<uuid of Project Havenpark>`
- **THEN** the page carries "Project Havenpark" as the active dashboard
- **AND** no read of "Today" and no switch request is sent

#### Scenario: An address the reader cannot see

- **GIVEN** a uuid of a dashboard pieter cannot see
- **WHEN** he opens `/dashboards/<that uuid>`
- **THEN** the page carries the dashboard the default resolver picks

### Requirement: REQ-ROUTE-004 The shared chrome renders, with the workspace inside it

The app MUST root on `CnAppRoot`, which renders `CnAppNav` from `manifest.menu`
— including ADR-114's four footer destinations — around a `router-view`.

**This supersedes REQ-SHELL-001's chrome-slot clause.** That requirement had
`PageController` pass `'id-app-navigation' => null` to suppress Nextcloud's left
navigation panel, because the app rendered its own slide-in sidebar and nothing
else. `NcContent` allocates that panel for `CnAppNav`, so suppressing it would
leave the shared chrome with nowhere to render — an empty rail, not an error.
`PageController` MUST pass no chrome slot ids, as every other app in the fleet
does.

The slide-in sidebar is unaffected: it lives inside the workspace view, not in
the chrome slot.

#### Scenario: Both are present on the dashboard route

- GIVEN a user opens `/`
- THEN the shared chrome (`CnAppRoot`) MUST render (its navigation panel is left out on the
  dashboard canvas since runtime-shell REQ-SHELL-009; the destinations are in the More menu)
- AND `.workspace-shell` MUST render inside it

### Requirement: REQ-ROUTE-005 One skip link

The app MUST NOT write its own skip link. It had one because it did not root on
`NcContent` and so did not inherit Nextcloud's; `CnAppRoot` renders `NcContent`,
and two bypass links are worse than one.

`#launchpad-main-content` MUST keep `tabindex="-1"`, which the quick-search Esc
contract needs independently of any link.

#### Scenario: Nextcloud's skip link only

- GIVEN a user opens LaunchPad's start page
- THEN exactly one "Skip to main content" link MUST be on the page
- AND `#launchpad-main-content` MUST carry `tabindex="-1"`

@e2e exclude Checked in the live pass of 17 Nov 2026 on NC 34 (one link, tabindex -1); a single-count assertion in app-chrome would be the natural home.

### Requirement: REQ-ROUTE-006 A declared page names a component that exists

A `type: custom` page MUST name a component the registry resolves.

`admin-settings` named `AdminSettingsPage`, which has never existed, and
`admin-templates-index` named `TemplatesPage`, which is a tab inside the
Nextcloud admin section rather than a page. Both MUST resolve to a redirect to
`/settings/admin/launchpad`, which is where that functionality lives — rendering
half an admin surface beside the real one would be worse than the dead links
they were.

The redirect MUST render a real anchor as well as navigating, because a redirect
that only runs in `mounted` leaves a blank page for anyone whose navigation is
slow or blocked, and gives a keyboard user nothing to act on.

#### Scenario: The admin menu entry is not a dead link

- GIVEN a user activates the Admin settings entry
- THEN they MUST arrive at `/settings/admin/launchpad`

### Requirement: A Dashboard Opened By Its Address Publishes Its Name
While the workspace shows the dashboard its route addresses (`/dashboards/:id` by id or by uuid, or its slug
chain), LaunchPad MUST set `data-page-name` on the root element to that dashboard's name; on the start page,
while another dashboard is shown, and after the workspace unmounts, the attribute MUST be absent.

#### Scenario: A dashboard opened by its slug address
- GIVEN the dashboard "Dashboard" with slug `demo-kcc`, opened at /apps/launchpad/demo-kcc
- THEN the root element MUST carry `data-page-name="Dashboard"`

#### Scenario: A slug chain names its last dashboard
- GIVEN the dashboard "Mijn team" with slug `team` under a parent with slug `afdeling`, opened at /apps/launchpad/afdeling/team
- THEN the root element MUST carry `data-page-name="Mijn team"`

#### Scenario: A slug address that is not the open dashboard's
- GIVEN the open dashboard has slug `demo-vandaag` and the address's last slug is `start`
- THEN the root element MUST NOT carry `data-page-name`

#### Scenario: A dashboard opened by its uuid
- GIVEN the dashboard "Dashboard" opened at /apps/launchpad/dashboards/<its uuid>
- THEN the root element MUST carry `data-page-name="Dashboard"`

#### Scenario: The KCC dashboard
- GIVEN the dashboard "Dashboard" opened at /apps/launchpad/dashboards/<its id>
- THEN the root element MUST carry `data-page-name="Dashboard"`

#### Scenario: The start page
- GIVEN /apps/launchpad/start
- THEN the root element MUST NOT carry `data-page-name`

