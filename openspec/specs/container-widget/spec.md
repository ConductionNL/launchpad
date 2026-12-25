---
status: done
---

# Container Widget Specification

## Purpose

The container widget hosts a sub-grid of child widget placements inside a single outer-grid cell. Authors compose dashboards out of logical sections (a heading + four KPI tiles, a "tabs" surface, a card with grouped content) without losing the move-as-one-unit drag behaviour of a top-level placement. Children are stored as nested `placements: WidgetPlacement[]` in the container's `content` blob and dispatched through the same widget registry that drives the top-level grid, so any registered widget type — including another container — can live inside one. Server-side validation caps recursion at three nested container levels (REQ-CONT-006) to prevent runaway depth.

## Data Model

Container placements use the existing `oc_launchpad_widget_placements.content` JSON column with the discriminated shape `{type: 'container', content: {...}}`. No schema migration is required.

The `content` object carries these fields:

- **placements** (`WidgetPlacement[]`, default `[]`) — child placements rendered inside the container's inner GridStack instance. Each child has the SAME shape as a top-level placement (`uuid`, `type`, `content`, `gridX`/`gridY`/`gridWidth`/`gridHeight`); coordinates are interpreted in the inner-grid's 4-column space.
- **backgroundColor** (string, default `'transparent'`) — CSS colour applied to the container wrapper.
- **padding** (`'none' | 'small' | 'medium' | 'large'`, default `'medium'`) — preset spacing between the wrapper edge and the inner grid.
- **title** (string, default `''`) — optional heading rendered above the inner grid; empty means no heading.

## Inner-grid configuration

The inner GridStack instance is initialised by `useNestedGridManager` with constants distinct from the top-level grid (REQ-CONT-002):

- `column: 4` (vs 12 outer)
- `cellHeight: 40` (vs 60 outer)
- `margin: 4` (vs 8 outer)
- `disableOneColumnMode: true` — nested grids do NOT respond to viewport breakpoints; they retain 4 columns regardless of viewport width.
- `acceptWidgets: true` — drag-from-picker into the inner grid works in edit mode.

## Recursion-depth invariant

The server enforces a maximum container nesting depth of **3 levels** (REQ-CONT-006). The `WidgetPlacementService::validateContainerDepth(array $content, int $depth = 0)` helper walks `content.placements[]` recursively and throws `InvalidArgumentException('container_depth_exceeded')` when a fourth nested container would be created. The widget controller catches the exception on `addWidget` and `updatePlacement` and returns HTTP 400 with envelope `{status: 'error', error: 'container_depth_exceeded', maxDepth: 3}` — no rows are inserted on violation.

## Requirements

### Requirement: REQ-CONT-001 Container widget type registered

The widget registry MUST include a `container` widget type whose `defaultContent` is `{placements: [], backgroundColor: 'transparent', padding: 'medium', title: ''}`. The container widget MUST be selectable from the unified Add Custom Widget picker (REQ-WDG-010 + REQ-WDG-019 EXPECTED_TYPES).

#### Scenario: Container appears in picker

- **GIVEN** the Add Custom Widget modal is open
- **WHEN** the type picker is opened
- **THEN** `container` MUST be in the list of selectable types
- **AND** picking it MUST mount the `ContainerForm` sub-form

### Requirement: REQ-CONT-002 Inner grid bounded by container cell

A container widget renders an inner GridStack instance bounded by the container's outer cell. The inner grid MUST use these constants (different from the top-level grid):

- `column: 4` (vs 12 outer)
- `cellHeight: 40` (vs 60 outer)
- `margin: 4` (vs 8 outer)
- `disableOneColumnMode: true` — nested grids do NOT respond to viewport breakpoints; they retain 4 columns regardless of viewport width

The inner grid is initialised via `useNestedGridManager` (a wrapper around `useGridManager` with the inner-grid constants).

#### Scenario: Inner grid initialised with correct config

- **GIVEN** a container placement with `content.placements: []`
- **WHEN** the container renders
- **THEN** an inner GridStack instance MUST be initialised on a child `<div>` element
- **AND** the instance's `column` MUST be 4
- **AND** the instance's `cellHeight` MUST be 40
- **AND** the instance's `margin` MUST be 4

### Requirement: REQ-CONT-003 Recursive child rendering

Each child placement in `content.placements[]` MUST be rendered via the same widget-registry dispatcher used by the top-level grid (recursive). This means a container can hold any widget type — including another container (subject to REQ-CONT-006 depth limit).

#### Scenario: Child widgets render via the registry dispatcher

- **GIVEN** a container with `content.placements: [{type: 'label', content: {text: 'Hi'}}, {type: 'image', content: {url: '...'}}]`
- **WHEN** the container renders
- **THEN** two child elements MUST appear inside the inner grid
- **AND** each MUST be dispatched through the shared widget registry
- **AND** the first child MUST render as a label widget; the second as an image widget

### Requirement: REQ-CONT-004 View-mode click delegation

In view mode, the container MUST be non-interactive: clicks MUST fall through to the child widget under the cursor. The container itself MUST only render its background colour and (optional) title — no own click handler MAY intercept events that would otherwise reach a child.

#### Scenario: Click on child fires child's handler, not container's

- **GIVEN** a container in view mode containing a tile widget with `linkType: 'app'`, `linkValue: '/apps/files'`
- **WHEN** the user clicks the tile
- **THEN** the click MUST navigate to `/apps/files`
- **AND** no container-level click handler MUST intercept the event

### Requirement: REQ-CONT-005 Edit-mode independence

In edit mode, the container's inner grid MUST become editable independently of the outer grid. The user MUST be able to add, remove, move, and resize child widgets WITHIN the container without disturbing siblings on the outer grid; outer-grid drag operations MUST NOT cascade into inner-grid mutations.

#### Scenario: Add a child widget inside a container

@e2e tests/e2e/container-add-child.spec.ts (add-widgets-into-a-container, launchpad#3893 and nextcloud-vue#3272/#3306).

- **GIVEN** a container in edit mode with two child widgets
- **WHEN** the user opens the container's add-widget affordance and adds a label widget
- **THEN** the inner grid MUST gain a third child placement
- **AND** the outer grid's other widgets (siblings of the container) MUST NOT change position
- **AND** the container placement's `content.placements[]` array MUST be persisted with the new entry

#### Scenario: A dashboard widget dropped onto a container stays on the dashboard

@e2e tests/e2e/container-add-child.spec.ts (launchpad#3480).

- **GIVEN** a dashboard in edit mode with a container and a tile beside it
- **WHEN** the user drags the tile by its header onto the container and lets go
- **THEN** the container's inner grid MUST NOT take the tile (a child enters a container only through its own add-widget affordance)
- **AND** the tile MUST stay drawn on the dashboard grid, and no placement MUST be lost after save and reload

#### Scenario: A child moved inside the container stays there

- **GIVEN** a container in edit mode with two child widgets and a widget beside the container
- **WHEN** the user drags the first child to another cell of the container's grid and saves
- **THEN** the child MUST be stored at its new position inside the container's `content.placements[]`, not on the dashboard grid
- **AND** the widget beside the container MUST keep its position and size
- **AND** after a reload the child MUST be drawn at its new position

#### Scenario: A child resized inside the container keeps its new size

- **GIVEN** a container in edit mode with a child widget
- **WHEN** the user drags the child's resize handle and saves
- **THEN** the stored child MUST carry the new size
- **AND** the container MUST keep its position on the dashboard grid

#### Scenario: A child removed from its menu is gone after Save

- **GIVEN** a container in edit mode with two child widgets
- **WHEN** the user removes the second child from its menu and saves
- **THEN** the container's `content.placements[]` MUST hold only the first child

### Requirement: REQ-CONT-006 Maximum nesting depth of 3

Containers MAY hold containers, but the maximum nesting depth is **3 levels**. The server MUST validate placement payloads on `POST /api/dashboards/{uuid}/widgets` and `PUT /api/dashboards/{uuid}/widgets/{id}`, rejecting any payload whose `content.placements[]` (recursively) exceeds depth 3 with HTTP 400 and envelope `{status: 'error', error: 'container_depth_exceeded', maxDepth: 3}`.

#### Scenario: Depth 3 is allowed

- **GIVEN** a payload with a container holding a container holding a container holding a label (4 layers: outer → c1 → c2 → c3 → label, but only c1, c2, c3 are containers)
- **WHEN** the payload is POSTed
- **THEN** the server MUST accept it (depth 3 == maxDepth)

#### Scenario: Depth 4 is rejected

- **GIVEN** a payload with a container holding a container holding a container holding a container holding a label (4 levels of nested containers)
- **WHEN** the payload is POSTed
- **THEN** the server MUST return HTTP 400
- **AND** the body MUST include `error: 'container_depth_exceeded'` and `maxDepth: 3`
- **AND** no rows MUST be inserted into `oc_launchpad_widget_placements`

### Requirement: REQ-CONT-007 Form fields

The container's add and edit form MUST collect four fields, all optional:

- `backgroundColor`: hex colour (NcColorPicker), default `'transparent'`
- `padding`: enum `'none' | 'small' | 'medium' | 'large'` (NcSelect), default `'medium'`
- `title`: string (NcTextField), default `''` (no title rendered when empty)
- `sortBy`: enum `'manual' | 'alphabetical' | 'most-used' | 'last-used' | 'random'` (NcSelect with an input label), default `'manual'`

Children are NOT managed via this form. They are added, removed and moved through the inner grid's own affordances when the container is in edit mode.

#### Scenario: Form has three fields

- **GIVEN** the container form is mounted
- **WHEN** rendered
- **THEN** the three communal input controls MUST be present: background colour picker, padding select and title text field
- **AND** LaunchPad's form MUST add exactly one more control, the "Sort tiles" select
- **AND** no "manage children" UI MUST be in the form

### Requirement: A container sorts its tiles when viewed (REQ-TSO-001)

In view mode a container MUST order its children by its `sortBy` setting and reflow them row by row into its inner grid, keeping each child's size. It MUST NOT write the new positions back. In edit mode it MUST show the stored positions.

#### Scenario: Alphabetical order

- **GIVEN** a container "Applicaties" on Pieter's dashboard with tiles "Zaaksysteem", "Agenda" and "Mail" placed in that order, and "Sort tiles" set to "Alphabetically"
- **WHEN** Pieter opens the Workspace page
- **THEN** he sees "Agenda", "Mail", "Zaaksysteem" from left to right

#### Scenario: Back to the author's layout

- **GIVEN** the same container sorted alphabetically
- **WHEN** the author sets "Sort tiles" to "By hand" and saves
- **THEN** the tiles show in their stored order "Zaaksysteem", "Agenda", "Mail"

### Requirement: Most used and last used read the viewer's own browser (REQ-TSO-002)

Most used and last used MUST order tiles by counts and times kept in the viewer's browser storage, which MUST NOT be sent to the server. Tiles with equal counts MUST fall back to alphabetical order. When browser storage is unavailable the container MUST show the stored order without an error.

#### Scenario: A daily app moves to the front

- **GIVEN** a container sorted "Most used" with tiles "Agenda", "Mail" and "Zaaksysteem", and Pieter has never clicked any of them
- **WHEN** he opens "Zaaksysteem" three times and reloads the Workspace page
- **THEN** "Zaaksysteem" is the first tile in the container

#### Scenario: Counts stay on the device

- **GIVEN** Pieter clicks tiles in a container sorted "Most used"
- **WHEN** the clicks are recorded
- **THEN** no request carries his per-tile counts, and the only server call per click is the existing anonymous `POST /api/tile-click/{placementId}`

### Requirement: Viewers can forget their usage (REQ-TSO-003)

A container sorted by most used or last used MUST offer "Forget my usage" in its menu, which clears the viewer's local counts for that container's tiles.

#### Scenario: Forget my usage

- **GIVEN** "Zaaksysteem" leads Pieter's "Most used" container
- **WHEN** he chooses "Forget my usage" in the container menu
- **THEN** the tiles show in alphabetical order until he clicks one again

### Requirement: Random order holds for the page load (REQ-TSO-004)

Random order MUST shuffle once per page load and keep that order until the page is reloaded.

#### Scenario: No jumping tiles

- **GIVEN** a container sorted "At random"
- **WHEN** Pieter opens the Workspace page and a widget elsewhere refreshes its data
- **THEN** the tile order in the container stays the same until he reloads

### Requirement: A well leaves out tiles the viewer may not open (REQ-CONT-008)

Inside a well (and inside a tab of the Tabs widget), an App or link tile in app mode for an app the viewer may not open
SHALL NOT render for that viewer, and the remaining tiles SHALL close up in the well's sort order. Outside a well such a
tile keeps saying the app is not available (app-tile-widget REQ-APPTILE-002).

#### Scenario: A member without Deck

- **GIVEN** a group dashboard with a well holding tiles for Files, Deck and Talk
- **AND** a member for whom Deck is not enabled
- **WHEN** the member opens the dashboard
- **THEN** the well shows Files and Talk, side by side, and nothing for Deck

@e2e exclude covered by ContainerWidget.appList.spec.js 'shows Files and Talk side by side and nothing for Deck' (vitest)

### Requirement: A well can fill itself with the viewer's apps (REQ-CONT-009)

A well SHALL accept a dynamic app list (`content.appList` with `pinned`, `exclude`, `mostUsedLimit` and `showFilter`)
(Ruben's answer of 27 Nov 2026 on item 13). With it, the well SHALL draw, for each viewer when the dashboard renders, one
App or link tile in app mode per app in that viewer's own app menu: the pinned apps first in their order and marked
pinned, then the others, without the excluded apps and without Launchpad. With `mostUsedLimit` above 0 it SHALL show
only that many apps after the pinned ones, the viewer's most used first. With `showFilter` it SHALL draw a search field
above the tiles that narrows them by name as the viewer types. Tiles placed in the well by hand SHALL follow the dynamic
ones. The list SHALL come from the page's boot data, so it SHALL NOT add a request. The well's settings SHALL offer these
four under "Apps from the app menu" (board LpConfigureWell, design-system#1214).

#### Scenario: Each viewer sees their own apps

- **GIVEN** a group dashboard with a well whose app list pins Zaaksysteem and excludes Photos
- **AND** Pieter has Zaaksysteem, Files, Photos and Talk, and Sanne has Zaaksysteem and Deck
- **WHEN** each opens the dashboard
- **THEN** Pieter's well shows Zaaksysteem (pinned), Files and Talk, and Sanne's shows Zaaksysteem (pinned) and Deck

@e2e exclude covered by src/utils/__tests__/wellAppList.spec.js 'lists each viewer their own apps around the pinned one, without the excluded' (vitest)

#### Scenario: Limit and filter

- **GIVEN** a well whose app list has `mostUsedLimit: 3` and `showFilter: true`, for a viewer with eight apps
- **WHEN** the viewer opens the dashboard and types "ag" in the well's search field
- **THEN** the well first showed three apps, and now shows only the apps whose name contains "ag"

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/ContainerWidget.appList.spec.js 'shows the limit, and the filter narrows by name across every app' (vitest)

### Requirement: REQ-CONT-010 Add widget here

In edit mode a Container SHALL offer **Add widget here**: as an empty state when it holds no widget, and as an action in its header when it does. The action SHALL open the shared Add widget picker (REQ-WDG-071) scoped to that Container, titled "Add to: <container title>" (or "Add to: Container" without a title). The chosen widget SHALL go through the same set-up flow as a widget added to the page, and SHALL be placed at the first free spot of the Container's inner grid (REQ-CONT-002) in the edit draft (REQ-EDIT-001). Nothing SHALL be stored until Save, and Cancel SHALL add nothing. Outside edit mode an empty Container SHALL show neither the empty state nor the action.

#### Scenario: Fill an empty container
- **GIVEN** Pieter edits My workspace, which has an empty Container titled "Werk"
- **WHEN** he chooses Add widget here in it and adds a Label widget
- **THEN** the Container shows the Label at column 1, row 1 of its inner grid
- **AND** no other widget on the page moves
- **AND** after Save the Container's `content.placements[]` holds the Label

#### Scenario: Cancel adds nothing
- **GIVEN** Pieter has opened Add widget here on the "Werk" Container
- **WHEN** he chooses Cancel in the picker
- **THEN** the Container is unchanged and the draft has no change

#### Scenario: No action outside edit mode
- **GIVEN** My workspace has an empty Container and is not in edit mode
- **THEN** the Container shows no Add widget here

### Requirement: REQ-CONT-011 The picker respects the nesting limit

The picker opened by Add widget here SHALL NOT offer a Container or Tabs when the holder already sits at the nesting limit of REQ-CONT-006, so a child that the server would refuse cannot be chosen. As shipped, only a container or tabs widget on the dashboard itself offers Add widget here; a container nested in another has no page handler and offers none (REQ-CONT-010), so a child is added at most one level down from the editor and a holder at the limit never opens the picker.

#### Scenario: A third-level container offers no container
- **GIVEN** a Container inside a Container inside a Container, in edit mode
- **WHEN** Pieter looks for Add widget here in the innermost one
- **THEN** the innermost container offers no Add widget here, so no Container and no Tabs can be chosen in it

@e2e exclude covered by ContainerChild.spec.js 'a container nested in a container gets no addable, so it offers no Add widget here' and ContainerWidget.addHere.spec.js 'shows nothing for a container the page cannot fill (nested in another)' (vitest)
