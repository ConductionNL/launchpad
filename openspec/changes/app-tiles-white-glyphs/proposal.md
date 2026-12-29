# App tiles on the start page use white glyphs on coloured tiles

## Why
On the Zuiddrecht demo the start page did not match board LpToday: next to the welcome banner the Conduction and
Nextcloud tiles showed a white glyph on their colour, but the Sendent tile showed a pink and orange S. The shipped
`img/sendent-mark-white.svg` carries Sendent's press kit PNG as is, and in that PNG only the wordmark is white: the S is
in colour. Story ConductionNL/launchpad#5015, from the board comparison of 28 Dec 2026 (epic ConductionNL/.github#1298).

## What changes
- `img/sendent-mark-white.svg` draws the PNG through an SVG filter that keeps each pixel's opacity and paints it white.
  The mark keeps its shape and proportion; only its colour changes. Every place that names the file (the default
  bundle, the demo seeds, the restyle repair) shows the white S without a data change.
- REQ-DWB-007 no longer says the Sendent mark keeps its colour, and gains a scenario that the mark draws white.
- `DashboardServiceWidgetSeedsTest` checks that each brand tile icon paints only white, including an embedded picture.

## Out of scope
The Sendent tile's background colour per seed, the footer logo in the More menu (`sendent-logo-white.svg`, which keeps
the brand's coloured S), and app-mode tiles, which already draw their app icon as a white mask.
