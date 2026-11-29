## MODIFIED Requirements

### Requirement: Cell geometry constants (REQ-GRID-012)

The grid MUST be initialised with `cellHeight: 68` (px) and `margin: 8` (px), so a card of `h` rows is `68h - 16` px tall and two cards sit 16 px apart: the 52 px rows and 16 px gap the boards draw (LpVandaag, LpKiosk, the LpDemo boards). These constants MUST live in a single shared module exported from the grid composable, not duplicated in component templates. The first paint, the drop outline and the first-viewport check MUST use the same row. The kiosk screen grid MUST draw 52 px rows with a 16 px gap, and the share and embed grids MUST give every row at least 52 px with a 16 px gap.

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
