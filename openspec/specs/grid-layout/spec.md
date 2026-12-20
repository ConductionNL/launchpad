---
status: done
---

# Grid Layout Specification

## Purpose

The grid layout system powers the drag-and-drop dashboard experience in LaunchPad. Built on GridStack 12.x, it provides a 12-column responsive grid that reflows at four explicit viewport breakpoints (1400/1100/768/480 px → 12/8/4/1 cols) where users can position, resize, and rearrange widget placements and tiles. The grid operates in two modes: view mode (static, no interaction) and edit mode (drag-and-drop enabled). Position changes are emitted via Vue events and persisted via the API by the parent component.

## Technical Foundation

- **Library**: GridStack 12.x (range `^12.2.1`, version floor `>= 10.0.0` per REQ-GRID-013)
- **Grid columns**: 12 at viewports >= 1400 px (configurable per dashboard via `gridColumns`); reflows to 8/4/1 at narrower viewports per REQ-GRID-007
- **Cell height**: 60 px (fixed; defined as `CELL_HEIGHT` in `src/composables/useGridManager.js`, mirrored to CSS variable `--launchpad-cell-height`)
- **Margins**: 8 px on all four sides between cells (`GRID_MARGIN`)
- **Coordinate system**: 0-based (gridX: 0-11 for 12 columns, gridY: 0+)
- **Float mode**: Enabled (`float: true`) -- items do NOT auto-stack downward; they stay at their exact grid position
- **Animation**: Enabled (`animate: true`)
- **Minimum widget size**: 2 columns wide, 2 rows tall (`gs-min-w="2"`, `gs-min-h="2"`)

## Requirements

### Requirement: Grid Initialization (REQ-GRID-001)

The grid MUST initialize with the correct configuration when a dashboard is loaded.

#### Scenario: Initialize grid with default 12-column layout
- GIVEN user "alice" activates dashboard id 5 with `gridColumns: 12`
- WHEN the dashboard view loads
- THEN GridStack MUST be initialized with `column: 12`, `cellHeight: 60`, `margin: 8`, `float: true`, `animate: true`, and `columnOpts` populated from `useGridManager.getColumnOpts()`
- AND the grid MUST render all widget placements at their stored (gridX, gridY, gridWidth, gridHeight) coordinates using `gs-x`, `gs-y`, `gs-w`, `gs-h` attributes

#### Scenario: Initialize grid with custom column count
- GIVEN dashboard id 5 has `gridColumns: 6`
- WHEN the dashboard view loads
- THEN GridStack MUST be initialized with `column: 6`
- AND all widget placements MUST be constrained to the 6-column grid
- AND placements with `gridX + gridWidth > 6` MUST be automatically reflowed to fit

#### Scenario: Initialize grid with no widget placements
- GIVEN dashboard id 5 has no widget placements
- WHEN the dashboard view loads
- THEN GridStack MUST initialize an empty grid
- AND the empty grid MUST display a placeholder message or empty state (e.g., "Add widgets to get started")
- NOTE: Empty state placeholder is NOT currently implemented

#### Scenario: Grid renders placements in correct positions
- GIVEN dashboard id 5 has the following placements:
  | placement_id | widgetId       | gridX | gridY | gridWidth | gridHeight |
  |--------------|----------------|-------|-------|-----------|------------|
  | 10           | weather_status | 0     | 0     | 4         | 2          |
  | 11           | notes          | 4     | 0     | 4         | 3          |
  | 12           | calendar       | 8     | 0     | 4         | 2          |
  | 13           | (tile)         | 0     | 2     | 2         | 2          |
- WHEN the dashboard view loads
- THEN each placement MUST be rendered at its exact grid coordinates via `gs-id`, `gs-x`, `gs-y`, `gs-w`, `gs-h` attributes
- AND no placements MUST overlap
- AND the grid height MUST expand to accommodate all placements

#### Scenario: Grid initialization options match configuration
- GIVEN the DashboardGrid component receives props
- WHEN `initGrid()` is called
- THEN GridStack.init MUST be called with `disableDrag: !this.editMode` and `disableResize: !this.editMode`
- AND `removable: false` MUST prevent accidental widget removal via drag-out

### Requirement: Drag to Reposition (REQ-GRID-002)

Users MUST be able to drag widgets to new positions on the grid in edit mode.

#### Scenario: Drag a widget to a new position
- GIVEN the dashboard is in edit mode
- AND widget "weather_status" is at position (0, 0)
- WHEN the user drags it to position (4, 2)
- THEN the widget MUST snap to the grid at position (4, 2)
- AND other widgets MUST NOT overlap with the repositioned widget
- AND GridStack MUST automatically push conflicting widgets down if needed

#### Scenario: Drag is disabled in view mode
- GIVEN the dashboard is in view mode
- WHEN the user attempts to drag a widget
- THEN the widget MUST NOT move
- AND the cursor MUST NOT change to a drag cursor
- AND no drag handles MUST be visible
- NOTE: The grid uses `disableDrag: !this.editMode` on initialization and `grid.enable()`/`grid.disable()` when editMode changes via a watcher.

#### Scenario: Drag respects grid boundaries
- GIVEN a widget with gridWidth 4 at position (0, 0)
- AND the grid has 12 columns
- WHEN the user drags it to position (10, 0)
- THEN the widget MUST NOT be placed at gridX=10 (since 10 + 4 = 14 > 12)
- AND GridStack MUST constrain the placement to gridX=8 (maximum valid position for gridWidth 4)

#### Scenario: Drag pushes other widgets
- GIVEN widget A at (0, 0) size 4x2 and widget B at (0, 2) size 4x2
- WHEN the user drags widget A to (0, 2) (overlapping with B)
- THEN GridStack MUST push widget B down to (0, 4) to make room
- AND no overlap MUST occur

#### Scenario: Drag emits position update
- GIVEN the dashboard is in edit mode
- WHEN the user drags a widget to a new position
- THEN the GridStack `change` event MUST fire
- AND `handleGridChange()` MUST emit `update:placements` with all current placement positions

### Requirement: Resize by Edge Dragging (REQ-GRID-003)

Users MUST be able to resize widgets by dragging their edges or corners in edit mode.

#### Scenario: Resize a widget horizontally
- GIVEN the dashboard is in edit mode
- AND widget "notes" is at position (4, 0) with size 4x3
- WHEN the user drags the right edge to increase width by 2 columns
- THEN the widget size MUST update to 6x3
- AND the widget MUST remain at position (4, 0)
- AND neighboring widgets MUST be pushed if they conflict

#### Scenario: Resize a widget vertically
- GIVEN widget "weather_status" at position (0, 0) with size 4x2
- WHEN the user drags the bottom edge to increase height by 1
- THEN the widget size MUST update to 4x3
- AND widgets below MUST be pushed down if they conflict

#### Scenario: Resize constrained by minimum size
- GIVEN a widget with size 4x3
- WHEN the user tries to resize it smaller than 2x2
- THEN the widget MUST NOT be smaller than the minimum size (2 columns wide, 2 rows tall)
- AND GridStack MUST enforce minimum dimensions via `gs-min-w="2"` and `gs-min-h="2"` attributes

#### Scenario: Resize constrained by grid columns
- GIVEN a widget at position (8, 0) with size 4x2 on a 12-column grid
- WHEN the user tries to resize it to gridWidth 6
- THEN the widget width MUST be constrained to 4 (since 8 + 6 = 14 > 12)
- OR GridStack MUST reposition the widget to allow the resize

#### Scenario: Resize handles not visible in view mode
- GIVEN the dashboard is in view mode
- WHEN the user hovers over a widget edge
- THEN no resize handles MUST be displayed
- AND the cursor MUST NOT change to a resize cursor
- NOTE: `disableResize: !this.editMode` on initialization.

### Requirement: View Mode vs Edit Mode (REQ-GRID-004)

The grid MUST support two distinct interaction modes controlled by the `editMode` prop.

#### Scenario: Enter edit mode
- GIVEN the dashboard is in view mode
- WHEN the user clicks the "Edit" button (handled by parent component)
- THEN the grid MUST transition to edit mode via `grid.enable()`
- AND drag handles MUST become visible on all widget placements
- AND resize handles MUST become active on widget edges

#### Scenario: Exit edit mode
- GIVEN the dashboard is in edit mode
- AND the user has repositioned 2 widgets
- WHEN the user clicks the "Done" button
- THEN the grid MUST transition to view mode via `grid.disable()`
- AND all drag and resize interactions MUST be disabled
- AND the final positions MUST be persisted via the API (handled by parent component)

#### Scenario: View mode is the default
- GIVEN the user navigates to their active dashboard
- WHEN the dashboard loads
- THEN the grid MUST be in view mode by default (`editMode: false`)
- AND widgets MUST be static and non-interactive from a grid perspective

#### Scenario: View-only permission prevents edit mode
- GIVEN dashboard id 5 has `permissionLevel: "view_only"`
- WHEN the user views the dashboard
- THEN the "Edit" button MUST NOT be displayed (handled by parent component based on permissionLevel)
- AND the grid MUST always remain in view mode

#### Scenario: Edit mode watcher responds to prop changes
- GIVEN the DashboardGrid component is mounted
- WHEN the `editMode` prop changes from false to true
- THEN the watcher MUST call `grid.enable()`
- AND when it changes from true to false, the watcher MUST call `grid.disable()`

### Requirement: Position Persistence (REQ-GRID-005)

Grid position changes MUST be communicated to the parent component for API persistence.

#### Scenario: Save after grid change
- GIVEN the user drags a widget to a new position
- WHEN the GridStack `change` event fires
- THEN the DashboardGrid component MUST emit an `update:placements` event with all updated placement positions
- NOTE: Debouncing is NOT implemented in DashboardGrid. `handleGridChange` emits immediately on every GridStack change event.

#### Scenario: Multiple rapid changes
- GIVEN the user rapidly repositions 3 widgets
- WHEN each repositioning triggers a GridStack change event
- THEN each change MUST trigger an `update:placements` emit
- NOTE: Since there is no debounce, rapid changes result in multiple emit calls. The parent component is responsible for coalescing API calls.

#### Scenario: Save failure with retry
- GIVEN the user repositions a widget
- AND the API request to save positions fails
- WHEN the failure is detected
- THEN the system MUST display an error notification
- AND the system MUST retry the save automatically (up to 3 retries)
- AND a newer layout save MUST replace the pending retries of an older one

#### Scenario: Concurrent edits from multiple tabs
- GIVEN user "alice" has the same dashboard open in two browser tabs
- AND she repositions a widget in tab 1
- WHEN she repositions a different widget in tab 2
- THEN each tab MUST independently save its changes
- AND the last save MUST win (no merge conflict resolution required)

#### Scenario: Change event maps grid items to placements
- GIVEN the GridStack `change` event fires with an array of updated grid items
- WHEN `handleGridChange(items)` processes the items
- THEN each grid item's `id` MUST be matched to a placement's `id` via string comparison
- AND the placement's gridX, gridY, gridWidth, gridHeight MUST be updated from the grid item's x, y, w, h values

### Requirement: REQ-GRID-006 Widget Auto-Layout (first free spot)

When a new widget is added to a dashboard without a position of its own, the system MUST place it at the first free spot for its size, without overlapping any existing widget and without moving any existing widget. This is the same rule as Add widget's own placement (REQ-WDG-051, REQ-WDG-052), so a widget from a card, a tile from the tile form ("A link", or "An app" with several apps ticked, each tile in turn) and any other add path land alike (#3489). The algorithm MUST be:

1. **Scan for a hole**: for each row `y` from `0` up to (not including) the lowest occupied bottom edge, and in each row for each column `x` from `0` while `x + w` fits in the grid's column count (the dashboard's `gridColumns`, default 12), the first spot `(x, y, w, h)` that shares no cell with an existing placement MUST be taken.
2. **Else append**: when no hole fits, the new widget MUST be placed at `x: 0` and `y` = the lowest occupied bottom edge (the maximum of `gridY + gridHeight`).
3. **Empty dashboard**: when there are no existing placements, the new widget MUST be placed at `(x: 0, y: 0)`.

For the scan a placement missing `gridX` or `gridY` reads as `0`, missing `gridHeight` as `1` and missing `gridWidth` as the whole row. Existing widgets MUST NOT be moved — there is no push-down — and the helper's `pushed` array MUST always be empty. Default size when the caller omits `w`/`h` MUST be `w=4, h=4`. Position writes MUST trigger the persistence path of REQ-GRID-005. A position given by the caller (a drop, or Add at… in Add widget) is honoured as given (REQ-WDG-051).

`placeNewWidget(spec, placements, options?)` in `src/composables/useGridManager.js` implements this rule and is its authority in code.

#### Scenario: Beside the only existing widget

- **GIVEN** a 12-column dashboard with one widget at `(x:0, y:0, w:6, h:4)`
- **WHEN** a new 4×4 widget is added
- **THEN** it MUST be placed at `(x:6, y:0)`, the first free spot in the first row
- **AND** the existing widget MUST NOT be moved
- **AND** the returned `pushed` array MUST be empty

#### Scenario: A hole left by a removed widget is filled

- **GIVEN** a 12-column dashboard with a title at `(0,0, 12×2)`, widgets at `(0,2, 4×4)` and `(8,2, 4×4)`, and a full-width widget at `(0,6, 12×5)`
- **WHEN** two app tiles (the tile form's 4×4) are added from the tile form's "An app" in one go
- **THEN** the first MUST be placed in the hole at `(x:4, y:2)`
- **AND** the second, for which no hole is left, MUST be placed below the lowest widget at `(x:0, y:11)`

#### Scenario: Several tiles each take the next free spot

- **GIVEN** a 12-column dashboard with only a title at `(0,0, 12×2)`
- **WHEN** three app tiles (the tile form's 4×4) are added from the tile form's "An app" in one go
- **THEN** they MUST land at `(0,2)`, `(4,2)` and `(8,2)`, side by side

#### Scenario: Append below the lowest widget regardless of array order

- **GIVEN** a dashboard with full-width widgets at `(x:0, y:5, w:12, h:3)` (bottom edge `8`) and `(x:0, y:0, w:12, h:2)` (bottom edge `2`)
- **WHEN** a new 6×4 widget is added
- **THEN** it MUST be placed at `(x:0, y:8)` (below the lowest bottom edge, not below the last array entry)
- **AND** no existing widget MUST be moved

#### Scenario: First widget on an empty dashboard

- **GIVEN** a dashboard with no widgets
- **WHEN** a new 4×4 widget is added
- **THEN** it MUST be placed at `(x:0, y:0)`

#### Scenario: Existing widgets are never pushed when the top region is full

- **GIVEN** a dashboard whose `[0..12] × [0..4]` region is fully occupied
- **WHEN** a new 4×4 widget is added
- **THEN** it MUST be placed at `(x:0, y:4)`, below the occupied region
- **AND** every existing widget MUST retain its original `gridX`, `gridY`, `gridWidth`, and `gridHeight`
- **AND** the returned `pushed` array MUST be empty

#### Scenario: Default size on omitted dimensions

- **GIVEN** a caller invokes `placeNewWidget({type: 'text'})` with no `w` or `h`
- **WHEN** the placement runs
- **THEN** the placement MUST use `w=4, h=4`
- **AND** on an empty dashboard it MUST be placed at `(0, 0)`

#### Scenario: Persistence after placement

- **GIVEN** a new widget has been placed
- **WHEN** the placement completes
- **THEN** the new widget MUST be persisted via the standard placement-update API (REQ-WDG-008 batch update or per-placement PUT)
- **AND** because no existing widget is moved, only the new widget's position needs to be written

#### Scenario: Add widget to partially filled grid (incremental render)
- GIVEN the grid has widgets occupying rows 0-2 in columns 0-8
- AND columns 8-11 in row 0 are empty
- WHEN the user adds a new widget with gridWidth 4 and gridHeight 2
- THEN `syncGridItems()` MUST detect the new placement and call `grid.makeWidget()` on the next tick
- AND GridStack MUST render the widget at the position computed by `placeNewWidget` (the first free spot, here `(8, 0)`)
- NOTE: With `float: true`, auto-placement behavior may differ from non-float mode.

#### Scenario: Remove widget syncs grid
- GIVEN widget placement id 10 is removed from the placements array
- WHEN the placements watcher triggers `syncGridItems()`
- THEN `syncGridItems()` MUST find the orphaned grid node and call `grid.removeWidget()` with `removeDOM: false`
- AND the grid MUST update its layout accordingly

### Requirement: Grid Responsiveness — concrete breakpoints (REQ-GRID-007)

The GridStack instance MUST be initialised with `columnOpts.breakpoints` containing exactly three entries, each `{w: <viewportWidthPx>, c: <columnCount>}`, applied in descending viewport order:

| Viewport width >= | Column count |
|---|---|
| 1400 px | 12 |
| 1100 px | 8 |
| 768 px | 4 |

Below the smallest entry the smallest column count (4) MUST apply, so a phone keeps four columns (board LpMobile: app tiles four to a row).

`columnOpts.layout` MUST move and scale widgets proportionally when the grid widens. When it narrows to a grid wider than four columns, every widget MUST keep its share of the width by scaling its left and right edges, MUST NOT move above where it stood or above a widget that stood over it, and MUST NOT overlap a widget placed before it in reading order; a widget that would collide takes the highest free spot nearest its own column, so it stays inside its section, and app tiles flow one cell each inside the columns of their own heading (#3436). On a grid of four columns or fewer it MUST lay the widgets out in reading order instead: an app tile (one cell wide in the wider layout) belongs to the nearest section heading above it whose columns it falls in, tiles take one cell each and flow as many to a row as fit, and every other widget takes a full row.

The grid MUST also adapt to the container width while maintaining the active column count: column widths recalculate proportionally on resize, widget positions remain in their grid coordinates, and no widget content overflows its cell boundaries.

#### Scenario: 12 columns on wide desktop

- GIVEN viewport width is 1500 px
- WHEN the workspace renders
- THEN the grid MUST use 12 columns
- AND a widget originally placed at `{x: 6, w: 6}` MUST occupy the right half of the viewport

#### Scenario: Reflow at 1100 px

- GIVEN the workspace was rendered at 1500 px (12 columns) with widgets occupying the full grid width
- WHEN the viewport is resized to 1100 px (8 columns)
- THEN GridStack MUST proportionally rescale widget widths via `moveScale`
- AND a widget originally `{x: 0, w: 6}` (half) MUST become approximately `{x: 0, w: 4}` (still half, in the 8-col grid)

#### Scenario: Start page sections at 1024 px (#3436)

- GIVEN the start page seed: "At work today" over three cards `{x: 0|4|8, w: 4}`, and "News and colleagues" over two cards `{x: 0|6, w: 6}`
- WHEN the viewport is 1024 px wide (8 columns)
- THEN the three cards MUST sit side by side under "At work today" (`w` 3, 2 and 3)
- AND "News and colleagues" MUST come below them, with both its cards under it (`w` 4 each)
- AND the first-paint shell (`FirstPaintLayout`) MUST place them the same way (shared fixture `tests/fixtures/first-paint-layouts.json`)

@e2e exclude covered by src/utils/__tests__/narrowGridLayout.spec.js 'keeps every start page widget under its own heading on 8 columns (#3436)', src/utils/__tests__/narrowGridLayout.fixture.spec.js and FirstPaintLayoutTest::testTheFixtureLayouts (vitest, phpunit)

#### Scenario: App tiles four to a row on a phone

- GIVEN viewport width is 390 px
- AND the dashboard has the heading "My apps" over six one-cell app tiles, and a clock beside it
- WHEN the workspace renders
- THEN the grid MUST use 4 columns
- AND "My apps" MUST take a full row with its six tiles under it, four in the first row and two in the next
- AND the clock MUST take a full row after the tiles

#### Scenario: Below smallest breakpoint

- GIVEN viewport width is 320 px (below the 768 entry)
- WHEN the workspace renders
- THEN the grid MUST use the column count of the smallest matching breakpoint (4 columns)

#### Scenario: Grid fills container width
- GIVEN the dashboard container is 1200px wide at the 8-column breakpoint
- WHEN the grid renders
- THEN each column MUST be proportionally sized to fill the container width
- AND the grid MUST fill the full container width

#### Scenario: Minimum grid height
- GIVEN the dashboard has no widgets or very few widgets
- WHEN the grid renders
- THEN the grid container MUST maintain a minimum height of 400px (`.launchpad-grid { min-height: 400px }`)

### Requirement: Grid Accessibility (REQ-GRID-008)

The grid MUST support keyboard navigation and screen reader compatibility.

#### Scenario: Keyboard navigation between widgets
- GIVEN the dashboard is in view mode
- WHEN the user presses Tab
- THEN focus MUST move sequentially through widget placements
- AND each focused widget MUST have a visible focus indicator
- NOTE: Keyboard navigation is NOT currently implemented.
@e2e exclude never built: view-mode Tab stops are deliberately omitted, CnDashboardGrid sets `tabindex` only while `keyboardActive` (keyboardRepositioning && editable && !reflowed, @conduction/nextcloud-vue 2.203.0 CnDashboardGrid.vue `itemTabindex`); edit-mode Tab order and focus ring are cited under grid-item-is-keyboard-focusable (tests/e2e/grid-layout-keyboard.spec.ts)

#### Scenario: Keyboard widget movement in edit mode
- GIVEN the dashboard is in edit mode
- AND a widget has keyboard focus
- WHEN the user presses Arrow keys while holding a modifier key (e.g., Ctrl+Arrow)
- THEN the widget MUST move one grid cell in the arrow direction
- NOTE: Keyboard movement is NOT currently implemented.
@e2e exclude never built: Ctrl+Arrow is not a binding, CnDashboardGrid's item keydown returns early on any Alt/Ctrl/Meta modifier (@conduction/nextcloud-vue 2.203.0 CnDashboardGrid.vue); keyboard movement shipped instead as REQ-GRID-KBD-002 (plain arrows, Shift+arrows), cited under nudging-position-with-arrow-keys and resizing-with-shiftarrow-keys

#### Scenario: Screen reader announces widget positions
- GIVEN a screen reader is active
- WHEN a widget receives focus
- THEN the screen reader MUST announce: the widget title, its grid position, and its size
- NOTE: ARIA attributes for grid positions are NOT currently implemented.

### Requirement: Tile vs Widget Rendering (REQ-GRID-009)

The grid MUST distinguish between tile placements and widget placements for rendering.

#### Scenario: Tile placement renders TileWidget
- GIVEN a placement with `tileType: "custom"` and inline tile data (tileTitle, tileIcon, etc.)
- WHEN the grid renders
- THEN the placement MUST be rendered using the `TileWidget` component (not `WidgetWrapper`)
- AND `isTilePlacement()` check uses `placement.tileType === 'custom'`
- AND `getTileData()` extracts inline tile data from placement fields into a tile object

#### Scenario: Regular widget placement renders WidgetWrapper
- GIVEN a placement with `tileType: null` and `widgetId: "weather_status"`
- WHEN the grid renders
- THEN the placement MUST be rendered using the `WidgetWrapper` component
- AND the widget data MUST be resolved via `getWidget(placement.widgetId)` from the available widgets array

#### Scenario: TileWidget receives edit mode prop
- GIVEN a tile placement on a dashboard in edit mode
- WHEN the tile is rendered
- THEN `TileWidget` MUST receive `editMode: true`
- AND an edit button MUST be visible on the tile
- AND clicking the edit button MUST emit `tile-edit` via the grid component

#### Scenario: WidgetWrapper receives placement and widget data
- GIVEN a widget placement with `widgetId: "recommendations"`
- AND the available widgets array contains a widget with `id: "recommendations"`
- WHEN the grid renders
- THEN `WidgetWrapper` MUST receive both the `placement` object and the resolved `widget` object
- AND if no matching widget is found, `widget` MUST be null (graceful degradation)

### Requirement: Grid Styling (REQ-GRID-010)

The grid MUST apply consistent visual styling to all grid items.

#### Scenario: Grid item content styling
- GIVEN a grid item is rendered
- WHEN the item is displayed
- THEN `.grid-stack-item-content` MUST have: background blur via `backdrop-filter`, large border radius via `--border-radius-large`, and `overflow: hidden`
@e2e exclude pixel-level CSS (backdrop-filter, border-radius) — visual styling, no unit test pins it; the scoped rule is in src/views/Views.vue `.launchpad-container :deep(.grid-stack-item-content)`

#### Scenario: Placeholder styling during drag
- GIVEN the user is dragging a widget in edit mode
- WHEN a placeholder appears showing the drop target
- THEN `.grid-stack-placeholder > .placeholder-content` MUST have: a primary element light background and a 2px dashed border in primary color with large border radius
@e2e exclude pixel-level CSS of GridStack's drag placeholder — visual styling only; no unit test pins it

### Requirement: Grid Synchronization (REQ-GRID-011)

The grid MUST stay synchronized with the placements prop when items are added or removed externally.

#### Scenario: New placement added to props
- GIVEN the placements array receives a new placement via the parent component
- WHEN the `placements` watcher triggers `syncGridItems()`
- THEN the new placement MUST be added to the grid via `grid.makeWidget()` on `$nextTick()`

#### Scenario: Placement removed from props
- GIVEN a placement is removed from the placements array
- WHEN the `placements` watcher triggers `syncGridItems()`
- THEN the orphaned grid node MUST be detected by comparing placement IDs
- AND the element MUST be removed via `grid.removeWidget(el, false)`

#### Scenario: Grid destruction on component unmount
- GIVEN the DashboardGrid component is about to be destroyed
- WHEN `beforeDestroy` lifecycle hook fires
- THEN `grid.destroy(false)` MUST be called (false = do not remove DOM elements)
@e2e exclude component lifecycle internal to nextcloud-vue CnDashboardGrid (unmount calls grid.destroy(false)); nothing to observe in the browser and no LaunchPad test pins it

### Requirement: Cell geometry constants (REQ-GRID-012)

The grid MUST be initialised with `cellHeight: 68` (px) and `margin: 8` (px), so a card of `h` rows is `68h - 16` px tall and two cards sit 16 px apart: the 52 px rows and 16 px gap the boards draw (LpToday, LpKiosk, the LpDemo boards). These constants MUST live in a single shared module exported from the grid composable, not duplicated in component templates. The first paint, the drop outline and the first-viewport check MUST use the same row. The kiosk screen grid MUST draw 52 px rows with a 16 px gap, and the share and embed grids MUST give every row at least 52 px with a 16 px gap.

#### Scenario: Cell height read from constant

- GIVEN the grid composable defines `CELL_HEIGHT = 68`
- WHEN any other module needs the cell height (e.g. for collision math or CSS calc)
- THEN it MUST import the constant
- AND grep for hardcoded `68` in grid contexts MUST return only the composable definition
@e2e exclude source-code import/grep assertion; pinned by src/composables/__tests__/useGridManager.spec.js ("CELL_HEIGHT is 68 px")

#### Scenario: 12-col, 68px, 8px margin renders predictable height

- GIVEN a widget with `gridHeight: 4` is placed
- WHEN it renders at the 12-column breakpoint
- THEN its grid item MUST be `4 * 68 = 272 px` tall (GridStack sizes an item `gridHeight * cellHeight`)
- AND its content MUST be inset by the 8 px margin on each side, so the card is 256 px and the gap between two stacked widgets is 16 px

#### Scenario: The kiosk screen draws the board's rows

- GIVEN a kiosk link to a dashboard with a widget of `gridHeight: 2`
- WHEN the screen renders
- THEN the widget's cell MUST be 120 px tall (two 52 px rows and one 16 px gap)

@e2e exclude CSS geometry of PublicDashboardGrid; pinned by src/components/__tests__/PublicDashboardGrid.pitch.spec.js

### Requirement: GridStack version pin (REQ-GRID-013)

The system MUST pin `gridstack` to a major version that supports `columnOpts.breakpoints` and the `moveScale` layout (currently v10 or later, target v12+). Bumping the major version MUST be a deliberate change with a regression-test pass on this capability.
@e2e exclude GridStack version pin is a lockfile assertion — CLI/grep only, no browser observable

#### Scenario: Lockfile version

- GIVEN a developer inspects `package-lock.json`
- WHEN reading the resolved `gridstack` entry
- THEN the resolved version MUST be `>= 10.0.0`
- AND `package.json` MUST declare a constrained range like `"gridstack": "^12.2.1"` (or whichever major is current at apply time)

### Requirement: Placement helper is the single placement authority (REQ-GRID-014)

All "add widget" code paths (toolbar dropdown, keyboard shortcut, drag-from-picker) MUST go through a single `placeNewWidget(spec)` helper exported from the grid composable. Inline calls to `grid.addWidget` outside this helper are forbidden.
@e2e exclude source-code structure (which module calls grid.addWidget / placeNewWidget), not browser behaviour; pinned by the grep guard in src/composables/__tests__/useGridManager.spec.js and by src/stores/__tests__/dashboard.golden.spec.js; the placement outcome is cited under REQ-GRID-006

#### Scenario: Single source of truth

- **GIVEN** the codebase under `src/`
- **WHEN** `grep -r 'grid.addWidget' src/` is run
- **THEN** matches MUST occur only inside `useGridManager.js` (or its test file)
- **AND** component templates MUST NOT call GridStack APIs directly

#### Scenario: Add-widget submit handler routes through the helper

- **GIVEN** a user clicks the "Add widget" button in `AddWidgetModal.vue`
- **WHEN** the submit handler runs
- **THEN** it MUST call `placeNewWidget(spec)` exported from `useGridManager.js`
- **AND** MUST NOT call `grid.addWidget(...)` directly

### Requirement: REQ-GRID-KBD-001 Grid items expose an accessible role and name

Every rendered grid item MUST carry `role="group"`, a computed
`aria-label` describing the widget (e.g. "Widget: {title}"), and
`tabindex="0"` so it is reachable via sequential keyboard navigation
(`Tab`/`Shift+Tab`) and announced by assistive technology as a distinct,
named unit.

#### Scenario: Grid item is keyboard-focusable

- **GIVEN** a dashboard with 3 widget placements in edit mode
- **WHEN** a keyboard user presses `Tab` repeatedly from the canvas
- **THEN** focus MUST land on each grid item in turn
- **AND** each focused item MUST have a visible focus indicator

#### Scenario: Screen reader announces the widget

- **GIVEN** a grid item wrapping a widget titled "Team Announcements"
- **WHEN** a screen reader user focuses the item
- **THEN** it MUST announce a group with the accessible name "Widget:
  Team Announcements" (or the tile-equivalent label for tile placements)

### Requirement: REQ-GRID-KBD-002 Keyboard-operable move and resize

Any user MUST be able to reposition or resize a focused widget placement
using only the keyboard, producing the same `gridX`/`gridY`/`gridWidth`/
`gridHeight` outcome a mouse drag would produce, including respecting the
existing minimum size (`gs-min-w`/`gs-min-h` = 2) and existing collision/
push behaviour.

#### Scenario: Opening the move panel via keyboard

- **GIVEN** a grid item has keyboard focus
- **WHEN** the user presses `Enter` or `Space`
- **THEN** the same panel/menu reachable via right-click MUST open
- **AND** a "Move" action MUST be present in that panel/menu

#### Scenario: Nudging position with arrow keys

- **GIVEN** the move panel is open for a widget at `gridX=2, gridY=3`
- **WHEN** the user presses `ArrowRight`
- **THEN** the pending position MUST become `gridX=3, gridY=3`
- **AND** the change MUST NOT be persisted until the user confirms

#### Scenario: Resizing with Shift+arrow keys

- **GIVEN** the move panel is open for a widget at `gridWidth=3,
  gridHeight=2`
- **WHEN** the user presses `Shift+ArrowRight`
- **THEN** the pending size MUST become `gridWidth=4, gridHeight=2`
- **AND** the size MUST NOT shrink below the existing 2-cell minimum in
  either dimension

#### Scenario: Confirming and cancelling

- **GIVEN** the move panel is open with a pending position/size change
- **WHEN** the user presses `Enter`
- **THEN** the placement MUST be updated via the same persistence path
  drag-and-drop already uses
- **WHEN** instead the user presses `Escape`
- **THEN** no change MUST be persisted and the panel MUST close

#### Scenario: Collisions are resolved the same way as drag

- **GIVEN** a keyboard-driven move would overlap an existing placement
- **WHEN** the user confirms the move
- **THEN** the system MUST apply the same collision/push resolution
  `placeNewWidget()` already applies for drag-and-drop moves — no widget
  MUST silently overlap another after confirmation

#### Scenario: The placement key stays stable for the placement's lifetime

- **GIVEN** a widget placement is updated (a keyboard move, a resize or a style change)
- **WHEN** the grid re-renders
- **THEN** the placement's render key MUST stay its id, so the grid item's DOM node is kept and keyboard focus stays on the item
- **AND** the key MUST NOT include `updatedAt` or a `styleConfig` hash, because a key that changes on every save recreates the node and throws focus back to the document (WCAG 2.1 SC 2.1.1)
@e2e exclude Vue render key, not observable in the browser; pinned by src/views/__tests__/ViewsPlacementActions.spec.js "keys a placement by its id as text" (src/views/Views.vue placementItemKey); the focus that survives a move is cited under nudging-position-with-arrow-keys

### Requirement: Cards that keep their content's height pack upward
In view mode, a dashboard with a placement that sets `content.sizeToContent: true` MUST pack its cards upward, so the
cards under a card that is shorter than its authored rows move up to it. A dashboard without such a placement, and any
dashboard in edit mode, MUST keep its cards on their rows as before.

#### Scenario: the KCC page's second row closes up
- GIVEN a dashboard whose first-row cards set `sizeToContent` and are shorter than their six authored rows
- WHEN it shows in view mode
- THEN the second row of cards starts one grid gap under the tallest first-row card

#### Scenario: a dashboard without size-to-content cards
- GIVEN a dashboard where no placement sets `sizeToContent`
- WHEN it shows
- THEN every card stays on its authored row

### Requirement: A layout the grid reports outside edit mode is not saved
Launchpad MUST NOT save a layout the grid reports while the dashboard is not in edit mode, and MUST NOT show a
save error for it. In edit mode a reported layout MUST be handled as before.

#### Scenario: a viewer opens a page with cards sized to their content
- GIVEN a group dashboard the user may only view, with cards that keep their content's height
- WHEN the page loads and the grid reports the measured layout
- THEN no layout is sent to the server
- AND no "The layout could not be saved." message shows

@e2e exclude covered by src/views/__tests__/Views.viewModeLayout.methods.spec.js "listens to nothing the read view's grid reports, so nothing is saved" (vitest)

#### Scenario: a user moves a card while editing
- GIVEN the dashboard in edit mode
- WHEN the grid reports the moved layout
- THEN it is handled as before

@e2e exclude covered by src/views/__tests__/Views.viewModeLayout.methods.spec.js 'hands what the grid reports in edit mode to the page editor, as before' (vitest)

## Non-Functional Requirements

- **Performance**: Grid initialization MUST complete within 500ms for dashboards with up to 30 widget placements. Drag and resize interactions MUST maintain 60fps with no visible lag.
- **Library version**: GridStack `^12.2.1` MUST be used. The version floor is `>= 10.0.0` (REQ-GRID-013); future major bumps require spec review for breaking changes.
- **Browser support**: The grid MUST function in all browsers supported by Nextcloud (Chrome, Firefox, Safari, Edge -- latest 2 versions).
- **Debouncing**: Debouncing is NOT currently implemented in DashboardGrid. The `handleGridChange` method emits immediately on every change event. Debouncing SHOULD be added.
- **Accessibility**: Grid interactions MUST provide keyboard alternatives for all mouse-based operations. WCAG AA compliance is required.

### Current Implementation Status

**Fully implemented:**
- REQ-GRID-001 (Grid Initialization): `DashboardGrid.vue` initializes GridStack with all specified options.
- REQ-GRID-002 (Drag to Reposition): Drag enabled/disabled via `grid.enable()`/`grid.disable()` in editMode watcher.
- REQ-GRID-003 (Resize by Edge Dragging): Resize controlled via `disableResize: !this.editMode`. Min sizes via `gs-min-w="2"`, `gs-min-h="2"`.
- REQ-GRID-004 (View Mode vs Edit Mode): `editMode` prop controls grid state.
- REQ-GRID-005 (Position Persistence): `handleGridChange()` emits `update:placements` on every change event.
- REQ-GRID-006 (Widget Auto-Layout — collision placement algorithm): `placeNewWidget()` in `src/composables/useGridManager.js` appends the new widget at the bottom: `x = 0`, `y = max(gridY + gridHeight)` over the existing placements, `(0, 0)` on an empty dashboard, and no existing widget moves (`pushed` is always empty); `syncGridItems()` then renders the new placement via `grid.makeWidget()`.
- REQ-GRID-009 (Tile vs Widget Rendering): `isTilePlacement()`, `getTileData()` handle rendering distinction.
- REQ-GRID-010 (Grid Styling): CSS applied via scoped styles with deep selectors.
- REQ-GRID-011 (Grid Synchronization): `placements` watcher triggers `syncGridItems()`.

**Not yet implemented:**
- REQ-GRID-005 save failure/retry: No retry logic in frontend.
- REQ-GRID-005 debouncing: No debounce on handleGridChange.
- REQ-GRID-008 (Grid Accessibility): view-mode Tab stops, Ctrl+Arrow movement and announced grid positions. Edit-mode focus, a role and name per item and keyboard move and resize shipped as REQ-GRID-KBD-001 and REQ-GRID-KBD-002 (change keyboard-accessible-widget-repositioning, archived 2026-10-07).
- REQ-GRID-001 empty state: No empty state placeholder.

**Recently implemented:**
- REQ-GRID-007 (Grid Responsiveness): four explicit `columnOpts.breakpoints` entries (1400/1100/768/480 → 12/8/4/1) with `moveScale` reflow. Constants exported from `src/composables/useGridManager.js` and consumed by `DashboardGrid.vue`. Mirrored to CSS via the `--launchpad-cell-height` custom property.
- REQ-GRID-012 (Cell geometry constants): `CELL_HEIGHT = 60`, `GRID_MARGIN = 8` shared from the composable.
- REQ-GRID-013 (GridStack version pin): `package.json` declares `"gridstack": "^12.2.1"` (resolves to 12.6.0); floor `>= 10.0.0`.
- REQ-GRID-014 (Single placement authority): `placeNewWidget(spec, placements, options)` exported from `src/composables/useGridManager.js`. The dashboard store's `addWidgetToDashboard` and `addTileToDashboard` actions both delegate to it; push-down side effects flow through `applyPushedPlacements` → `updatePlacements`. Architectural enforcement: a Vitest grep guard in `__tests__/useGridManager.spec.js` asserts no other `.js`/`.vue` file under `src/` references `grid.addWidget(`.

### Standards & References
- GridStack 12.x: https://gridstackjs.com/
- WAI-ARIA Grid pattern: https://www.w3.org/WAI/ARIA/apg/patterns/grid/
- WCAG 2.1 AA: Focus indicators, keyboard operability, screen reader compatibility
- Nextcloud Vue components: `NcButton` used in parent components for edit/done toggle

### Requirement: A card can start below every card of the rows above it
A placement whose `content.clear` is true SHALL, in view mode, start below the lowest card that starts on an earlier layout row, in any column. In edit mode the placement SHALL keep its authored row. A placement without the key SHALL be laid out as before.

#### Scenario: a second row starts level
- GIVEN a dashboard whose cards keep their content's height, with three cards on row 2 and three cards on row 8 that set `content.clear: true`
- WHEN the dashboard is shown in view mode
- THEN each card of row 8 starts below the tallest card of row 2, all three at the same top

#### Scenario: edit mode keeps the authored rows
- GIVEN the same dashboard
- WHEN it is in edit mode
- THEN the grid receives the placements unchanged, without `clear`

@e2e exclude covered by src/views/__tests__/ViewsFillHeight.spec.js 'hands the placements over unchanged while editing' and 'marks a card that clears the rows above it, outside edit mode only' (vitest)

#### Scenario: other dashboards are unchanged
- GIVEN a dashboard with no placement that sets `content.clear`
- WHEN it is shown
- THEN its layout is the same as before this change
