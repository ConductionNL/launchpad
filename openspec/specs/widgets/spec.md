---
status: done
retrofit_extensions:
  - REQ-WDG-024
  - REQ-WDG-025
  - REQ-WDG-026
---

# Widgets Specification

## Purpose

Widgets are the primary content blocks on LaunchPad dashboards. LaunchPad integrates with the Nextcloud Dashboard Widget API (v1 and v2) via `OCP\Dashboard\IManager::getWidgets()` to discover all registered dashboard widgets across installed Nextcloud apps. Users can add these discovered widgets to their dashboards as "placements" -- records that track the widget's position on the grid, display configuration, and custom styling. Widget placements bridge the Nextcloud widget ecosystem with the LaunchPad grid layout system.

## Data Model

### Widget Discovery
Widgets are discovered at runtime from Nextcloud's `IManager::getWidgets()`. Each widget provides:
- **id**: Widget identifier (e.g., `weather_status`, `recommendations`)
- **title**: Display name
- **icon_url**: Widget icon
- **url**: Optional widget URL
- **v2 support**: Whether it supports the v2 API with item loading

### Widget Placements (oc_launchpad_widget_placements)
- **id**: Auto-increment integer primary key (BIGINT)
- **dashboardId**: Foreign key to oc_launchpad_dashboards (BIGINT)
- **widgetId**: Reference to the Nextcloud widget id (STRING, NOT NULL; for tiles set to `'tile-' + uniqid()`)
- **gridX**: Grid column position, 0-based (INTEGER, default 0)
- **gridY**: Grid row position, 0-based (INTEGER, default 0)
- **gridWidth**: Number of grid columns the widget spans (INTEGER, default 4)
- **gridHeight**: Number of grid rows the widget spans (INTEGER, default 4)
- **customTitle**: Optional override for the widget's default title (STRING, nullable)
- **customIcon**: Optional custom icon override (TEXT, nullable)
- **showTitle**: SMALLINT (0/1), whether to display the title bar (default 1)
- **isVisible**: SMALLINT (0/1), whether the widget is visible (default 1). Conditional visibility is handled by evaluating ConditionalRule records at render time.
- **styleConfig**: JSON blob for custom styling (TEXT, nullable)
- **sortOrder**: Integer for ordering within the dashboard (default 0)
- **isCompulsory**: SMALLINT (0/1), whether the widget can be removed (default 0, set by admin templates)
- **tileType**: Nullable STRING -- set to `'custom'` for tile placements, null for regular widgets
- **tileTitle**, **tileIcon**, **tileIconType**, **tileBackgroundColor**, **tileTextColor**, **tileLinkType**, **tileLinkValue**: Tile-specific fields stored directly on the placement (nullable STRING)
- **createdAt**: Timestamp string (DATETIME)
- **updatedAt**: Timestamp string (DATETIME)

## Requirements

### Requirement: Discover Available Widgets (REQ-WDG-001)

The system MUST provide an API to list all Nextcloud dashboard widgets available for placement.

#### Scenario: List all available widgets
- GIVEN Nextcloud has the following dashboard widgets registered: weather_status, recommendations, user_status, notes
- WHEN the user sends GET /api/widgets
- THEN the system MUST return HTTP 200 with an array of all 4 widgets
- AND each widget object MUST include at minimum: id, title, iconUrl
- AND the list MUST include widgets from all installed and enabled Nextcloud apps

#### Scenario: Widget list includes v1 and v2 widgets
- GIVEN widget "weather_status" implements `IAPIWidgetV2` and "notes" implements only `IAPIWidget`
- WHEN the user sends GET /api/widgets
- THEN both widgets MUST appear in the response
- AND each widget SHOULD indicate its API version capability

#### Scenario: Widget list updates when apps are installed
- GIVEN the "calendar" app is installed and registers a dashboard widget
- WHEN the user sends GET /api/widgets
- THEN the "calendar" widget MUST appear in the response
- AND previously listed widgets MUST still be present

#### Scenario: Widget formatting via WidgetFormatter
- GIVEN a raw widget object from `IManager::getWidgets()`
- WHEN `WidgetFormatter::format()` processes it
- THEN the output MUST include standardized fields for the frontend
- AND widgets MUST be sorted by their order property

### Requirement: Fetch Widget Items (REQ-WDG-002)

The system MUST provide an API to fetch the content items for widgets that support item loading via the Nextcloud Widget API.

#### Scenario: Fetch items for a v2 widget
- GIVEN widget "recommendations" supports `IAPIWidgetV2` item loading
- WHEN the user sends GET /api/widgets/items with widget IDs
- THEN the system MUST return the items for each requested widget via `WidgetItemLoader::loadItems()`
- AND items MUST be structured according to Nextcloud's widget item format (title, subtitle, link, iconUrl)

#### Scenario: Fetch items for a v1 widget
- GIVEN widget "notes" only supports `IAPIWidget` (v1)
- WHEN the user sends GET /api/widgets/items requesting "notes"
- THEN the system MUST return items using the v1 callback mechanism
- OR indicate that this widget does not support item loading

#### Scenario: Fetch items for unknown widget
- GIVEN widget ID "nonexistent_widget" is not registered
- WHEN the user sends GET /api/widgets/items with that widget ID
- THEN the system MUST return an empty result or skip that widget
- AND the response MUST NOT cause an error for other valid widget IDs in the same request

#### Scenario: Widget items endpoint requires no CSRF
- GIVEN a dashboard rendering request
- WHEN widget items are fetched
- THEN the endpoint MUST have `#[NoCSRFRequired]` to support async loading from the frontend
@e2e exclude a route attribute, not a browser action; pinned by tests/Unit/Controller/WidgetApiControllerItemsAttributesTest.php::testTheItemsEndpointSkipsTheCsrfCheckAndIsOpenToEveryUser (phpunit)

### Requirement: Add Widget to Dashboard (REQ-WDG-003)

Users MUST be able to place a discovered widget onto their dashboard with grid coordinates.

#### Scenario: Add a widget to a dashboard
- GIVEN user "alice" has dashboard id 5 with gridColumns 12
- WHEN she sends POST /api/dashboard/5/widgets with body:
  ```json
  {"widgetId": "weather_status", "gridX": 0, "gridY": 0, "gridWidth": 4, "gridHeight": 4}
  ```
- THEN the system MUST create a widget placement with the specified coordinates
- AND `customTitle` MUST default to null (use widget's own title)
- AND `showTitle` MUST default to 1 (true)
- AND `isVisible` MUST default to 1 (true)
- AND `isCompulsory` MUST default to 0 (false)
- AND `sortOrder` MUST default to 0
- AND the response MUST return HTTP 201 with the full placement object
- NOTE: Default `gridWidth` and `gridHeight` are both 4 in the code

#### Scenario: Add a widget with custom title and styling
- GIVEN user "alice" has dashboard id 5
- WHEN she wants to add a widget with a custom title and style
- THEN she MUST first add the widget via POST /api/dashboard/5/widgets (with position only)
- AND then send PUT /api/widgets/{placementId} with `customTitle` and `styleConfig`
- NOTE: The `addWidget` controller method only accepts `widgetId`, `gridX`, `gridY`, `gridWidth`, `gridHeight`. Custom title and style config require a subsequent PUT call.

#### Scenario: Add widget to another user's dashboard
- GIVEN user "alice" has dashboard id 5
- WHEN user "bob" sends POST /api/dashboard/5/widgets
- THEN the system MUST return HTTP 403 (via `canAddWidget()` ownership check)

#### Scenario: Add widget with invalid coordinates
- GIVEN dashboard id 5 has gridColumns 12
- WHEN the user sends POST /api/dashboard/5/widgets with `gridX: 10, gridWidth: 4` (exceeds column count)
- THEN the system SHOULD return HTTP 400 with a validation error
- NOTE: Grid bounds validation is NOT currently implemented in the backend. GridStack on the frontend handles constraint enforcement.
@e2e exclude never built: no bounds check exists, WidgetApiController::addWidget passes the coordinates to PlacementService::addWidget, whose freeSpot() moves a placement that does not fit instead of refusing it (lib/Service/PlacementService.php); placement on a free spot is cited under add-a-widget-to-a-dashboard

#### Scenario: Add widget with non-existent widgetId
- GIVEN widget "fake_widget" is not registered in Nextcloud
- WHEN the user sends POST /api/dashboard/5/widgets with `widgetId: "fake_widget"`
- THEN the system MUST accept the request (for forward compatibility if apps are temporarily disabled)
- NOTE: Widget ID validation against registered widgets is NOT currently implemented.

### Requirement: Update Widget Placement (REQ-WDG-004)

Users MUST be able to update a widget placement's position, size, title, visibility, and styling via `PlacementUpdater`.

#### Scenario: Update widget position and size
- GIVEN widget placement id 10 on alice's dashboard at position (0, 0) with size 4x4
- WHEN she sends PUT /api/widgets/10 with body `{"gridX": 4, "gridY": 2, "gridWidth": 6, "gridHeight": 3}`
- THEN the system MUST update the placement coordinates and size via `PlacementUpdater::applyGridUpdates()`
- AND return HTTP 200 with the updated placement object

#### Scenario: Update custom title
- GIVEN widget placement id 10 with customTitle null
- WHEN the user sends PUT /api/widgets/10 with body `{"customTitle": "Weather Today"}`
- THEN the system MUST update the customTitle via `PlacementUpdater::applyDisplayUpdates()`
- AND the widget MUST display "Weather Today" instead of the default widget title

#### Scenario: Toggle title visibility
- GIVEN widget placement id 10 with showTitle 1 (true)
- WHEN the user sends PUT /api/widgets/10 with body `{"showTitle": 0}`
- THEN the system MUST update showTitle to 0 (false)
- AND the widget MUST render without a title bar (controlled by `showHeader` computed property in `WidgetWrapper.vue`)

#### Scenario: Update style configuration
- GIVEN widget placement id 10 with empty styleConfig
- WHEN the user sends PUT /api/widgets/10 with body:
  ```json
  {"styleConfig": {"backgroundColor": "#ffffff", "borderRadius": "12", "borderStyle": "solid", "borderColor": "#cccccc", "borderWidth": 1}}
  ```
- THEN the system MUST replace the entire styleConfig with the new JSON (full replacement, not merge)

#### Scenario: Update placement on another user's dashboard
- GIVEN widget placement id 10 belongs to alice's dashboard
- WHEN user "bob" sends PUT /api/widgets/10
- THEN the system MUST return HTTP 403 (via `canStyleWidget()` ownership check)

#### Scenario: Update tile-specific fields
- GIVEN widget placement id 10 is a tile placement (`tileType: "custom"`)
- WHEN the user sends PUT /api/widgets/10 with tile fields (tileTitle, tileIcon, etc.)
- THEN `TileUpdater::applyTileUpdates()` MUST update the tile-specific fields
- AND both grid and tile updates can be applied in a single request

### Requirement: Remove Widget from Dashboard (REQ-WDG-005)

Users MUST be able to remove widget placements from their dashboards, subject to permission level and compulsory widget checks.

#### Scenario: Remove a widget placement
- GIVEN widget placement id 10 on alice's dashboard
- WHEN she sends DELETE /api/widgets/10
- THEN the system MUST delete the placement record via `PlacementService::removePlacement()`
- AND the response MUST return HTTP 200

#### Scenario: Remove a compulsory widget with full permission
- GIVEN widget placement id 10 with `isCompulsory: 1` on a dashboard with `permissionLevel: full`
- WHEN the user sends DELETE /api/widgets/10
- THEN the system MUST allow the deletion
- AND `canRemoveWidget()` MUST return true for full permission regardless of compulsory status
@e2e exclude a permission rule on a seeded placement, no browser step; pinned by tests/Unit/Service/PermissionServiceLevelsTest.php::testFullAllowsRemovingACompulsoryWidget (phpunit), which asserts canRemoveWidget is true at full permission for a compulsory placement

#### Scenario: Remove a compulsory widget without full permission
- GIVEN widget placement id 10 with `isCompulsory: 1` on a dashboard with `permissionLevel: add_only`
- WHEN the user sends DELETE /api/widgets/10
- THEN the system MUST return HTTP 403 with a message indicating compulsory widgets cannot be removed
- AND `canRemoveWidget()` MUST check `placement.getIsCompulsory()` for add_only
@e2e exclude a permission rule on a seeded placement, no browser step; pinned by tests/Unit/Service/PermissionServiceLevelsTest.php::testAddOnlyAllowsEverythingButRemovingACompulsoryWidget (phpunit) for canRemoveWidget at add_only, and by tests/Unit/Controller/WidgetApiControllerGuardGoldenTest.php::testGuardOutcomes, which pins the 403 the removal route answers when canRemoveWidget refuses

#### Scenario: Remove another user's widget placement
- GIVEN widget placement id 10 belongs to alice's dashboard
- WHEN user "bob" sends DELETE /api/widgets/10
- THEN the system MUST return HTTP 403

#### Scenario: Remove widget cascade deletes conditional rules
- GIVEN widget placement id 10 has 3 conditional rules
- WHEN the placement is deleted
- THEN all 3 conditional rules MUST also be deleted
- NOTE: `PlacementService::removePlacement()` does NOT explicitly cascade-delete conditional rules. This depends on database-level cascade constraints.

### Requirement: Widget Placement Visibility (REQ-WDG-006)

The system MUST support widget placement visibility via an `isVisible` SMALLINT (0/1) flag plus optional ConditionalRule records to control rendering.

#### Scenario: Visible widget always renders
- GIVEN widget placement id 10 with `isVisible: 1` and no conditional rules
- WHEN the dashboard is rendered
- THEN the widget MUST always be displayed

#### Scenario: Hidden widget never renders
- GIVEN widget placement id 10 with `isVisible: 0`
- WHEN the dashboard is rendered
- THEN the widget MUST NOT be displayed
- AND the grid cell MUST remain empty (no placeholder)

#### Scenario: Conditional widget evaluated at render time
- GIVEN widget placement id 10 with `isVisible: 1` and associated conditional rules exist
- WHEN the dashboard is rendered
- THEN `ConditionalService::isWidgetVisible()` MUST evaluate all conditional rules for this placement
- AND the widget MUST be displayed only if rules evaluate to show

#### Scenario: Visibility toggle via API
- GIVEN widget placement id 10 with `isVisible: 1`
- WHEN the user sends PUT /api/widgets/10 with body `{"isVisible": 0}`
- THEN the system MUST update `isVisible` to 0
- AND the widget MUST be hidden on next render regardless of conditional rules

### Requirement: Widget Sort Order (REQ-WDG-007)

Widget placements MUST maintain a sort order for consistent rendering and tab navigation.

#### Scenario: Auto-assign sort order on creation
- GIVEN dashboard id 5 has 3 existing placements with sortOrder 1, 2, 3
- WHEN a new widget is added to the dashboard
- THEN the new placement receives `sortOrder: 0` (default)
- NOTE: Auto-incrementing sort order is NOT currently implemented.

#### Scenario: Reorder widgets
- GIVEN dashboard id 5 has placements with sortOrder 1 (weather), 2 (notes), 3 (calendar)
- WHEN the user rearranges them so calendar is first
- THEN sortOrder MUST be updated to: calendar (1), weather (2), notes (3)
@e2e exclude never built: no write path renumbers a placement's sort_order on a rearrange, the batch save (WidgetPlacementMapper::updatePosition) writes only grid_x, grid_y, grid_width and grid_height, `sortOrder` is not an accepted PUT field (RequestDataExtractor) and the grid orders by position; sort_order is set only when a placement is created or copied (PlacementPayloadHydrator, WidgetPlacementMapper clone)

#### Scenario: Sort order used for tab navigation
- GIVEN a dashboard with multiple placements ordered by sortOrder
- WHEN the user presses Tab in view mode
- THEN focus MUST move through widgets in sortOrder sequence
@e2e exclude no write path sets a placement's sortOrder (not a PUT field in lib/Controller/RequestDataExtractor.php, not written by WidgetPlacementMapper::updatePositions), so a dashboard ordered by sortOrder cannot be arranged; never built (see widgets::reorder-widgets, test.fixme), and no unit test pins tab order

### Requirement: Batch Update Placements (REQ-WDG-008)

The system MUST support updating multiple widget placements via the dashboard update endpoint for efficient grid saves.

#### Scenario: Batch update after grid rearrangement
- GIVEN dashboard id 5 has 4 widget placements
- AND the user drags widgets to new positions via GridStack
- WHEN the frontend sends PUT /api/dashboard/5 with a `placements` array containing updated positions
- THEN `applyDashboardUpdates()` MUST call `placementMapper->updatePositions()` with the updates array
- AND all 4 placements MUST be updated

#### Scenario: Batch update with mixed placement types
- GIVEN dashboard id 5 has 3 widget placements and 2 tile placements
- WHEN positions are updated via the batch endpoint
- THEN all 5 placements (widgets and tiles) MUST be updated correctly
- AND tile-specific data MUST NOT be affected by position updates

#### Scenario: Batch update via dashboard update endpoint
- GIVEN the user rearranges the grid
- WHEN DashboardGrid emits `update:placements` with updated positions
- THEN the parent component MUST send PUT /api/dashboard/{id} with `{"placements": [{"id": 10, "gridX": 0, "gridY": 0, "gridWidth": 4, "gridHeight": 4}, ...]}`

### Requirement: Widget Rendering Architecture (REQ-WDG-009)

The frontend MUST use a layered rendering architecture: `DashboardGrid` -> `WidgetWrapper` -> `WidgetRenderer`.

#### Scenario: WidgetWrapper renders header and chrome
- GIVEN a widget placement with `showTitle: 1` and a matching widget object
- WHEN the widget is rendered
- THEN `WidgetWrapper.vue` MUST display:
  - A header with widget icon (from `widget.iconUrl`) and title (from `customTitle` or `widget.title`)
  - An actions area with edit button (only in edit mode)
  - A content area rendered by `WidgetRenderer`
  - An optional footer with widget buttons (from `widget.buttons`)

#### Scenario: WidgetWrapper applies style configuration
- GIVEN a placement with `styleConfig: {"backgroundColor": "#f0f0f0", "borderStyle": "solid", "borderWidth": 1, "borderColor": "#ccc", "borderRadius": 12}`
- WHEN the widget is rendered
- THEN `widgetStyles` computed property MUST generate inline CSS from the styleConfig
- AND `headerStyles` MUST apply `headerStyle.backgroundColor` and `headerStyle.textColor` if present

#### Scenario: WidgetWrapper handles missing widget
- GIVEN a placement with `widgetId: "uninstalled_widget"` and no matching widget in the available widgets array
- WHEN the widget is rendered
- THEN `WidgetWrapper` MUST receive `widget: null` (from `getWidget()` returning undefined)
- AND the title MUST fall back to the `t('launchpad', 'Widget')` translation
- AND the widget content area MUST handle the null widget gracefully

#### Scenario: Tile placement bypasses WidgetWrapper
- GIVEN a placement with `tileType: "custom"`
- WHEN the grid renders
- THEN `DashboardGrid.vue` MUST use `isTilePlacement()` to detect the tile
- AND render `TileWidget` directly instead of `WidgetWrapper`
- AND WidgetWrapper applies transparent background and no padding for tile-type widgetIds

#### Scenario: Chart, stat and table widgets pass through to the nextcloud-vue renderers
- GIVEN OpenRegister is installed and an author places a `chart`, `stats-block`, `stat`, `gauge`, `delta` or `table` widget whose content names an OpenRegister data source
- WHEN the widget is rendered
- THEN `chart` MUST render through `ChartHost.vue` onto nextcloud-vue's `CnChartWidget`, and `stats-block` through `StatsBlockHost.vue` onto `CnStatsBlockWidget` (`RENDERER_OVERRIDES` in `src/constants/widgetRegistry.js`)
- AND `stat`, `gauge`, `delta` and `table` MUST use the nextcloud-vue registry renderer unchanged
- AND the figures MUST come from the OpenRegister data source through nextcloud-vue (specs `nextcloud-vue/widget-renderer` and `openregister/aggregation-api`), not from a LaunchPad endpoint
- AND each of these types MUST be listed in `lib/widget-types.json` so it appears in the widget picker
@e2e exclude needs an OpenRegister register, schema and objects seeded as a data source, and the clauses name internal component wiring (ChartHost/StatsBlockHost onto CnChartWidget/CnStatsBlockWidget, RENDERER_OVERRIDES) and a source file; pinned by src/components/Widgets/Renderers/__tests__/chartAndStatsHosts.spec.js and src/constants/__tests__/widgetRegistry.completeness.spec.js

### Requirement: Widget Picker (REQ-WDG-010)

The widget picker MUST be implemented as a single modal for the creation flow; editing a placed widget opens the shared widget settings window (`CnWidgetSettingsModal`) with the same type form. The type of the widget MUST be chosen before the modal opens (in the widget picker, board LpChooseWidget, or by the placement being edited); the modal MUST NOT show a type selector to LaunchPad users. The modal MUST present the configuration window drawn on board LpConfigureWidget: the dashboard's name as a kicker, the title "Set up widget: <type name>", the sections Content, Appearance and (for a type with a preview) Preview in that order, and a Cancel / Save footer. Cancel in a form opened from Add widget MUST return to Add widget where it was left (REQ-WDG-013). Submit MUST emit `{type, content}` where `content` carries only the fields relevant to the selected type — fields belonging to other types MUST NOT be included.

#### Scenario: Open in create mode

- GIVEN no widget is being edited and the user picked the type "Live data" in the widget picker
- WHEN the modal opens with `show=true, initialType='livetile', editingWidget=null`
- THEN the modal MUST NOT render a type `<select>`
- AND the title MUST read `t('Set up widget: {type}', {type: 'Live data'})` (nl "Widget instellen: Live gegevens"), left aligned
- AND the dashboard's name MUST be shown as a kicker above the title
- AND the form area MUST render the sub-form of that type
- AND the footer MUST offer `t('Cancel')` and `t('Save')`

#### Scenario: Open in edit mode

- GIVEN an existing widget placement is being edited
- WHEN the user opens the modal with `editingWidget={type:'image', content:{url:'/img/x.png', alt:'X', fit:'cover'}}`
- THEN the shared widget settings window (nextcloud-vue `CnWidgetSettingsModal`, hydra shared-page-editor-kit 2.3) MUST open, titled `t('Widget settings')`, not the create window "Set up widget"
- AND no type `<select>` MUST be shown (a placement's type cannot change through edit)
- AND the image sub-form's fields MUST be pre-filled from the editing widget's `content`
- AND the footer MUST offer `t('Cancel')` and `t('Save')`

#### Scenario: One Content and one Appearance section

- GIVEN the modal is open for any widget type
- THEN its body MUST show a Content section ("Inhoud") with the type's own fields first
- AND then one Appearance section ("Opmaak") that holds the title, show-title, colour, border, background and icon controls the type offers
- AND a control MUST NOT appear twice (no second "Appearance" section repeating Show title or Custom title)
- AND a type with a preview MUST show it last, in a Preview section ("Voorbeeld")

#### Scenario: Short fields sit side by side

- GIVEN the modal window is at least 720 px wide
- WHEN a section holds short fields (a select, a unit, a refresh interval, a title and a colour)
- THEN they MUST be laid out two per row, as the board draws them (Koppeling | Waarde uit het antwoord, Eenheid | Verversen, Titel | Kleur)
- AND below 720 px every field MUST take the full width
- @e2e exclude a CSS media query of the shared Add widget window, not launchpad code or a page of its own: `.cn-add-widget-modal__grid` in nextcloud-vue's `CnAddWidgetModal` lays the fields two per row from `min-width: 720px` and in one column below, and a jsdom test does not evaluate media queries; it was checked live against the board's 640 px dialog when the shared window was built

#### Scenario: Another type means picking again

- GIVEN the modal is open in create mode for the type "Text"
- WHEN the user wants an image widget instead
- THEN they MUST cancel and pick "Image" in the widget picker; the modal offers no type switch
- AND no input of the cancelled form MUST carry over to the next form

#### Scenario: Submit emits only relevant fields

- GIVEN the user fills the text sub-form with `{text: "Hello", fontSize: "16px"}`
- WHEN they click `Save`
- THEN the modal MUST emit `submit({type: 'text', content: {text: 'Hello', fontSize: '16px'}})`
- AND `content` MUST NOT contain image fields like `url`, `alt`, etc.

#### Scenario: One entry point adds every kind of widget

- GIVEN a user who may edit the dashboard
- WHEN they open the More menu or a dashboard's row menu
- THEN there MUST be one "Add widget" entry, and no separate "Add custom widget" entry
- AND "Add widget" MUST open the widget picker, which lists the Nextcloud widgets, the apps and, under "Widgets from Launchpad", each Launchpad widget type (Text, Image, News and the rest)
- AND picking a Launchpad type MUST close the picker and open the configuration window in create mode, titled with that type and without a type select
- AND a search MUST filter the Launchpad types by name, as it filters the other widgets

Decided on 22 Nov 2026 (Ruben): two add buttons for one job confused people; the board LpChooseWidget draws one "Add widget" window that lists the Launchpad widgets in it. Decided on 28 Nov 2026 (coordinator, boards are canon): the configuration window follows board LpConfigureWidget, so the type select and the separate Add/Edit titles go.

#### Scenario: Widget picker displays available widgets
- GIVEN the user wants to add a widget
- WHEN the widget picker opens via `WidgetPicker.vue`
- THEN all available Nextcloud widgets MUST be listed
- AND each widget MUST show its icon and title

#### Scenario: Widget picker filters installed widgets
- GIVEN 10 Nextcloud widgets are registered
- WHEN the widget picker opens
- THEN all 10 widgets MUST be shown
- AND widgets already on the dashboard SHOULD still be available (duplicates allowed)

#### Scenario: Widget selection creates placement
- GIVEN the user selects "weather_status" from the picker
- WHEN the selection is confirmed
- THEN POST /api/dashboard/{id}/widgets MUST be sent with the selected widgetId
- AND GridStack MUST auto-place the new widget at the next available position

### Requirement: Widget Style Editor (REQ-WDG-011)

Users MUST be able to customize widget appearance through a style editor.

#### Scenario: Style editor opens for a widget
- GIVEN a widget placement in edit mode
- WHEN the user clicks the style/edit button on the widget
- THEN `WidgetStyleEditor.vue` MUST open
- AND current style configuration MUST be pre-populated

#### Scenario: Style editor supports background and border options
- GIVEN the style editor is open
- WHEN the user configures styling
- THEN they MUST be able to set:
  - Background color
  - Border style (none, solid, dashed, dotted)
  - Border width and color
  - Border radius
  - Padding (top, right, bottom, left)
  - Header background color and text color

#### Scenario: Style changes saved via API
- GIVEN the user changes the background color to "#f0f0f0"
- WHEN they save
- THEN PUT /api/widgets/{placementId} MUST be sent with updated `styleConfig`
- AND the widget MUST immediately reflect the new style

### Requirement: Per-type validation contract (REQ-WDG-012)

Each per-type sub-form component MUST expose a `validate(): string[]` method that returns an array of human-readable error messages (empty array = valid). The modal MUST disable its primary action button when the active sub-form's `validate()` returns a non-empty array. The button MUST re-enable as soon as `validate()` returns empty (reactive on form input).

#### Scenario: Required field empty disables submit

- GIVEN the text sub-form requires `text` to be non-empty
- AND the user has not entered any text
- WHEN the modal renders
- THEN the `Add` button MUST be disabled
- AND tooltip / aria-describedby MAY surface the validation message (UX choice)

#### Scenario: Filling required field enables submit

- GIVEN the `Add` button is disabled because text is empty
- WHEN the user types `Hello`
- THEN the button MUST become enabled within the next render cycle

### Requirement: Modal close discipline (REQ-WDG-013)

The modal MUST close on three triggers:

1. Click on the cancel button (emit `close`)
2. Click on the backdrop overlay (emit `close`)
3. Press the `Escape` key while the modal is focused (emit `close`)

Closing the modal MUST NOT submit. Reopening after a close MUST reset all form state to defaults (or re-load `editingWidget` if still set).

A Set up widget form opened from Add widget (REQ-WDG-010) is the exception for its Cancel button: Cancel MUST close the form and bring Add widget back where it was left, with the same kind, search text and chosen card, and focus on that card (or on the search field when no card was chosen). Its close button (×) and `Escape` MUST close both windows. After a drop onto the grid, Cancel MUST still remove the dropped widget (REQ-WDG-051). Launchpad#3500.

#### Scenario: Cancel in a set-up form returns to Add widget where it was left

- GIVEN Add widget is open with a kind chosen, a search typed and a card chosen
- AND the user went on to that card's Set up widget form
- WHEN the user clicks Cancel in the form
- THEN the form MUST close without adding a widget
- AND Add widget MUST open again with the same kind, search text and chosen card
- AND focus MUST be on the chosen card

#### Scenario: The close button or Escape in a set-up form closes both windows

- GIVEN a Set up widget form opened from Add widget
- WHEN the user clicks its close button or presses `Escape`
- THEN the form and Add widget MUST both be closed, nothing added

#### Scenario: Cancel closes without submit

- GIVEN the Add widget modal is open
- WHEN the user clicks Cancel
- THEN the modal MUST close and no widget MUST be placed

#### Scenario: Backdrop click closes without submit

- GIVEN the modal is open with valid form state
- WHEN the user clicks the backdrop
- THEN the modal MUST emit `close` only
- AND MUST NOT emit `submit`

#### Scenario: Esc key closes modal

- GIVEN the modal is open
- WHEN the user presses `Escape`
- THEN the modal MUST emit `close`
- AND focus MUST return to the element that triggered the open

#### Scenario: Cancel button closes without submit

- GIVEN the modal is open with valid form state
- WHEN the user clicks the cancel button
- THEN the modal MUST emit `close` only
- AND MUST NOT emit `submit`

### Requirement: Sub-form registry (REQ-WDG-014)

The set of supported widget types MUST come from a single in-frontend registry that maps `type → { component, label, defaults }`. The toolbar dropdown, the modal type selector, and the grid renderer MUST all consult the same registry.

#### Scenario: Adding a new widget type

- GIVEN a developer needs to register a new widget type
- WHEN they add a new entry to the widget registry (`{component, label, defaults}`)
- THEN the new type MUST automatically appear in the toolbar dropdown
- AND the modal type selector MUST list it
- AND the grid renderer MUST render placements of the new type
- AND no other UI code MUST need to be changed to support the new type
@e2e exclude a developer adding a registry entry is a source change, not a runtime action; pinned by src/constants/__tests__/widgetRegistry.completeness.spec.js and src/constants/__tests__/widgetRegistry.spec.js

#### Scenario: Registry is the single source of truth

- GIVEN the widget registry contains exactly 5 entries (`text`, `label`, `image`, `linkButton`, `ncDashboardProxy`)
- WHEN any consumer (toolbar, modal, renderer) enumerates widget types
- THEN it MUST list those 5 types
- AND MUST NOT hard-code any type name elsewhere in the codebase
@e2e exclude a claim about the source (no hard-coded type names) checked by grep, not by a browser; the registry no longer has 5 entries (lib/widget-types.json lists 38); pinned by src/constants/__tests__/widgetRegistry.completeness.spec.js

### Requirement: Right-click context menu in edit mode (REQ-WDG-015)

When the user is in edit mode (per REQ-SHELL-002 `canEdit === true`), right-clicking any widget placement on the grid MUST open a small popover at the cursor position offering at least these three actions: **Edit widget**, **Remove widget** (the same verb as the question it opens, board LpRemoveWidget, #4205), **Cancel**. The popover MUST offer the same actions, in the same order and under the same names, as the widget's ⋮ Widget menu (board LpEdit), drawn from one shared list: Edit widget, Move, Who sees this widget?, Read confirmation…, Duplicate, Create embed token (for people who may create one), Remove widget; Cancel only closes the popover. A widget whose ⋮ menu names an action differently (a tile's Edit tile and Remove tile, the title's Configure) or leaves one out (the title widget) does the same in the popover (#3858). The popover MUST suppress the browser's native context menu via `event.preventDefault()`. In view mode the right-click MUST fall through to native behaviour (no popover).

#### Scenario: Right-click in edit mode opens popover

- GIVEN `canEdit === true` and a widget placement is rendered at coordinates (300, 400) on screen
- WHEN the user right-clicks anywhere within that widget's content area
- THEN the system MUST emit a popover at the click position (300, 400)
- AND the popover MUST contain at least the buttons `t('Edit widget')`, `t('Remove widget')`, `t('Cancel')`
- AND the browser's native context menu MUST NOT appear

#### Scenario: Right-click in view mode does nothing

- GIVEN `canEdit === false`
- WHEN the user right-clicks any widget
- THEN the popover MUST NOT open
- AND the browser's native context menu MUST appear normally

#### Scenario: Edit click opens the add/edit modal

- GIVEN the popover is open for widget `W`
- WHEN the user clicks `Edit widget`
- THEN the system MUST close the popover
- AND MUST open the add/edit modal (REQ-WDG-010) with `editingWidget = W`

#### Scenario: Remove click deletes the placement

- GIVEN the popover is open for widget `W`
- WHEN the user clicks `Remove widget`
- THEN the system MUST close the popover
- AND MUST trigger the placement deletion path of REQ-WDG-005 (DELETE `/api/placements/{id}`)
- AND on success MUST remove the widget's DOM via GridStack `removeWidget`

#### Scenario: Cancel click closes without action

- GIVEN the popover is open
- WHEN the user clicks `Cancel`
- THEN the popover MUST close
- AND no API call MUST fire
- AND no widget state MUST change

#### Scenario: Remove is readable against the menu
- GIVEN the context menu of a widget is open in edit mode
- WHEN the Remove item is drawn
- THEN its text MUST have a contrast of at least 4.5:1 against the menu's background

### Requirement: Auto-close on outside interaction (REQ-WDG-016)

The popover MUST close when the user clicks anywhere outside its bounding box (including on another widget). Right-clicking a different widget while the popover is open MUST close the current popover and open a new one at the new cursor position. Closing on outside click MUST be wired via a single document-level listener that the grid composable manages on mount/unmount.

#### Scenario: Click outside closes

- GIVEN the popover is open
- WHEN the user clicks anywhere not inside `.widget-context-menu`
- THEN the popover MUST close

#### Scenario: Right-click another widget switches popover

- GIVEN the popover is open for widget `W1`
- WHEN the user right-clicks widget `W2`
- THEN the popover MUST close for `W1` and reopen for `W2` at the new cursor position
- AND only one popover MUST be visible at a time

#### Scenario: Listener cleanup on unmount

- GIVEN the workspace shell unmounts
- WHEN the unmount lifecycle runs
- THEN the document-level `click` listener MUST be removed
- AND no popover state MUST leak into a subsequent mount
@e2e exclude a document-level listener's removal on unmount is not observable from a browser test; pinned by src/composables/__tests__/useGridManager.spec.js ("REQ-WDG-016: detach removes the document click listener (no leaks across mounts)")

### Requirement: Position constraints (REQ-WDG-017)

The popover MUST be absolutely positioned at the click coordinates with `min-width: 150px`. If the popover would overflow the viewport on the right or bottom edge, the system SHOULD shift it left/up so it remains fully visible. Z-index MUST be `10000` (above grid, level with modals — popover-then-modal interaction is acceptable since clicking a popover item closes it before the modal opens).

#### Scenario: Popover stays within viewport on right edge

- GIVEN the user right-clicks at `(viewportWidth - 50, 200)` (50 px from right edge)
- AND the popover's `min-width` is 150 px
- WHEN the popover renders
- THEN its `right` edge MUST NOT exceed `viewportWidth`
- AND its rendered `left` MUST be adjusted to keep it on-screen

#### Scenario: Popover stays within viewport on bottom edge

- GIVEN the user right-clicks at `(400, viewportHeight - 20)` (20 px from bottom edge)
- WHEN the popover renders
- THEN its `bottom` edge MUST NOT exceed `viewportHeight`
- AND its rendered `top` MUST be adjusted upward so the popover is fully visible

#### Scenario: Z-index sits at 10000

- GIVEN the popover is open over a widget
- WHEN computed styles are inspected
- THEN the popover element MUST have `z-index: 10000`
- AND MUST have `min-width: 150px`

### Requirement: nc-widget placement type (REQ-WDG-018)

The widget registry MUST include the type `nc-widget` representing a Nextcloud Dashboard widget rendered inside LaunchPad. Its persisted content shape MUST be:

```jsonc
{
  "type": "nc-widget",
  "content": {
    "widgetId": "string (required, e.g. 'weather_status')",
    "displayMode": "'vertical' | 'horizontal' (default 'vertical')"
  }
}
```

The renderer MUST be `NcDashboardWidget.vue`. The form MUST present (a) a `<select>` populated from `IManager::getWidgets()` (REQ-WDG-001 — passed in via initial state) and (b) a display-mode `<select>`.

#### Scenario: Form picker lists discovered widgets

- GIVEN initial state `widgets = [{id:'weather_status', title:'Weather'}, {id:'recommendations', title:'Recommended'}]`
- WHEN the user opens the nc-widget sub-form
- THEN the picker `<select>` MUST list both options
- AND validation MUST require a widgetId before Add is enabled

### Requirement: Two-mode rendering with bridge polling (REQ-WDG-019)

The renderer MUST attempt native-callback rendering (REQ-LWB-002 mountWidget) immediately on mount. If no callback is registered for the `widgetId`, the renderer MUST fall back to the API list path (REQ-WDG-002 widget items) AND start a polling watcher that re-checks for the callback every 200 ms for up to 15 retries (~3 s total). If the callback registers within the polling window, the renderer MUST switch to native-callback mode (cancelling the in-flight or completed API render).

#### Scenario: Native callback already registered at mount

- GIVEN a Nextcloud widget bundle has registered its callback before the workspace mounts
- AND a placement of type `nc-widget` with `widgetId = 'notes'` mounts
- WHEN the renderer's `onMounted` runs
- THEN it MUST mount via `widgetBridge.mountWidget('notes', containerEl, {...})`
- AND it MUST NOT issue any `GET /api/widgets/items` request

#### Scenario: Callback registers late within the polling window

- GIVEN no callback for `'notes'` is registered when the renderer mounts
- AND the `notes` bundle finishes loading 1 second later and registers
- WHEN the renderer mounts
- THEN it MUST start the API fallback (issue the items request)
- AND simultaneously start the 200-ms polling loop
- WHEN the poll detects the registration on the next tick
- THEN the renderer MUST switch to native-callback mode (mount via `widgetBridge.mountWidget`)
- AND any pending or completed API list MUST be hidden (no flicker between modes)

#### Scenario: Callback never registers full API fallback

- GIVEN no callback for `'weather_status'` is registered within 3 seconds
- WHEN the polling loop reaches retry 15 (~3 s elapsed)
- THEN polling MUST stop
- AND the API list MUST remain rendered as the final state
- AND no further callback checks MUST occur

#### Scenario: An added Nextcloud widget settles in a final state

- GIVEN a user adds a placement of type `nc-widget` to a dashboard
- WHEN the dashboard shows it
- THEN its cell MUST end in one visible final state, the native mount or the API list, and MUST NOT stay loading

### Requirement: Display modes (REQ-WDG-020)

The API list MUST render in one of two display modes:

- **`vertical`** — flex-column list, 32 px square icon left, title + subtitle right; ellipsis overflow; 8 px gap between rows.
- **`horizontal`** — flex-row wrap, 120 px square cards, 44 px icon top, centred title + subtitle below; 12 px gap.

The header (above the list area) MUST always render the widget's title + iconUrl from `widgetMeta` (the `IManager::getWidgets()` descriptor).

#### Scenario: Vertical mode list rendering

- GIVEN content `{widgetId: 'recommendations', displayMode: 'vertical'}` and the API returns 4 items
- WHEN the API fallback renders
- THEN the list MUST be a flex-column with 4 `<a>` rows
- AND each row MUST show its icon at 32 px on the left and title/subtitle on the right
- AND long titles MUST be truncated with ellipsis

#### Scenario: Horizontal mode card rendering

- GIVEN the same content but `displayMode: 'horizontal'`
- WHEN the API fallback renders
- THEN the list MUST be a flex-row wrap with 4 cards of approximately 120 px width
- AND each card MUST show a 44 px icon top + centred text below

### Requirement: API call shape (REQ-WDG-021)

When falling back to the API path, the renderer MUST issue exactly:

`GET /ocs/v2.php/apps/launchpad/api/widgets/items?widgets[]={widgetId}&limit=7`

The response MUST be parsed as `{items: {[widgetId]: WidgetItem[]}, meta: {[widgetId]: {iconUrl}}}` (the existing REQ-WDG-002 contract). When the response shape is malformed, the renderer MUST display the empty-state `t('No items available')` and MUST NOT throw.

#### Scenario: Default item limit is 7

- GIVEN any nc-widget renders via API fallback
- WHEN it issues the items request
- THEN the URL MUST include `limit=7`

#### Scenario: Empty-list state

- GIVEN the items response contains an empty array for the widgetId
- WHEN the API fallback renders
- THEN the cell MUST display `t('No items available')` centred
- AND no `<a>` items MUST render

### Requirement: Tile widget type registered (REQ-WDG-022)

The widget registry (`src/constants/widgetRegistry.js`) MUST include a `tile` widget type that:

- Renders a clickable card with title + icon + background/text colours
- Supports `iconType` discriminator (`class` | `url` | `emoji` | `svg`)
- Supports `linkType` discriminator (`app` | `url`) and dispatches click accordingly
- Suppresses click handling while the dashboard is in edit mode (consistent with REQ-WDG-014)
- Has `defaultContent: {title:'', icon:'', iconType:'class', backgroundColor:'#3b82f6', textColor:'#ffffff', linkType:'app', linkValue:''}`

The tile widget type MUST be selectable from the custom widget form that "Custom widget" in the widget picker opens (REQ-WDG-010) and surfaced alongside `label`, `text`, `image`, `link`, and `nc-widget`.

#### Scenario: Tile widget appears in the picker

- **GIVEN** the unified Add Custom Widget modal is open
- **WHEN** the user opens the type picker
- **THEN** the picker MUST list `tile` as a selectable type
- **AND** picking it MUST mount the `TileForm` sub-form

#### Scenario: Tile renders with content from placement

- **GIVEN** a widget placement with `type: 'tile'` and `content: {title: 'Files', icon: 'icon-folder', iconType: 'class', linkType: 'app', linkValue: '/apps/files', backgroundColor: '#3b82f6', textColor: '#ffffff'}`
- **WHEN** the placement renders
- **THEN** a card with the icon + "Files" label + blue background + white text MUST appear
- **AND** clicking the card (in view mode) MUST navigate to `/apps/files`

#### Scenario: Tile renderer supports legacy and new content shapes

- **GIVEN** a placement created via the deprecated `oc_launchpad_tiles` flow with `placement.tileTitle: 'Old Tile'` and `placement.tileIcon: '📁'` (legacy shape)
- **WHEN** the placement renders via `TileWidget`
- **THEN** the title and icon MUST display correctly
- **AND** no console errors MUST occur from the missing `placement.content` field

### Requirement: REQ-WDG-023 Widget registry completeness verifiable in CI

@e2e exclude these scenarios are about the Vitest suite failing on a broken registry, not about runtime behaviour; pinned by src/constants/__tests__/widgetRegistry.completeness.spec.js itself (EXPECTED_TYPES set equality, listWidgetTypes surfacing, required-field checks)

The widget registry (`src/constants/widgetRegistry.js`) MUST be covered by an explicit completeness test (`src/constants/__tests__/widgetRegistry.completeness.spec.js`) that asserts a canonical EXPECTED_TYPES set:

- `calendar`, `container`, `divider`, `files`, `header`, `image`, `label`, `link`, `links`, `menu`, `nc-widget`, `news`, `people`, `quicklinks`, `text`, `tile`, `video` (current set; updated when widget capabilities are added or removed)

The test MUST fail if:

- A registered type is missing from EXPECTED_TYPES (registry has more types than expected -> drift undocumented)
- An EXPECTED_TYPES entry is missing from the registry (regression -- type silently disappeared from the picker)
- Any registered entry lacks `renderer`, `form`, `displayName`, `defaultContent`, or `icon` fields (incomplete entry -> would be filtered out by REQ-WDG-014's `listWidgetTypes`, hiding it from users)

When a new widget capability lands, the EXPECTED_TYPES constant MUST be updated in the same commit. When a widget capability is deprecated, EXPECTED_TYPES MUST be updated in the same commit as its registry removal.

#### Scenario: Test fails when a widget type is silently dropped

- **GIVEN** the registry currently contains every member of EXPECTED_TYPES (including `tile`)
- **AND** EXPECTED_TYPES is the same set
- **WHEN** a refactor accidentally removes the `tile` entry from `widgetRegistry.js` without updating EXPECTED_TYPES
- **THEN** `npm test` MUST fail with a clear diff message naming `tile` as the missing type

#### Scenario: Test fails when registry adds a type without updating EXPECTED_TYPES

- **GIVEN** EXPECTED_TYPES lists the canonical set
- **WHEN** a new widget capability adds `chart` to `widgetRegistry.js` without updating EXPECTED_TYPES
- **THEN** `npm test` MUST fail with a diff message naming `chart` as the unexpected addition
- **AND** the failure message MUST instruct: "Update EXPECTED_TYPES in widgetRegistry.completeness.spec.js"

#### Scenario: Test fails when an entry is incomplete

- **GIVEN** a new widget type added to the registry without a `form` field (set to `null`)
- **WHEN** `npm test` runs
- **THEN** the test MUST fail with a clear message naming the type and the missing field

### Requirement: REQ-WDG-027 Single workspace canvas; no separate catalog region

The workspace MUST render the dashboard canvas as its only content region. There MUST NOT be a separate "catalog"/browse region, nor a sidebar mode switch that toggles the workspace away from the canvas. Widget discovery and placement are owned exclusively by the Add-widget flow (`WidgetPickerModal`, REQ-WDG-010), which lists every available widget AND places the chosen one — so a read-only catalog adds navigation cost without unique value.

#### Scenario: Workspace shows only the dashboard canvas

- **GIVEN** an authenticated user on the workspace
- **WHEN** the page loads
- **THEN** the dashboard canvas MUST render as the content region
- **AND** no catalog/browse region MUST be present
- **AND** the sidebar MUST NOT render a Dashboards/Catalog mode switch

#### Scenario: Widget discovery happens through the picker

- **GIVEN** the user is in edit mode
- **WHEN** they open the Add-widget flow (`WidgetPickerModal`)
- **THEN** every available widget MUST be listed there
- **AND** selecting one MUST place it on the active dashboard

### Requirement: The widget picker narrows its list as you type (REQ-WDG-028)

The widget picker MUST show a search box above the list of widgets and apps you may add. Typing MUST narrow both lists to the entries whose title contains the typed text, ignoring case. Clearing the box MUST bring back the full lists. When nothing matches, the picker MUST say so instead of showing empty lists.

#### Scenario: Typing narrows the list

- **GIVEN** Pieter opens "Add widget" on his dashboard
- **WHEN** he types "cal" in "Search widgets"
- **THEN** the picker lists only the widgets and apps whose title contains "cal", such as "Calendar"

#### Scenario: Clearing the search

- **GIVEN** Pieter typed "cal" in "Search widgets"
- **WHEN** he clears the search box
- **THEN** the picker lists every widget and app again

#### Scenario: Nothing matches

- **GIVEN** Pieter opens "Add widget"
- **WHEN** he types "zzz"
- **THEN** the picker says that no widget matches
- **AND** it shows no empty list

### Requirement: A Nextcloud widget with a reload interval refreshes itself (REQ-WDG-029)

When a Nextcloud dashboard widget declares a reload interval above zero, LaunchPad MUST fetch its items again at that interval while the widget is on the page. The page MUST NOT reload. The timer MUST stop when the widget leaves the page. A widget without a reload interval MUST load its items once.

#### Scenario: Items refresh on the widget's interval

- **GIVEN** a widget on Pieter's dashboard declares a reload interval of 60 seconds
- **WHEN** 60 seconds pass with the dashboard open
- **THEN** the widget shows its items fetched again
- **AND** the page itself does not reload

#### Scenario: No interval, no refresh

- **GIVEN** a widget declares a reload interval of 0
- **WHEN** Pieter keeps the dashboard open
- **THEN** the widget loads its items once and does not fetch them again

#### Scenario: Leaving the dashboard stops the timer

- **GIVEN** a widget with a reload interval is on the page
- **WHEN** Pieter switches to another dashboard
- **THEN** the widget's refresh timer stops

### Requirement: Another app's widget shows that app's items for the viewer (REQ-WDG-030)

When a person places a widget that another Nextcloud app registers, such as the Mail app's mailbox widget or Deck's upcoming cards, LaunchPad MUST ask that app for the items it holds for the viewer and list them with their title, subtitle and icon. Each item MUST link to the item in its own app. When the app returns no items, the widget MUST show the app's own empty message.

#### Scenario: A mailbox preview
@e2e exclude covered by src/components/__tests__/WidgetRenderer.ncItems.spec.js::lists the latest messages with sender and subject, each opening in Mail (vitest): WidgetRenderer mounted on the app's item answer, the library's NcDashboardWidget stood in; the items list and empty slot are the library's

- **GIVEN** the Mail app is enabled and Pieter placed its mailbox widget on "Mijn werkplek"
- **WHEN** he opens the Workspace page
- **THEN** the widget lists his latest messages with sender and subject
- **AND** clicking a message opens it in Mail

#### Scenario: Open tasks from a planning app
@e2e exclude covered by src/components/__tests__/WidgetRenderer.ncItems.spec.js::lists the Deck cards assigned to the reader with their due dates, each opening in Deck (vitest): WidgetRenderer mounted on the app's item answer, the library's NcDashboardWidget stood in; the items list and empty slot are the library's

- **GIVEN** Deck is enabled and Sanne placed its upcoming cards widget on her dashboard
- **WHEN** she opens the Workspace page
- **THEN** the widget lists the cards assigned to her with their due dates
- **AND** clicking a card opens it in Deck

#### Scenario: Nothing to show
@e2e exclude covered by src/components/__tests__/WidgetRenderer.ncItems.spec.js::shows the empty message the app supplies when it returns no items (vitest): WidgetRenderer mounted on the app's item answer, the library's NcDashboardWidget stood in; the items list and empty slot are the library's

- **GIVEN** Pieter's mailbox has no messages the Mail widget returns
- **WHEN** he opens the Workspace page
- **THEN** the widget shows the empty message the Mail app supplies

### Requirement: REQ-WDG-031 A section heading widget

The `section-heading` widget ("Tussenkop", boards `launchpad/LpIntranet` and `launchpad/LpWorkspace`) MUST head the widgets or app tiles that follow it on the grid. It MUST draw a 20px bold title, one 14px muted line of explanation when it has one, and a 1px rule below, on the page ground without a card. A new one MUST span the grid's full width and be one row tall. Its content is `{title, description}`, and its form requires a title. Its grid item and region MUST be named "Section heading {title}" (nl "Tussenkop {title}"), so a card below it that carries the same words keeps a name of its own.

The picker MUST offer it as "Section heading" (nl "Tussenkop") among the widgets from Launchpad, with the icon `format-header-1`, to everyone. The Zuiddrecht demo seed heads its groups with it as the boards draw them (Mijn werkplek, Intranet Zuiddrecht, Team Vergunningen), and the start page Vandaag keeps its six app tiles straight on the grid with no heading. The label widget's group heading stays for existing placements; it has no line of explanation, so it is not the Tussenkop.

#### Scenario: A section heading heads a group
- GIVEN an editor in edit mode
- WHEN they add a Section heading titled "Samenwerken" with the line "De tegels van het team"
- THEN the grid MUST show a full-width heading "Samenwerken" with that line below it and a rule under both, without a card

@e2e openspec/specs/widgets/spec.md#req-wdg-031

### Requirement: Recent work shows where the reader left off (REQ-WDG-032)

LaunchPad SHALL offer a `recent-work` widget type ("Verder waar u was", boards LpToday and LpStart). It SHALL read
the reader's own activity from the Activity app (`GET /ocs/v2.php/apps/activity/api/v2/activity/self`), so what
colleagues did never shows, and SHALL list one row per thing the reader worked on, newest first, at most
`content.limit` rows (default 6). Each row SHALL be named by the thing (the last part of its name), with below it the
app and when: "vanochtend", "vanmiddag" or "vanavond" for today, the weekday within the last week, and the day and
month before that. A row SHALL link to the thing.

The widget SHALL leave out what the reader deleted, things named only by an id, and activity without a link. The same
thing saved again under a new id SHALL count once. With `content.apps` it SHALL show only those apps' work. When the
Activity app does not answer, the widget SHALL say "Recent work needs the Activity app."; with no activity it SHALL
say "Nothing you worked on recently."

#### Scenario: Pieter picks up where he left off

- **GIVEN** this morning Pieter edited "Besluit Woo-verzoek jeugdzorg.docx" twice and on Friday commented on decision "Collegevoorstel Havenpark"
- **WHEN** he opens the start page with the Verder waar u was widget
- **THEN** the widget shows "Besluit Woo-verzoek jeugdzorg.docx" once with "files · vanochtend", then "Collegevoorstel Havenpark" with its app and "vrijdag"

#### Scenario: A deleted file is not work to pick up

- **GIVEN** Pieter deleted "concept.docx" an hour ago
- **WHEN** the widget renders
- **THEN** "concept.docx" is not listed

#### Scenario: Only the apps the author chose

- **GIVEN** a recent-work widget with `apps: ["files"]`
- **WHEN** the widget renders
- **THEN** it lists only work in Files

#### Scenario: Without the Activity app

- **GIVEN** the Activity app is disabled
- **WHEN** the widget renders
- **THEN** it says "Recent work needs the Activity app."

### Requirement: The search widget can search the internet (REQ-WDG-033)

A `search` widget with `content.layout: 'web'` SHALL draw an internet search form (board LpWorkspace, "Zoeken op
internet"): a labelled search field, the name of the search engine, a Search button and the line "Opens the results
in a new tab". The engine SHALL be `content.engine` `{name, url}` when its url holds `{q}`, else DuckDuckGo
(`https://duckduckgo.com/?q={q}`). Submitting SHALL open the engine's url with the URL-encoded words in a new tab,
with `noopener` and `noreferrer`; an empty field SHALL do nothing. Without `layout: 'web'` the widget SHALL stay the
tile search of tile-quick-search.

#### Scenario: Pieter searches the internet

- **GIVEN** a search widget with `layout: 'web'` and no engine set
- **WHEN** Pieter types "omgevingswet termijnen" and chooses Search
- **THEN** a new tab opens `https://duckduckgo.com/?q=omgevingswet%20termijnen`

#### Scenario: An engine without a placeholder is ignored

- **GIVEN** a search widget with `engine: {name: "Intranet", url: "https://intranet.example.nl/search"}`
- **WHEN** the widget renders
- **THEN** it names DuckDuckGo as the engine

### Requirement: A widget below the fold loads when it comes into view (REQ-WDG-044)

On a dashboard in view mode, a widget below the first screen SHALL mount its content, and so ask its source, only when its
card comes into the visible area, or once the page has settled (2.5 seconds after the card appeared, at the browser's next
idle moment), or when the page is about to print, whichever comes first. Its card (frame, title, place in the grid) SHALL
show from the start. A widget whose content has mounted SHALL stay mounted. In edit mode, in the headless export render
(`?export=1`) and in a browser without IntersectionObserver every widget's content SHALL mount at once.

#### Scenario: The case list below the fold waits for the reader

- **GIVEN** Pieter's start page has the case list widget below the fold
- **WHEN** he opens the start page
- **THEN** the widgets on screen ask their sources and the case list does not yet
- **AND** when he scrolls the case list into view it asks its source and shows the cases

#### Scenario: Everything has loaded before a download

- **GIVEN** Pieter opened his start page and did not scroll
- **WHEN** the page has settled, or he chooses Download
- **THEN** every widget has mounted, so the printed dashboard shows every widget's content

#### Scenario: Edit mode shows every widget at once

- **GIVEN** Pieter edits his start page
- **WHEN** the dashboard shows in edit mode
- **THEN** every widget's content mounts at once

### Requirement: Every widget shows its own loading and error state (REQ-WDG-046)

No widget SHALL hold up the first render of a dashboard. Every widget's card (frame, title, place in the grid) SHALL
render at once, with a placeholder shaped like its content (first-paint-shell REQ-FPS-002: rows, lines, a block, tile
squares or a counter, by widget kind) in place of its content until the content mounts, asks its source (REQ-WDG-044)
and is there. While it waits the card SHALL carry `aria-busy="true"` and the placeholder SHALL be `aria-hidden="true"`;
the card SHALL NOT have a status of its own, because the page's one status line reports the loading (REQ-FPS-005). A
widget whose content fails to show (an error while it sets up, renders or runs a lifecycle hook) SHALL show "Widget not
available" with Retry inside its own card, and every other widget SHALL render as if it were not there. Retry SHALL
mount the content afresh. An error in a widget's event handler or watcher SHALL NOT replace the widget.

#### Scenario: A widget's card shows a loading state first

- **GIVEN** Pieter's start page has a list widget below the fold
- **WHEN** he opens the start page
- **THEN** that widget's card is in the grid with rows as its placeholder and `aria-busy` until it comes into view and
  its list is there
- **AND** the card has no status message of its own

#### Scenario: A failing widget stays in its own card
@e2e exclude no shipped widget can be made to throw while it renders without changing its code; pinned by src/components/__tests__/WidgetErrorBoundary.spec.js ('keeps a widget that fails to render inside its card, beside a working one', 'mounts the widget afresh on Retry')

- **GIVEN** Pieter's start page has a weather widget whose content throws while it renders, and a news widget
- **WHEN** he opens the start page
- **THEN** the weather widget's card says "Widget not available" with Retry
- **AND** the news widget shows its news

### Requirement: The widget picker as LpChooseWidget draws it (REQ-WDG-040)

Add widget SHALL open one dialog, 1120 px wide, titled with the dashboard name over "Add widget" (board LpChooseWidget).
It SHALL hold a search field, a column of kinds (REQ-WDG-041) and, to its right, the widgets as cards, each card with a
miniature of the widget (REQ-WDG-048) above its icon, its name and one line that says what the widget does. The cards
SHALL be grouped under "Widgets from Launchpad" and "From other Nextcloud apps". The dialog SHALL end with Cancel and
Add widget; a card is chosen by clicking it and placed with Add widget. A widget whose settings need choices before it
can be placed (the App/Link tile) SHALL open its form inside this dialog.

#### Scenario: Open the picker

- **GIVEN** Pieter edits My workspace
- **WHEN** he chooses Add widget
- **THEN** the dialog, 1120 px wide, shows the search, the kinds and the card sections in that order
- **AND** every card shows a miniature above its icon, name and line

### Requirement: Kinds with counts (REQ-WDG-041)

The kind column SHALL list All, Content, Tiles and links, Layout, People, Data and charts, From other apps and Office
(nl Alles, Inhoud, Tegels en links, Indeling, Mensen, Data en grafieken, Uit andere apps, Office), each with the number
of widgets in it, and SHALL filter the cards to the chosen kind. Layout SHALL hold the widgets that group other widgets
(Container, and Tabs once it exists). The search SHALL filter within the chosen kind.

#### Scenario: Filter by kind

- **GIVEN** the picker is open on All
- **WHEN** Pieter chooses Data and charts
- **THEN** only the data and chart widgets are shown and the kind shows their count

#### Scenario: Layout holds the container

- **GIVEN** the picker is open
- **WHEN** Pieter chooses Layout
- **THEN** Container is shown, and it is no longer under Tiles and links

### Requirement: Widgets the role may not add (REQ-WDG-043)

A widget type the reader's role may not add (role feature permissions) SHALL be shown as a grey card that says "Not allowed for your role" and SHALL NOT be chosen. A legacy widget type SHALL carry the label "Older widget type".

#### Scenario: Embedded page not allowed

- **GIVEN** the role Employee may not add Embedded page
- **THEN** its card is grey, says "Not allowed for your role" and cannot be chosen

### Requirement: The assistant line (REQ-WDG-045)

When the server has a text-to-text assistant for the reader (Nextcloud task processing, `core:text2text`), the picker SHALL show, above the search, a line "Describe what you need" with a field and an Ask button. Asking SHALL send the need and the cards the reader may add (key, name, what it does) and SHALL show the proposal as the proposed widget's name with one sentence why, and the button "Place it like this", which places that widget as Add widget does; a proposed app tile opens the App or link tile form (REQ-WDG-040) with its app ticked, as choosing the tile card does. The proposal SHALL always be one of the offered cards; any other answer SHALL be shown as "No widget fits; choose one below". Without an assistant the line SHALL NOT be shown. Nothing about the need SHALL be stored by Launchpad, and a proposal SHALL be rate limited per user.

#### Scenario: Ask the assistant

- **GIVEN** the server has a text-to-text assistant
- **AND** Pieter opens Add widget on My workspace
- **WHEN** he describes "where I handle my cases" and asks
- **THEN** the line proposes the app tile Case system with one sentence why
- **AND** Place it like this opens the App or link tile form with Case system ticked
- **AND** adding from that form places a one-cell tile for Case system on My workspace

#### Scenario: No assistant

- **GIVEN** the server has no text-to-text assistant
- **THEN** the picker shows no assistant line

### Requirement: The widgets on the first screen render in the first pass (REQ-WDG-047)

A widget whose top row starts within the first screen of the workspace SHALL mount in the dashboard's first render,
without waiting for it to be reported in view. As soon as the dashboard's placements are known, the renderer of every
widget type within the first screen or one viewport height below it SHALL start loading. Widgets further down than the
first screen SHALL mount their content when they come into view (REQ-WDG-044), so their source reads are not part of
the page's load.

#### Scenario: The first screen renders at once
@e2e exclude a timing property (no observer round, chunk requested early); pinned by src/utils/__tests__/firstViewport.spec.js and src/components/__tests__/WidgetWrapper.spec.js ('mounts a widget on the first screen at once and leaves one further down to the observer'); measured in the PR on the reference stack

- **GIVEN** Pieter's start page has tiles in its top rows and a chart far below
- **WHEN** he opens the start page
- **THEN** the tiles render in the first pass, with their renderer requested as soon as the dashboard is known
- **AND** the chart shows a loading state until it comes into view

#### Scenario: A widget just below the first screen waits for the reader
@e2e exclude a timing property (no source read during the page load); pinned by src/components/__tests__/WidgetWrapper.spec.js ('leaves a widget one screen below to the observer, which mounts it only when it is in view'); measured by the Workspace budget in the PR's CI dispatch

- **GIVEN** Marieke's team board has a calendar widget starting less than one screen height below the first screen
- **WHEN** she opens the board
- **THEN** the calendar's renderer is requested with the first screen, but the widget does not ask its source yet
- **AND** when she scrolls it into view, or the page has settled, it asks its source and shows the events

#### Scenario: A calendar on the first screen does not wait for its own round trip
@e2e exclude a timing property (one request fewer during the page load); pinned by tests/Unit/Controller/WorkspaceApiReadsTest.php ('testTheEventsOfFirstScreenCalendarWidgetsAreCarried', 'testTheCalendarWindowIsWrittenAsTheBrowserWritesIt'); measured by the Workspace budget in the PR's CI dispatch

- **GIVEN** Pieter's start page has an agenda calendar widget in its top rows, and his stored time zone is the browser's
- **WHEN** he opens the start page
- **THEN** the page carries that widget's events for the window the widget asks (today 00:00 to the end of today plus its days ahead, written as UTC ISO strings), so the widget shows them without asking the server
- **AND** a hidden calendar, a month or week view, or one below the first screen is not carried and asks as before

### Requirement: The picker lays its cards out evenly and scrolls once (REQ-WDG-062)

The widget picker SHALL lay its cards out in an even grid: every card in a row SHALL share its top, width and height,
and no part of the picker SHALL scroll sideways. Only the picker's body SHALL scroll, so the search field and the
footer with Add stay in view. A card SHALL show its whole description, unclipped, so nothing waits for a hover.

#### Scenario: Cards align in an even grid

- **GIVEN** the picker is open at 1440px
- **THEN** every card in a row has the same top, width and height
- **AND** nothing in the picker scrolls sideways

#### Scenario: One scroll keeps the search and the footer visible

- **GIVEN** the picker is open
- **WHEN** the user scrolls the picker to its end
- **THEN** only the picker's body has scrolled, and the search field and Add are still in view

#### Scenario: A card shows its full description

- **GIVEN** the picker is open
- **THEN** no card's description is clipped

### Requirement: A widget's miniature is the widget itself, scaled down (REQ-WDG-048)

Every card in the picker SHALL show a miniature drawn by the widget type's own renderer with the type's sample
content, scaled down inside a fixed frame, not a static image (board LpChooseWidget; Ruben's review of 27 Nov 2026,
item 11). Every launchpad widget type SHALL declare sample content. In the miniature the renderer SHALL NOT send any
request, poll or record use. The frame SHALL be hidden from assistive technology and SHALL NOT take focus or clicks of
its own. A miniature SHALL render when its card comes into view; one that fails SHALL show the type's icon in its frame.
A widget from another Nextcloud app SHALL show the frame of a Nextcloud widget with that app's icon and three neutral
rows.

#### Scenario: The weather card shows a weather widget

- **GIVEN** the picker is open on Content
- **THEN** the Weather card's miniature shows a scaled-down weather widget with a temperature and an icon, drawn by the
  weather widget's renderer
- **AND** opening the picker sent no weather request

#### Scenario: Another app's card draws its own widget

- **GIVEN** the picker lists a widget from another Nextcloud app
- **THEN** its miniature shows that widget's title and one placeholder in the shape the widget declares

#### Scenario: Every type has sample content

- **GIVEN** the widget registry
- **WHEN** each type is rendered as a miniature
- **THEN** each renders without a request, and a type without sample content fails the check

@e2e exclude covered by src/components/__tests__/widgetMiniatures.registry.spec.js 'has sample content for every type' and 'draws %s from its sample with preview and sends no request' (vitest)

### Requirement: Add widget is the only way to add to a dashboard (REQ-WDG-049)

Tiles SHALL be added through Add widget, kind Tiles and links (Ruben's review of 27 Nov 2026, item 9). The edit bar,
the empty state and the More menu SHALL NOT offer a separate "Add tiles" button or dialog.

#### Scenario: No Add tiles button

- **GIVEN** the owner in edit mode
- **THEN** the edit bar offers Add widget and no Add tiles
- **AND** Add widget, kind Tiles and links, lists the tile widgets

### Requirement: The widget action menu follows the mode (REQ-WDG-050)

In view mode every card MUST show an action menu ("⋯") for every reader, on any dashboard, listing the items of
REQ-WDG-061, unless its placement sets `showActions: false`: such a card MUST show no action menu in view mode (the
seeded kvk boards use this, demo-data-showcases). A tile, the title widget (REQ-TTL-003), the
today-first hero (it holds the page's More at its top right) and the export render MUST show no action menu.
"Create embed token" MUST NOT be offered in view mode.

In edit mode every widget, at the top level and inside a well (container) or a tabs widget, MUST have an action menu
with Configure, Duplicate, Create embed token and Remove. Create embed token MUST be offered only to people who may
create embed tokens, MUST open the embed token form of launchpad's admin page with this widget chosen, MUST ask to
save first when the draft has changes (REQ-EDIT-003), and MUST be disabled for a widget the draft added but has not
saved. The view-mode menu follows the WidgetChrome board; there is no board for the edit-mode menu yet (Ruben's
review of 27 Nov 2026, item 21).

#### Scenario: View mode shows no embed action

- **GIVEN** an administrator views a dashboard with a tile, a text widget and a news widget
- **WHEN** they hover over each widget
- **THEN** the tile MUST show no action menu
- **AND** the text widget and the news widget MUST each show an action menu that starts with Refresh
- **AND** no widget MUST offer Create embed token

#### Scenario: Edit mode offers the embed action

- **GIVEN** an administrator in edit mode with no unsaved changes, on a dashboard with a chart and a well holding a tile
- **WHEN** they open the action menu of the chart and then of the tile inside the well
- **THEN** each menu MUST list Configure, Duplicate, Create embed token and Remove
- **AND** choosing Create embed token on the chart MUST open the embed token form with that chart chosen

#### Scenario: A member without embed rights

- **GIVEN** a member who may edit the dashboard but may not create embed tokens
- **WHEN** they open a widget's action menu in edit mode
- **THEN** it MUST list Configure, Duplicate and Remove, and not Create embed token

### Requirement: A widget can be dragged from Add widget onto the grid (REQ-WDG-051)

In edit mode, each card in the Add widget window (board `launchpad/LpChooseWidget`) MUST be draggable onto the
dashboard grid (board `launchpad/LpDragWidget`):

- When the drag starts, the window MUST collapse to a slim tray at the bottom of the page: the kicker, the title
  "Add widget, collapsed while dragging" (nl "Widget toevoegen, ingeklapt tijdens het slepen"), one row of cards with
  the dragged card's place drawn as a dashed outline, and the actions Add at…, Open window and Close. The tray's hint
  MUST read "Drag a card onto the dashboard. The window comes back when you drop or press Esc." (nl "Sleep een kaart
  naar het dashboard. Het venster komt terug als je loslaat of Esc drukt.").
- While the pointer is over the grid, a dashed outline MUST mark the cells the widget would take, at the widget
  type's default size, with "<widget> goes here" (nl "<widget> komt hier") and the line "Column <c>, row <r> · <w>
  wide, <h> high · nothing shifts" (nl "Kolom <c>, rij <r> · <w> breed, <h> hoog · niets schuift"). Where those cells
  are taken, the last part MUST read "widgets below move down" (nl "widgets eronder schuiven omlaag") and the grid
  MUST make room the way it does when a widget is moved in edit mode (grid-layout). The dashboard MUST NOT move while
  the outline is over free cells.
- Dropping MUST add the widget to the edit draft (dashboards REQ-EDIT-001) at the outlined cells, and the window MUST
  come back. Escape, or a drop outside the grid, MUST cancel the drag, add nothing, and bring the window back.
- A widget type with a set-up form (REQ-WDG-010) MUST open that form after the drop; Cancel in the form MUST remove
  the dropped widget from the draft.

The dropped widget is a draft change: Save stores it (REQ-EDIT-002), Cancel discards it (REQ-EDIT-004). A click on a
card keeps adding it at the first free spot.

**Why.** Ruben's review of 29 Nov 2026, launchpad item 36; board LpDragWidget (design-system#1227).

#### Scenario: Dragging Calendar to a free spot

- **GIVEN** Femke edits Mijn werkplek with Add widget open, and column 7, row 3 is free for 4 by 3 cells
- **WHEN** she drags the Calendar card over column 7, row 3
- **THEN** the window MUST have collapsed to the tray, the Calendar slot in the tray MUST be a dashed outline
- **AND** the grid MUST show the outline of 4 by 3 cells with "Calendar goes here" and "Column 7, row 3 · 4 wide,
  3 high · nothing shifts", and no widget MUST have moved

#### Scenario: The drop lands in the draft

- **GIVEN** Femke is dragging the Calendar card over column 7, row 3
- **WHEN** she drops it
- **THEN** the draft MUST hold a Calendar placement at column 7, row 3, 4 wide and 3 high, and the window MUST be back
- **AND** nothing MUST be stored until she chooses Save

#### Scenario: Escape cancels the drag

- **GIVEN** Femke is dragging a card over the grid
- **WHEN** she presses Escape
- **THEN** no widget MUST be added and the window MUST be back

### Requirement: Add at… places a widget without a mouse (REQ-WDG-052)

Enter on a focused card in Add widget, or Add at… in the tray, MUST open the menu "Add <widget> at" (nl "<widget>
toevoegen op") with, in this order:

1. "First free spot: column <c>, row <r>" (nl "Eerste vrije plek: kolom <c>, rij <r>")
2. "Top, the dashboard shifts down" (nl "Bovenaan, het dashboard schuift omlaag")
3. "Bottom, after <last widget>" (nl "Onderaan, na <laatste widget>")
4. "Choose column and row…" (nl "Kolom en rij kiezen…"): the drop outline of REQ-WDG-051 appears on the grid and moves
   with the arrow keys, Enter places, Escape goes back to the card, with the hint "Arrow keys choose, Enter places, Esc
   goes back to the card." (nl "Pijltjes kiezen, Enter plaatst, Esc terug naar de kaart.").

Each choice MUST put the widget where a drag to that spot would, into the draft, with the same set-up rule as
REQ-WDG-051. The menu is a WAI-ARIA menu; the computed spots MUST be in the item labels, so a screen reader reads
them.

#### Scenario: First free spot by keyboard

- **GIVEN** Femke tabs to the Calendar card in Add widget, and the first free spot for 4 by 3 is column 7, row 3
- **WHEN** she presses Enter
- **THEN** the menu "Add Calendar at" MUST open with "First free spot: column 7, row 3" first
- **AND** choosing it MUST add Calendar to the draft at column 7, row 3

#### Scenario: Choosing column and row

- **GIVEN** Femke chose "Choose column and row…" for Calendar
- **WHEN** she presses the right arrow twice and Enter
- **THEN** Calendar MUST be added to the draft two columns to the right of where the outline started

### Requirement: A placement can size its widget head note
The widget head note SHALL take its font size from `--cn-widget-head-note-font-size`, defaulting to 13px.

#### Scenario: Default
- **GIVEN** a placement that does not set the variable
- **THEN** the head note renders at 13px as before

### Requirement: A placement's header link can carry lead text
WidgetWrapper MUST hand `content.headerLink.lead`, in the reader's language, to the card as the header link's `lead`
when it is non-empty, and MUST leave the link object unchanged otherwise.

#### Scenario: Team strip
- GIVEN a placement with headerLink `{ label: "weekstart om 09:30 in kamer 3.08", href, placement: "header", lead: "Ruud Hofstede is teamleider · " }`
- WHEN it renders
- THEN the card header shows "Ruud Hofstede is teamleider ·" as text before the link

### Requirement: REQ-WDG-059 A widget's reported total shows after the title
When a widget's renderer reports a numeric `count` in its `header` event, the card SHALL draw that number right after
the card title. A later `header` payload without a numeric `count` SHALL remove it. The number SHALL take its look from
the `--cn-widget-count-*` variables (`background`, `padding`, `radius`, `color`, `font-size`, `font-weight`, `align`),
a small chip when none is set.

#### Scenario: list with headerCount
- GIVEN an object-list placement titled "Termijnen in gevaar" with `content.headerCount: true` and six matching records
- WHEN the page renders
- THEN the card head reads "Termijnen in gevaar" followed by "6"

#### Scenario: no count reported
- GIVEN a placement whose widget reports no `count`
- THEN the card head shows no number after the title

### Requirement: The first-screen renderers load while the app starts (REQ-WDG-053)

When the Workspace page carries its first dashboard load (`dashboardFirstLoad.active`), the renderers of the widgets
on the first screen (REQ-WDG-047) MUST be requested before the app's first render, from those placements, not only once
the dashboard view mounts. A renderer that is already loading or loaded MUST NOT be requested again. A page without a
carried dashboard requests nothing at start.

#### Scenario: A Workspace load

- **GIVEN** a Workspace page that carries the active dashboard
- **WHEN** launchpad-main starts
- **THEN** the renderer chunks of the widgets on the first screen are requested before the dashboard view mounts

@e2e exclude covered by src/utils/__tests__/firstViewport.spec.js 'starts the first-screen renderers of the dashboard the page carries' (vitest; src/main.js calls preloadFirstLoadRenderers before app.mount)

#### Scenario: A page without a carried dashboard

- **GIVEN** a page of launchpad-main that does not carry a dashboard (Marketplace, Reports)
- **WHEN** launchpad-main starts
- **THEN** no renderer chunk is requested at start

@e2e exclude covered by src/utils/__tests__/firstViewport.spec.js 'starts nothing without a carried dashboard' (vitest)

### Requirement: REQ-WDG-055 A widget can lie on the page ground

A placement with `styleConfig.surface` `ground` SHALL draw no card frame (no border, no corner radius, no background)
outside edit mode, also in the board look, while keeping its title. In edit mode it SHALL keep the card look.

#### Scenario: Board look

- **GIVEN** the board look and an announcements placement with `surface` `ground`
- **WHEN** the page renders outside edit mode
- **THEN** no hairline box stands around the title and the cards
@e2e exclude covered by src/components/__tests__/WidgetWrapper.chrome.spec.js 'drops the frame and body padding but keeps the title for styleConfig.surface "ground"' (vitest; an announcements placement on the ground is borderless and flush, with the title kept)

### Requirement: REQ-ATT-WHEN-001 An attention row's "when" is readable text
An attention widget SHALL draw the "when" column of an error row in the theme's error TEXT colour
(`--color-error-text`) and of a warning row in the warning TEXT colour (`--color-warning-text`), never in the status
background colours (`--color-error`, `--color-warning`), so the date meets WCAG 1.4.3 contrast on the card.

#### Scenario: urgent row on Nextcloud 34
- GIVEN an attention list in the list layout with an error row whose "when" reads "vandaag"
- WHEN it renders on Nextcloud 34 with the default theme
- THEN "vandaag" is drawn in #8A0000, not in #FFE7E7
@e2e exclude covered by src/components/Widgets/Renderers/__tests__/AttentionWidget.colours.spec.js 'draws a warning or error "when" in the severity text colour' (vitest; the rule is --color-error-text, which Nextcloud 34 sets to #8A0000)

#### Scenario: soon row
- GIVEN a warning row whose "when" reads "5 dec"
- THEN "5 dec" is drawn in the warning text colour (#664700 in the default theme)
@e2e exclude covered by src/components/Widgets/Renderers/__tests__/AttentionWidget.colours.spec.js 'draws a warning or error "when" in the severity text colour' (vitest; the rule is --color-warning-text)

### Requirement: REQ-ATT-PLAIN-001 An attention list can draw its rows as text
An attention widget with `content.layout: "list"` and `content.plainRows: true` SHALL draw each row's title in the main
text colour and its reason in the max-contrast colour, without underline, whatever colour the theme gives links.
Without `plainRows: true` the rows SHALL look as before.

#### Scenario: plain rows on
- GIVEN an attention placement with `layout: "list"` and `plainRows: true`
- WHEN it renders under a theme that colours and underlines every link
- THEN the titles are dark, the reasons grey, and nothing is underlined
@e2e exclude covered by src/components/Widgets/Renderers/__tests__/AttentionWidget.colours.spec.js 'draws plain rows with dark titles, grey reasons and no underline' (vitest; the rules beat a theme's !important link colours)

#### Scenario: option left out
- GIVEN an attention placement without `plainRows`
- THEN the widget has no `attention-widget--plain-rows` class and renders as before

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/AttentionWidget.spec.js 'draws plain rows only with plainRows true (REQ-ATT-PLAIN-001)' (vitest)

### Requirement: REQ-WDG-057 A placement can set its own header note
A placement's `content.headerNote` SHALL show right of the card title, where a widget's reported note (REQ-WDG-056)
shows. A note the widget reports SHALL take its place.

#### Scenario: configured note
- GIVEN a placement with `content.headerNote: "uit Dossiq en je agenda"` whose widget reports no note
- THEN the card head shows "uit Dossiq en je agenda" right of the title

#### Scenario: reported note wins
- GIVEN the same placement whose widget reports the note "3 open"
- THEN the card head shows "3 open"

@e2e exclude covered by src/components/__tests__/WidgetWrapper.headNote.spec.js 'lets a reported note take its place' (vitest)

### Requirement: A card can keep the height of its content

A placement whose `content.sizeToContent` is `true` SHALL, outside edit mode, take the height of its content instead
of its authored grid rows. A placement without it SHALL keep its authored rows.

#### Scenario: A short list keeps its own height

- **GIVEN** a placement six rows high with `content.sizeToContent` true whose list is three rows long
- **WHEN** the dashboard renders it in view mode
- **THEN** the card ends below its last row instead of at its sixth grid row

#### Scenario: Editing keeps the authored rows

- **GIVEN** the same placement
- **WHEN** the dashboard is in edit mode
- **THEN** the card takes its authored six rows

### Requirement: A card head can show its texts as written

A placement whose `content.headerTextAsWritten` is `true` SHALL show its title, subtitle and header link as written,
without the app's translation catalogue. A placement without it SHALL be translated as before.

#### Scenario: The title Mail stays Mail

- **GIVEN** a placement titled "Mail" with `content.headerTextAsWritten` true and a Dutch reader
- **WHEN** the dashboard renders it
- **THEN** the card title reads "Mail", not "E-mail"

### Requirement: REQ-WDG-054 A widget's link sits where its placement says

A placement's `content.headerLink` (`{ label, href, placement? }`) SHALL render at the foot of the card when
`placement` is missing or unknown, right of the title when it is `header`, and under the title when it is `title`.

#### Scenario: A link in the header

- **GIVEN** a placement with `content.headerLink` `{ "label": "Werkvoorraad", "href": "/index.php/apps/dossiq/", "placement": "header" }`
- **WHEN** the dashboard renders it
- **THEN** "Werkvoorraad" shows in the card header, right of the title, and not in the footer

#### Scenario: An existing link keeps its place

- **GIVEN** a placement with `content.headerLink` `{ "label": "Open agenda", "href": "/index.php/apps/calendar/" }`
- **WHEN** the dashboard renders it
- **THEN** "Open agenda" shows at the foot of the card, as before

### Requirement: REQ-WDG-058 A placement can lay its card out as one row
A placement with `content.singleRow: true` MUST render its card as one row (CnWidgetWrapper `singleRow`) and MUST show
the widget's header note right after the title. Without it the card MUST stay stacked with the note among the actions.

#### Scenario: Team strip (placement can lay its card out as one row)
- GIVEN the kvk registratie team strip with `singleRow: true`
- WHEN the people widget reports "11 collega's, 9 aanwezig"
- THEN the card is single-row and the note sits after the title, not among the actions

@e2e exclude covered by src/components/__tests__/WidgetWrapper.headNote.spec.js 'passes singleRow on and puts the note after the title, not among the actions' (vitest)

#### Scenario: Default (placement can lay its card out as one row)
- GIVEN a placement without `singleRow`
- THEN the card is stacked and the note sits among the header actions, as before

@e2e exclude covered by src/components/__tests__/WidgetWrapper.headNote.spec.js 'keeps the stacked card and the note among the actions by default' (vitest)

### Requirement: REQ-WDG-070 A section heading can carry a link and leave out its rule

A section heading placement with `content.link` holding a non-empty `label` and `href` SHALL draw that link at the
heading's right. With `content.showRule` `false` it SHALL NOT draw the rule under the heading. Its title and link
colours SHALL follow `--cn-widget-section-heading-color` and `--cn-widget-section-heading-link-color` when set. A
placement without these SHALL render as before.

#### Scenario: Heading with a link and no rule

- **GIVEN** a section heading "Snel naar" with link "Snelkoppelingen aanpassen" and `showRule` `false`
- **WHEN** the page renders
- **THEN** the link shows at the heading's right and no line shows under the heading

#### Scenario: Default unchanged

- **GIVEN** a section heading with only a title and a description
- **WHEN** the page renders
- **THEN** it shows the title, the description and the rule, in the main text colour, as before

### Requirement: REQ-WDG-056 A widget's header note shows right of the title

A widget card SHALL show the `note` of the last `header` event its widget emitted in the card header's actions area,
right of the title. An empty note or a payload without a string `note` SHALL clear it. A widget that emits no `header`
event SHALL render as before.

#### Scenario: The people widget reports presence

- **GIVEN** a people placement with `presenceSummary: true` and `presenceSummaryPlacement: 'header'`
- **WHEN** the widget emits `header` with note "9 of 11 present"
- **THEN** "9 of 11 present" shows in the card header right of the title

@e2e exclude covered by src/components/__tests__/WidgetWrapper.headNote.spec.js 'shows the note a widget reports in the header actions' (vitest)

#### Scenario: The note clears

- **GIVEN** a card showing a header note
- **WHEN** the widget emits `header` with no note
- **THEN** no note shows

@e2e exclude covered by src/components/__tests__/WidgetWrapper.headNote.spec.js 'clears the note on an empty or malformed payload' (vitest)

### Requirement: REQ-WDG-055 A placement can carry its own title icon

A placement whose `content.titleIcon` is a non-empty string SHALL show that icon (registry key, URL or SVG path) left of
the card title. A placement without one SHALL render as before.

#### Scenario: A card with its own icon

- **GIVEN** a placement with `content.titleIcon` `"Calendar"` and the title "Agenda"
- **WHEN** the dashboard renders it
- **THEN** a calendar icon shows left of "Agenda"

#### Scenario: A card without one

- **GIVEN** a placement without `content.titleIcon`
- **WHEN** the dashboard renders it
- **THEN** the card header is unchanged

### Requirement: A Nextcloud widget's items are asked on the API it serves

The widget metadata launchpad puts on `OCA.Dashboard.widgets` SHALL carry the
widget's `itemApiVersions` from the widget catalogue, so a board asks a
Nextcloud widget's items only on the items API that widget serves.

#### Scenario: Recommended files on a board

- **GIVEN** a board with the Recommendations app's widget as a list, and the catalogue saying `itemApiVersions: [1]`
- **WHEN** the board loads
- **THEN** its items are asked once, on `/apps/dashboard/api/v1/widget-items`, and not on v2

### Requirement: A widget can report its own card link (REQ-WDG-060)
A widget MAY report `link` (`{ label, href }`) in its `header` payload. The card MUST show it as its foot link when
the placement sets no `content.headerLink`; a placement's own link MUST win. A later payload without `link` MUST clear
a reported one.

#### Scenario: A reported link at the card foot
- GIVEN a placement without `headerLink` whose widget reports a link
- WHEN the card renders
- THEN the link sits at the card foot under a rule

@e2e exclude covered by src/components/__tests__/WidgetWrapper.headNote.spec.js 'makes the link a widget reports the card foot link' (vitest; the rule above the foot is the library card's footer)

#### Scenario: The placement link wins
- GIVEN a placement with its own `headerLink`
- WHEN its widget reports a different link
- THEN the card keeps the placement's link

@e2e exclude covered by src/components/__tests__/WidgetWrapper.headNote.spec.js 'keeps the placement link over a reported one, and clears a reported one on a payload without it' (vitest)

### Requirement: The reader menu follows the board order (REQ-WDG-061)

In view mode a card's action menu ("⋯") MUST list, in this order: the actions the
widget hands to the card's menu (such as an object list's Add with
`content.addPlacement: "menu"`), Refresh, Hide for me where the reader may hide the
widget, one separator, then Documentation, Request a feature and Report a bug.
Refresh MUST be offered on every card that shows the menu and MUST reload that
widget's content. The order follows the WidgetChrome board.

#### Scenario: A task list puts its Add first
@e2e exclude a component's menu order, no page of its own; covered by src/components/__tests__/WidgetWrapper.menuOrder.spec.js::WidgetWrapper reader menu order lists widget actions, Refresh, Hide for me, a separator, then the help items (vitest), which puts the widget's own "Nieuwe taak" action first and runs its handler on a click

- **GIVEN** the Mijn taken widget with `allowCreate: true` and `addPlacement: "menu"`
- **WHEN** the reader opens its ⋯ menu
- **THEN** the first item MUST be "Nieuwe taak", followed by Refresh
- **AND** choosing "Nieuwe taak" MUST open the create form

#### Scenario: Every card offers Refresh and the help items

- **GIVEN** a weather widget on a shared dashboard
- **WHEN** the reader opens its ⋯ menu
- **THEN** it MUST list Refresh, Hide for me, a separator, Documentation, Request a feature and Report a bug, in that order

@e2e exclude covered by src/components/__tests__/WidgetWrapper.menuOrder.spec.js 'lists widget actions, Refresh, Hide for me, a separator, then the help items' and 'offers Refresh and Request a feature on a card that is not the people widget' (vitest), and checked live on Nextcloud 35 on 25 Dec 2026 (ConductionNL/nextcloud-vue#3663)

### Requirement: Add widget is the shared widget picker (REQ-WDG-071)

Launchpad's Add widget window SHALL be nextcloud-vue's `CnWidgetPicker`, its drop outline `CnWidgetDropOutline` and its miniatures `CnWidgetMiniature`. Launchpad SHALL NOT keep its own copy of these components. Launchpad's stores SHALL supply the catalogue as cards, with launchpad's kinds (All, Content, Tiles and links, Layout, People, Data and charts, From other apps, Office) and its sections ("Widgets from Launchpad", "From other Nextcloud apps"). A click SHALL select a card, and Add widget or a double click SHALL place it at the first free spot, as the shared picker does for every host (nextcloud-vue REQ-SWG-004). Placing SHALL stay launchpad's: a card the picker hands back with `add` SHALL be placed in the edit draft (REQ-EDIT-001) as before, and nothing SHALL be stored until Save.

#### Scenario: The window is the shared component
- **GIVEN** Pieter edits My workspace
- **WHEN** he chooses Add widget
- **THEN** the dialog in the document is `CnWidgetPicker` with the kicker "My workspace"
- **AND** launchpad's source holds no `WidgetPickerModal`, `DropOutline` or `WidgetMiniature` component

#### Scenario: A click and Add widget place at the first free spot
- **GIVEN** Pieter edits My workspace with Add widget open, and the first free spot for 4 by 3 is column 7, row 3
- **WHEN** he clicks the Calendar card and chooses Add widget
- **THEN** the draft holds a Calendar placement at column 7, row 3, and nothing is stored until he saves

### Requirement: Launchpad's own parts of the window enter through slots (REQ-WDG-072)

The assistant line (REQ-WDG-045) SHALL be launchpad's content in the picker's `#before-search` slot. The App or link tile form (REQ-WDG-040) SHALL be launchpad's `TileEditor` in the `#card-form` slot, opened by the App or link tile card. "Can't find your app?" SHALL be launchpad's content in the `#after-sections` slot. Each SHALL behave as its requirement says today.

#### Scenario: The assistant line still proposes a card
@e2e tests/e2e/widgets-picker-assistant.spec.ts
- **GIVEN** the server has a text-to-text assistant
- **AND** Pieter opens Add widget on My workspace
- **WHEN** he describes "where I handle my cases" and asks
- **THEN** the line above the search proposes the app tile Case system with one sentence why
- **AND** Place it like this opens the App or link tile form inside the window with Case system ticked
- **AND** adding from that form places a one-cell tile for Case system in the draft

#### Scenario: The tile form opens inside the window
- **GIVEN** Add widget is open on Tiles and links
- **WHEN** Pieter chooses App or link tile
- **THEN** the tile form shows inside the window under "Tiles and links / App or link tile"
- **AND** its back button shows the cards again

### Requirement: Every Add widget behaviour survives the move (REQ-WDG-073)

After the move, REQ-WDG-010, REQ-WDG-028, REQ-WDG-040, REQ-WDG-041, REQ-WDG-043, REQ-WDG-045, REQ-WDG-048, REQ-WDG-049, REQ-WDG-051 and REQ-WDG-052 SHALL hold unchanged. The Playwright journeys that cover them (`widgets-picker.spec.ts`, `widgets-picker-board-sync.spec.ts`, `widgets-picker-assistant.spec.ts`, `widget-picker-miniatures.spec.ts`, `drag-widget-onto-grid.spec.ts`, `add-widget-modal.spec.ts`, `more-menu-add-widget.spec.ts`) SHALL pass without a change to what they assert.

#### Scenario: Dragging Calendar still lands in the draft
@e2e tests/e2e/drag-widget-onto-grid.spec.ts
- **GIVEN** Femke edits Mijn werkplek with Add widget open, and column 7, row 3 is free for 4 by 3 cells
- **WHEN** she drags the Calendar card over column 7, row 3 and drops it
- **THEN** the window had collapsed to the tray during the drag, and the grid showed "Calendar goes here"
- **AND** the draft holds Calendar at column 7, row 3, 4 wide and 3 high, and the window is back

#### Scenario: A role still cannot add what it may not
- **GIVEN** the role Employee may not add Embedded page
- **WHEN** an employee opens Add widget
- **THEN** the Embedded page card is grey, says "Not allowed for your role" and cannot be chosen or dragged

#### Scenario: Add at… by keyboard still works
- **GIVEN** Femke tabs to the Calendar card, and the first free spot for 4 by 3 is column 7, row 3
- **WHEN** she presses Enter and chooses the first item
- **THEN** the menu read "Add Calendar at" with "First free spot: column 7, row 3" first
- **AND** the draft holds Calendar at column 7, row 3

## Non-Functional Requirements

- **Performance**: GET /api/widgets MUST return within 1 second even with 50+ registered widgets. Widget item fetching SHOULD be parallelized across widget types.
- **Compatibility**: The system MUST support both Nextcloud Dashboard Widget API v1 (`IAPIWidget`) and v2 (`IAPIWidgetV2`) without requiring widget developers to make changes.
- **Data integrity**: Deleting a dashboard MUST cascade-delete all its widget placements. Deleting a widget placement MUST cascade-delete its conditional rules.
- **Accessibility**: Widget placements MUST be navigable via keyboard in the grid. Each widget MUST have an accessible label derived from customTitle or the widget's default title.
- **Localization**: Widget titles from Nextcloud are pre-localized. Custom titles and error messages MUST support English and Dutch.

### Current Implementation Status

**Fully implemented:**
- REQ-WDG-001 (Discover Available Widgets): `WidgetService::getAvailableWidgets()` calls `IManager::getWidgets()`, formats via `WidgetFormatter::format()`, sorts by order.
- REQ-WDG-002 (Fetch Widget Items): `WidgetService::getWidgetItems()` via `WidgetItemLoader::loadItems()`. Supports v1 and v2 APIs.
- REQ-WDG-003 (Add Widget to Dashboard): `PlacementService::addWidget()` with defaults: gridWidth/gridHeight 4, isCompulsory 0, isVisible 1, showTitle 1.
- REQ-WDG-004 (Update Widget Placement): `PlacementService::updatePlacement()` via `PlacementUpdater::applyGridUpdates()`, `applyDisplayUpdates()`, and `TileUpdater::applyTileUpdates()`.
- REQ-WDG-005 (Remove Widget from Dashboard): `PlacementService::removePlacement()` with permission check via `canRemoveWidget()`.
- REQ-WDG-006 (Widget Placement Visibility): `isVisible` flag + `ConditionalService::isWidgetVisible()`.
- REQ-WDG-007 (Widget Sort Order): `sortOrder` field exists with default 0.
- REQ-WDG-008 (Batch Update): Via `DashboardService::applyDashboardUpdates()` with `placements` array.
- REQ-WDG-009 (Rendering Architecture): `DashboardGrid.vue` -> `WidgetWrapper.vue` -> `WidgetRenderer.vue` chain. `TileWidget.vue` for tile placements.
- REQ-WDG-010 (Widget Picker): `WidgetPicker.vue` component exists.
- REQ-WDG-011 (Widget Style Editor): `WidgetStyleEditor.vue` component exists.
- REQ-WDG-015..017 (Right-click context menu, auto-close, position constraints): `WidgetContextMenu.vue` + `useGridManager.js` composable; wired in `Views.vue` via `DashboardGrid`'s `widget-right-click` event.
- REQ-WDG-023 (Registry completeness CI guard): `src/constants/__tests__/widgetRegistry.completeness.spec.js` asserts EXPECTED_TYPES matches `widgetRegistry` keys exactly, every entry surfaces in `listWidgetTypes()` with non-null form + renderer, and every entry carries displayName + defaultContent + icon.

**Not yet implemented:**
- REQ-WDG-003 grid bounds validation: No server-side validation for gridX + gridWidth <= gridColumns.
- REQ-WDG-003 widgetId validation: No check against registered Nextcloud widgets.
- REQ-WDG-003 custom title/styleConfig on creation: Only position params in addWidget; custom fields require subsequent PUT.
- REQ-WDG-005 cascade-delete conditional rules: Not explicitly handled by `removePlacement()`.
- REQ-WDG-007 auto-assign sort order: New placements always get sortOrder 0.
- REQ-WDG-008 transactional rollback: No explicit transaction on batch position updates.

### Standards & References
- Nextcloud Dashboard Widget API: `OCP\Dashboard\IManager::getWidgets()`, `OCP\Dashboard\IWidget`, `OCP\Dashboard\IAPIWidget` (v1), `OCP\Dashboard\IAPIWidgetV2` (v2)
- Nextcloud Widget Item format: title, subtitle, link, iconUrl (from `IWidgetItem`)
- WCAG 2.1 AA: Widget labels via customTitle or default widget title for screen readers
- WAI-ARIA: Widget placements should have appropriate landmark roles for keyboard navigation

### REQ-WDG-024: Widget formatter envelope contract

The system MUST format every Nextcloud `IWidget` into a canonical envelope via `WidgetFormatter::format()`. The envelope MUST include the base fields (`id`, `title`, `order`, `iconClass`, `iconUrl`, `widgetUrl`, `itemIconsRound`, `itemApiVersions`, `reloadInterval`, `buttons`) and MUST conditionally enrich them based on which Nextcloud capability interfaces the widget implements:

- `IIconWidget` → populate `iconUrl` via `getIconUrl()`
- `IAPIWidget` → append `1` to `itemApiVersions`
- `IAPIWidgetV2` → append `2` to `itemApiVersions`
- `IButtonWidget` → populate `buttons[]` via `getWidgetButtons($userId)`, each button serialized as `{type, text, link}`
- `IOptionWidget` → set `itemIconsRound` from `getWidgetOptions()->withRoundItemIcons()`
- `IReloadableWidget` → set `reloadInterval` from `getReloadInterval()`

Widgets that implement none of the optional capability interfaces MUST receive the base envelope unchanged (`itemApiVersions: []`, `buttons: []`, `reloadInterval: 0`, `iconUrl: null`, `itemIconsRound: false`).

#### Scenario: Format a basic widget with no optional capabilities

- GIVEN an `IWidget` that does not implement any of the optional capability interfaces
- WHEN `WidgetFormatter::format($widget, $userId)` is called
- THEN the result has `itemApiVersions: []`, `buttons: []`, `reloadInterval: 0`, `iconUrl: null`, `itemIconsRound: false`
- AND the result still includes the base `id`, `title`, `order`, `iconClass`, `widgetUrl` from the widget
@e2e exclude a PHP formatter contract over mock IWidget implementations, no browser surface; pinned by tests/Unit/Service/WidgetFormatterTest.php::testPlainWidgetGetsTheBaseShapeWithDefaults

#### Scenario: Format a widget that implements both API versions

- GIVEN an `IWidget` that implements both `IAPIWidget` and `IAPIWidgetV2`
- WHEN `WidgetFormatter::format($widget, $userId)` is called
- THEN the result has `itemApiVersions: [1, 2]` (in declaration order, V1 first)
@e2e exclude a PHP formatter contract over mock IWidget implementations, no browser surface; pinned by tests/Unit/Service/WidgetFormatterTest.php::testApiVersionsListV1ThenV2

#### Scenario: Format a button widget includes per-button serialization

- GIVEN an `IButtonWidget` whose `getWidgetButtons($userId)` returns two buttons (Add: `link=/add`, Settings: `link=/settings`)
- WHEN `WidgetFormatter::format($widget, $userId)` is called
- THEN `result.buttons` is `[{type: 'Add', text: '...', link: '/add'}, {type: 'Settings', text: '...', link: '/settings'}]`
@e2e exclude a PHP formatter contract over mock IButtonWidget implementations, no browser surface; pinned by tests/Unit/Service/WidgetFormatterTest.php::testButtonsAreAskedForTheUserAndFlattened

### REQ-WDG-025: Widget item loader strategy

The system MUST load widget items via `WidgetItemLoader::loadItems()`, which accepts a map of registered widgets, a user ID, a list of widget IDs to load, and a per-widget item limit (default 7). For each requested widget ID:

- If the widget is NOT in the registered-widgets map, the loader MUST silently skip it (no entry in the result)
- If the widget implements `IAPIWidgetV2`, the loader MUST use the V2 API (`getItemsV2(userId, since: null, limit)`)
- Else if the widget implements `IAPIWidget`, the loader MUST fall back to the V1 API (`getItems(userId, since: null, limit)`)
- Else the loader MUST return the empty-default envelope `{items: [], emptyContentMessage: '', halfEmptyContentMessage: ''}` for that widget ID

The result MUST be keyed by widget ID and MUST contain one entry per non-skipped widget ID.

#### Scenario: Loader skips unknown widget IDs silently

- GIVEN a registered-widgets map containing only `widget-a`
- WHEN `loadItems($widgets, $userId, ['widget-a', 'widget-unknown'], 7)` is called
- THEN the result contains exactly one key `'widget-a'` (no entry for `'widget-unknown'`)
@e2e exclude a PHP loader contract over mock widgets, no browser surface; pinned by tests/Unit/Service/WidgetItemLoaderTest.php::testUnknownIdsAreSkippedAndOnlyRequestedWidgetsLoad

#### Scenario: V2-capable widget uses V2 API

- GIVEN a widget that implements both `IAPIWidget` and `IAPIWidgetV2`
- WHEN the loader processes that widget
- THEN `getItemsV2()` is called (V1 API is NOT called)
@e2e exclude which PHP interface method the loader calls is not observable over HTTP; pinned by tests/Unit/Service/WidgetItemLoaderTest.php::testV2IsPreferredWhenTheWidgetImplementsBoth

#### Scenario: Non-API widget gets empty-default envelope

- GIVEN a widget that implements neither `IAPIWidget` nor `IAPIWidgetV2`
- WHEN the loader processes that widget
- THEN the entry for that widget ID is `{items: [], emptyContentMessage: '', halfEmptyContentMessage: ''}`
@e2e exclude needs a registered widget implementing neither item API, which the CI instance cannot be given; pinned by tests/Unit/Service/WidgetItemLoaderTest.php::testWidgetWithoutItemApiGetsAnEmptyEntry

### REQ-WDG-026: Widget item serialization and empty-content messaging

The system MUST serialize widget items via `WidgetItem::jsonSerialize()` (both V1 and V2 APIs). The V2 API MUST additionally surface `emptyContentMessage` and `halfEmptyContentMessage` from the `WidgetItems` collection getter. The V1 API MUST set both messages to the empty string (the V1 contract does not provide them).

#### Scenario: V2 serializes items and empty-content messages

- GIVEN a V2 widget returning two items + empty message `'No items'` + half-empty message `'Almost empty'`
- WHEN the loader processes that widget
- THEN the entry has `items: [<2 serialized items>], emptyContentMessage: 'No items', halfEmptyContentMessage: 'Almost empty'`
@e2e exclude needs a V2 widget with fixed items and messages, which the CI instance cannot be given; pinned by tests/Unit/Service/WidgetItemLoaderTest.php::testV2WidgetReturnsSerializedItemsAndMessages

#### Scenario: V1 serializes items and returns empty messages

- GIVEN a V1 widget returning three items
- WHEN the loader processes that widget
- THEN the entry has `items: [<3 serialized items>], emptyContentMessage: '', halfEmptyContentMessage: ''`
@e2e exclude needs a V1 widget with fixed items, which the CI instance cannot be given; pinned by tests/Unit/Service/WidgetItemLoaderTest.php::testV1WidgetReturnsSerializedItemsWithEmptyMessages

#### Notes (REQ-WDG-024..026)

- `applyButtons` reaches into the widget impl per-user; button visibility is a widget-impl concern, not the formatter's. The REQ documents the call site, not the underlying permission model.
- Loader's silent-skip of unknown widget IDs means callers cannot distinguish "widget returned no items" from "widget not registered". Future tightening (e.g. return a `null` sentinel for skipped IDs) is deferred — would be a breaking API change.
- The V1/V2 empty-message asymmetry is inherent in the Nextcloud `IAPIWidget` contract; V1 callers will always see `emptyContentMessage: ''`. The frontend already special-cases the empty string.

### Requirement: A Nextcloud widget whose app is missing is left out outside edit mode (REQ-WDG-074)

Outside edit mode, an `nc-widget` placement whose `content.widgetId` is not in the reader's widget catalogue (the `widgets` the page carries, from `IManager::getWidgets()` after the role allow-list) MUST NOT be shown: its app is not installed or not enabled, or the reader may not see it, so the card could only say that it is unavailable (#3439). The widgets of the same row (same `gridY` and `gridHeight`, side by side without gaps) MUST then widen in proportion to fill the row's width. A catalogue that is empty counts as unknown: nothing is left out. In edit mode the placement MUST stay, with its message, so whoever edits can remove it. The first-paint shell MUST leave out and widen the same way, so the card never shows on load. A screen link, a kiosk playlist and a public link have no signed-in reader: they MUST leave out and widen the same way an `nc-widget` whose widget the instance's registry (`IManager::getWidgets()`) does not list, so the screen still matches the page (REQ-KIOSK-001).

#### Scenario: The start page without Mail

- GIVEN the start page's "At work today" row holds Unread mail (`mail-unread`), Calendar today and Pick up where you left off, each 4 of 12 columns
- AND the Mail app is not installed
- WHEN a person opens the start page
- THEN Unread mail MUST NOT be shown
- AND Calendar today and Pick up where you left off MUST each take 6 of 12 columns

#### Scenario: The canteen screen without Mail

- GIVEN a dashboard with Unread mail (`mail-unread`) and a label beside it in one row, and an active screen link
- AND the Mail app is not installed
- WHEN a screen opens `/apps/launchpad/kiosk/{token}` without a login
- THEN Unread mail MUST NOT be shown and the label MUST widen to fill the row, as on the dashboard page

#### Scenario: Edit mode keeps the missing widget

- GIVEN the same start page
- WHEN an editor turns on edit mode
- THEN Unread mail MUST be shown, saying its app is not available, so it can be removed
