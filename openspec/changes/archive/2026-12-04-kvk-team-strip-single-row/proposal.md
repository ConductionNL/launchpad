# Proposal: kvk-team-strip-single-row

## Why
Board kvk/LpStart draws the team strip as ONE row: "Team registratie Utrecht", "11 collega's, 9 aanwezig", a row of
initials, and at the far end "Ruud Hofstede is teamleider · weekstart om 09:30 in kamer 3.08". Live stacks the initials
on a second row under the header, with the presence line among the header actions.

## What changes
- Generic: a placement's `content.singleRow: true` passes nextcloud-vue CnWidgetWrapper `singleRow` (nextcloud-vue
  #2677): title group, body and header actions in one row. In such a card the widget's header note sits right after the
  title (title-meta) instead of among the actions. Default off: every other card is unchanged.
- kvk seed: the registratie team strip sets `singleRow: true` and `--cn-widget-single-row-padding: 18px 22px`,
  `--cn-widget-single-row-gap: 16px`, `--cn-widget-single-row-body-offset: 2px` (board: avatars 8px in, first one -6px).
- Renders once launchpad's lock carries a nextcloud-vue release with #2677.
