# The kvk registratie page in its board's column proportions

## Why
Board kvk/LpStart sets its first row as 1.2fr / 1fr / 1fr ("Vandaag eerst" wider than "Mijn werkvoorraad" and
"Agenda") and its news row as 2fr / 1fr. On launchpad's 12 columns the seed drew 4/4/4 and 8/4, so compdiff measured
"Vandaag eerst" 44px too narrow and the other two 30px too wide. The team strip on the board is a plain card (hairline
top, 8px corners, 16px title), not a widget card with the orange line.

## What changes
- Data only, in `data/demo-seed/kvk-boards.json` (dashboard `registratie`): `gridColumns` 48, the first row 18/15/15
  (6:5:5, the board's 1.2:1:1), the news row 32/16 (2:1), the full-width rows 48, the two "Snel naar" link rows 24 each.
- The team strip placement carries `styleConfig.cssVars` (`--cn-widget-accent-width: 1px`, accent colour
  `var(--color-border)`, `--cn-widget-radius: 8px`, `--cn-widget-title-size: 16px`), the per-widget properties
  thematiq's kvk set already reads (thematiq #2439, nextcloud-vue #2626).

No code change: a dashboard's column count and a placement's styleConfig are existing, generic options.
