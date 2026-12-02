# The title widget's figures can always stand under the text

## Why
Board kvk/LpTeamLead draws the greeting band with the date line, greeting and sentence, and under them, at the left, a
row of figure tiles. Its sentence is short enough that text and figures fit side by side at 1440, so `figuresWrap`
(which wraps only when they do not fit) keeps the figures beside the text. compdiff kvk-LpTeamLead 20261202-0756: the
greeting sits 40px too low (titleY 175 vs 135), the band card and the "3,4" figure tile do not pair.

## What changes
- `content.figuresBelow: true` on a title placement with figures: the figures always form a row of their own under the
  text, at its left; the page's controls (More) stay in a column at the top right; `--lp-title-figures-below-gap`
  (20px) is the gap between text and figures. It wins over `figuresWrap`. Without it nothing changes (Zuiddrecht,
  La Frankendesk and the other kvk dashboards keep today's layout).
- `data/demo-seed/kvk-boards.json`, dashboard `teamleider`: the title sets `figuresBelow: true`.
