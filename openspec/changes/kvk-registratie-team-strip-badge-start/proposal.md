# kvk registratie team strip: initials right after the presence line

## Why
Board kvk/LpStart: the first initials badge starts at x 496, 18px after "11 collega's, 9 aanwezig"; live it started at
x 548 because the single-row title group grew into the free space. The board's card padding is 18px 22px (live 14px)
and its presence line is 14px (live 13px).

## What changes
- Generic: the widget head note (`launchpad-widget__head-note`) reads `--cn-widget-head-note-font-size` (default 13px).
- Generic (nextcloud-vue #2722, release after 2.307.0): `--cn-widget-single-row-title-grow` (default 1).
- KvK config only (kvk-boards seed, "Team registratie Utrecht"): title grow 0, body offset -6px (the people widget's
  8px inset minus the board's 16 + 8 - 6), padding 18px 22px, head note 14px.
