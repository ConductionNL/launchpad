# clock-weather-widgets Delta

## ADDED Requirements

### Requirement: REQ-CLOCK-004 A digital clock can carry a caption and hide its seconds

A digital clock MUST draw `content.caption`, when it is not blank, as a line above the time inside the card, followed by
the timezone it shows (" · Europe/Amsterdam"), and MUST then read from the top left. With `content.showSeconds: false`
the time MUST show hours and minutes only. The clock form MUST offer both and MUST persist them only when they differ
from the default (no caption, seconds shown), so a plain digital clock keeps the REQ-CLOCK-002 shape.

#### Scenario: LpDemoKcc clock
- GIVEN a digital clock with `{ hourFormat: "24h", timezone: "Europe/Amsterdam", caption: "Nu", showSeconds: false }`
- WHEN the widget renders
- THEN the card shows "Nu · Europe/Amsterdam" above the time as HH:MM and the date under it

#### Scenario: Plain digital clock
- GIVEN a digital clock without `caption` and `showSeconds`
- WHEN the author saves the form unchanged
- THEN the content MUST persist as `{ style, hourFormat, timezone, showDate }`
- AND the time MUST keep its seconds
