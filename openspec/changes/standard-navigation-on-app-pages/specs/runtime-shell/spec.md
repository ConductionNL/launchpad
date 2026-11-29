# Delta: runtime-shell

## MODIFIED Requirements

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
  (`StartPageMenu`) in the empty state. Both are the one menu of REQ-SHELL-013 (board LpMeer).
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

#### Scenario: No route renders the panel

- **GIVEN** a member opens Launchpad
- **WHEN** they visit `/`, `/start`, `/dashboards/:id` or a dashboard's slug path
- **THEN** no navigation panel MUST be rendered and the canvas MUST take the full width
- **AND WHEN** they visit `/store`, `/reports`, `/reports/dashboards`, `/flows`, `/flows/:id` or `/features-roadmap`
- **THEN** the app navigation MUST be rendered and the content MUST keep the normal content padding

#### Scenario: The dashboard view carries its destinations in More

- **GIVEN** a member with an active dashboard
- **WHEN** they open More
- **THEN** the menu MUST offer, under Settings, Documentation, Marketplace, Reports, Flows, Features & roadmap and the
  personal settings, beside the dashboards

#### Scenario: Another page carries More at its top

- **GIVEN** a member on the Reports page
- **WHEN** the page renders
- **THEN** no More button MUST be at the top end of the content and no end padding MUST be reserved for one
- **AND** the navigation's Dashboards entry MUST lead back to the dashboard view

#### Scenario: No destination is lost

- **GIVEN** the app's manifest
- **WHEN** the navigation and the More menu are built for a member and for an administrator
- **THEN** every manifest menu entry that passes the permission filter MUST be a destination in both, every router
  destination MUST be a page the app declares, and Admin settings MUST link to `/settings/admin/launchpad`

### Requirement: REQ-SHELL-013 One More menu, the same on every page

The page header of the dashboard canvas MUST carry one control: More. There MUST be no "Startpagina aanpassen" button,
no Menu button, no Edit button, no "Add widget" button and no Download button in the header; editing starts from More,
and the edit bar carries the edit actions.

More MUST be the same menu on every dashboard canvas page (board `launchpad/LpMeer`): on the start page, on any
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
items 4 to 8: no sidebar, favourites in the menu, the logos in its footer and Download as a menu action (boards LpMeer,
LpMeerAlle, LpWerkplek, LpVandaag). Ruben's decision of 29 Nov 2026: More lives on the dashboard canvas only.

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

## ADDED Requirements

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
