# A widget's reported total shows after the card title

## Why
Live check of kvk/LpTeamLead (ruud.hofstede, development 4214cda with nextcloud-vue 2.289.0): "Termijnen in gevaar" sets
`content.headerCount: true` (#3056, change kvk-team-lead-termijnen-count) and nextcloud-vue's CnObjectListWidget now
reports the total in its `header` event (`count`, nextcloud-vue #2668). The card still read only "Termijnen in gevaar":
launchpad's WidgetWrapper kept the event's `note` (REQ-WDG-056) and dropped `count`, so the board's "Termijnen in
gevaar 6" could never appear. nextcloud-vue's own dashboard page draws the count; launchpad's wrapper did not.

## What changes
- WidgetWrapper keeps the `count` of a renderer's `header` event and draws it in the card head's title-meta slot,
  right after the title (`data-testid="widget-head-count"`). A payload without a number clears it.
- The chip reads the same `--cn-widget-count-*` variables as nextcloud-vue's dashboard page (background, padding,
  radius, colour, font size and weight, align), so a placement's `styleConfig.cssVars` can draw it as plain text, as
  the kvk seed already does.

Generic; no widget reports a count unless its placement asks (`headerCount: true`), so no other dashboard changes.
