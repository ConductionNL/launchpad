---
kind: spec
depends_on: []
chain: []
---

# Proposal: showcase-boards-on-the-pitch

## Why

REVIEW-LAUNCHPAD item 67. Ruben's decisions of 29 November 2026 (design-system #1253 to #1256): the LpDemo boards and
LpIntranet draw an app tile one column wide and two rows high, 141 x 120 px at 1920 and 100 x 120 px at 1440, filling
its cell on the 52 + 16 px pitch. Live, an icon-only tile was a square that took the cell's height (120 x 120), so the
boards' tiles never paired. The pixel rounds also showed the dashboard title 24 px in from the cell's edge, the grid 4 px
higher than the boards' 20 px under the top bar, and a text card's first line 2 px lower than LpIntranet draws it.

## What changes

In `tiles`:

- **REQ-ICT-001 (modified)**: an icon-only tile fills its grid cell on a desktop; on a phone it stays a square
  (LpMobiel), and a dashboard that fills the screen keeps square cells (LpVandaag). The glyph is 48 px, at most about
  half the tile's shorter side.

Not spec-bound (styling to the boards): the title widget sits on its cell's edge outside edit mode, the grid starts
20 px under the top bar, a text card's first line stands 10 px under its title.
