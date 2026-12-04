# The title widget's figures can wrap under the text

## Why
Board kvk/LpStart draws the greeting band with the four figures on a row of their own under the date, greeting and
sentence, at the left (the band's flex row wraps because text and figures do not fit side by side at 1440). Launchpad's
title widget always set the figures beside the text (compdiff kvk-LpStart: figures at x 723-1195 instead of 112, band
125px high instead of 263.6).

## What changes
- `content.figuresWrap: true` on a title placement with figures: the text no longer grows, the row wraps, and the
  figures move under the text at its left when both do not fit; `--lp-title-figures-wrap-gap` (20px) is the gap.
  Without it nothing changes.
- `data/demo-seed/kvk-boards.json`, dashboard `registratie`: the title sets `figuresWrap: true` and is 4 rows high; the
  widgets under it move down one row.
