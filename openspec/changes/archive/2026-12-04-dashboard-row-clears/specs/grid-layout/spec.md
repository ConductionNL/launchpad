## ADDED Requirements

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

#### Scenario: other dashboards are unchanged
- GIVEN a dashboard with no placement that sets `content.clear`
- WHEN it is shown
- THEN its layout is the same as before this change
