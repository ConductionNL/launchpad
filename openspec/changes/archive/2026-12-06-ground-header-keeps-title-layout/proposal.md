# A ground header keeps its title layout when it becomes the title widget

## Why
A greeting header on the page ground (`widgetId: header`, `content.ground: true`) is turned into the title
widget by `TitlePlacementService::convertGroundHeader` (REQ-TTL-008). That conversion keeps the greeting, date,
week and emblem switches but drops the title layout numbers the title widget understands: `inlineInset`,
`blockOffset` and `textGap`. A seed that sets them on its header (the zuiddrecht Start dashboard, board LpStart:
`blockOffset: -16`, `textGap: 6`) saw no effect: the measured title stayed at y 118.9 against the board's 103.

## What changes
- `convertGroundHeader` carries `inlineInset`, `blockOffset` and `textGap` over when they are numbers. Anything
  else is dropped, as before. The title widget keeps its own range checks.
- Neutral for every dashboard whose header does not set these keys (all of them except the zuiddrecht Start).
