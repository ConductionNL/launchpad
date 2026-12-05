# The title keeps the emblem beside it

## Why
The Today and Start boards (LpToday, LpStart, in the Zuiddrecht and the Baarn style) draw the organisation's arms
left of the page title. The demo seed asks for it on the ground greeting header (`emblem: true`), but the title
widget conversion (REQ-TTL-008) turns that header into the title widget and drops the key, and the title widget
cannot draw an emblem. So no style shows its arms there (compdiff LpToday: titleX 28 live against 85 to 96 on the
boards).

## What changes
- `TitlePlacementService::convertGroundHeader` carries `emblem` (true or a URL) over to the title's content.
- The title widget draws `content.emblem` left of its text, 52px high and 16px before the text: `true` draws the
  theme's `--nldesign-emblem-url`, a URL draws that image; left out when the theme names no emblem, without the
  key and at one row high.

Generic: any dashboard title can carry an emblem; without the key nothing changes. The demos configure it in
their seed (`emblem: true` on Today's header), the house style in its token set (`--nldesign-emblem-url`).
