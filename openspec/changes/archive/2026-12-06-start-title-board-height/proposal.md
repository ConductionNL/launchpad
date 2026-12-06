# The zuiddrecht Start dashboard's title sits at the board's height

## Why
compdiff zuiddrecht-baarn 20261206-0215, board LpStart: `pageHeader header.titleY` 103 vs 118.9 and
`subtitle.gapBelowTitle` 5.6 vs 3.2. The title widget centres its text in a two-row cell (120px), the board puts the
title block at the top of a 62px row with 6px between the title and the greeting line.

## What changes
- zuiddrecht seed, Start dashboard, title widget: `blockOffset: -16` (the shipped option that moves the centred text
  up) and `textGap: 6` (REQ-TTL-018).

## Impact
Seed data only; no code. Only the zuiddrecht seed's Start dashboard changes.
