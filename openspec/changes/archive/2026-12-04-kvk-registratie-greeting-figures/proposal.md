# The registratie greeting band: one-line figure tiles and the board's height

## Why
compdiff kvk-LpStart 20261202-1215 (launchpad 415c221): the greeting sits at y 141 (board 135) and the four figures are
128px tiles whose captions wrap to two lines (board: 162px tiles, one-line captions, 77px high). The title widget
centres its text and figures in the cell, so a shorter block moves the greeting further down; there is no way to move
the centred block up.

## What changes
- TitleWidget: `content.blockOffset` (px, -32 to 32) moves the centred text and figures up (negative) or down, by
  padding the other end of the placement twice the offset. Default none: every other placement is unchanged.
- `data/demo-seed/kvk-boards.json`, dashboard `registratie`: title `figureLinesOneLine: true` and
  `styleConfig.cssVars["--cn-header-figure-min-width"] = "162px"` (the teamleider page's existing options), and
  `blockOffset: -12` (the 6px the greeting is low today plus the 6px the shorter tiles add).

Zuiddrecht, La Frankendesk and the other kvk dashboards are unchanged: the new option defaults to today's behaviour.
