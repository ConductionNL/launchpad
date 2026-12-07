## MODIFIED Requirements

### Requirement: REQ-HDR-009 Height presets and responsive sizing

The header banner MUST fill its grid cell, so its height is flexible: the author resizes it in the grid like any other widget (Ruben, 21 Nov 2026, following the product). The four height presets (small 120px, medium 200px, large 320px, xlarge 480px; medium when unset) only set the starting height of a header when it is added, as the number of grid rows that preset needs. A new header defaults to the full dashboard width.

#### Scenario: The banner fills its cell

- GIVEN two header placements of 3 and 6 grid rows
- WHEN the dashboard renders
- THEN each banner MUST be as tall as its own grid cell
- AND the 6-row banner MUST be taller than the 3-row one, whatever height preset either carries

#### Scenario: A preset sets the starting height

- GIVEN the author adds a header with height preset "small"
- WHEN the placement is created
- THEN its gridHeight MUST be the number of grid rows 120px needs (2 rows of 68px)

#### Scenario: Default grid sizing for header widget

- GIVEN a header widget is added to a dashboard
- WHEN the placement is created
- THEN gridWidth MUST default to the full dashboard width (gridColumns value)
- AND gridHeight MUST be auto-calculated from the height preset and grid row size
