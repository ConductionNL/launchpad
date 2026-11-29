# Proposal: grid-row-pitch-follows-the-boards

## Why

The boards are the UI canon. LpVandaag, LpKiosk and every LpDemo board draw the dashboard grid with 52 px rows and
16 px between them, a 68 px pitch. The live grid uses a 60 px pitch (GridStack `cellHeight: 60`, `margin: 8`), so a
one-row card is 44 px instead of 52 px and every dashboard ends up shorter than its board. Measured on the showcase
sandbox: a one-row card 44 px, a two-row card 104 px, against the boards' 52 px and 120 px (REVIEW-LAUNCHPAD 72).

## What changes

- The workspace grid takes `cellHeight: 68` with the same `margin: 8`: a card of `h` rows is `68h - 16` px tall and the
  gap between two cards stays 16 px.
- The first paint, the drop outline, the first-viewport check and new-widget sizing read the same 68 px row.
- The kiosk screen grid draws 52 px rows with a 16 px gap; the share and embed grids keep content-sized rows with a
  52 px minimum, as the boards' `minmax(52px, auto)`.
- The container widget's inner grid keeps its 40 px rows.

## Impact

Every dashboard grows by 8 px per row. Stored placements do not change.
