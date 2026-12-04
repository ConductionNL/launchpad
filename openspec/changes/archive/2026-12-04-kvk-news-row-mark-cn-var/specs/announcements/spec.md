## MODIFIED Requirements

### Requirement: Compact announcements can draw marked rows (REQ-ANN-013)
With `itemLayout: 'marked'` each row SHALL start with a straight 4px bar in `--cn-announcements-row-mark-color`, else
`--announcements-row-mark-color`, else the primary colour. A placement sets the colour through `styleConfig.cssVars`.

#### Scenario: a placement colours the bar
- GIVEN a compact announcements placement with `itemLayout: 'marked'`
- AND `styleConfig.cssVars` `{"--cn-announcements-row-mark-color": "#ff9300"}`
- WHEN the widget renders
- THEN each row's bar is #ff9300

#### Scenario: no colour set
- GIVEN the same placement without the variable
- THEN each row's bar has the primary colour
