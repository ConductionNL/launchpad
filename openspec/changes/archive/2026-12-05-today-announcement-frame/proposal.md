# Proposal: a placement can wear the announcement frame without a read gate

## Why
Board LpToday (zuiddrecht, and baarn with `&ds=baarn`) draws the Woo announcement in the top right as one card: a 4px
primary bar on its left edge, 24px/20px inset, an "Announcement" chip in the primary tint with the meta beside it, and a
17px title. Since launchpad#3504 that slot is an announcements widget (no read gate), so it lost the frame that only a
placement asking for an acknowledgement wears (REQ-ACK-011), and the announcement inside draws its own bordered box
12px in. compdiff zuiddrecht-baarn run 47494320388 flags that card 11 times (bar absent, width -38, padding, title
21/600 vs 17).

## What changes
- WidgetWrapper: a placement whose content sets `frame: "announcement"` wears the announcement frame
  (`launchpad-widget--announcement`) and `launchpad-widget--announcement-flat`. Without the key nothing changes.
- Board look CSS: inside a flat announcement frame the announcement card draws no box (no padding, border, corner or
  ground), starts 16px from the top, its category is a chip in `--color-primary-element-light`, the date beside it, and
  its title is 17px on a 1.3 line.
- zuiddrecht seed: Today's announcement placement sets `frame: "announcement"`.

## Impact
Opt-in by placement content; every other placement, house style and demo is unchanged. Zuiddrecht and the Baarn style
read the same seed and both move toward the same LpToday board. Title weight and colour stay the house style's.
