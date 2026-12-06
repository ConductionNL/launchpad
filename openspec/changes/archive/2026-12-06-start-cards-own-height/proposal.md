# The zuiddrecht Start cards keep the height of their content

## Why
compdiff zuiddrecht-baarn 20261206-0413, board LpStart: the four My work cards are 188px high on live and 161px on the
board; Calendar today and Continue where you were are both 391px on live and 287px / 360px on the board. The board
draws every card at the height of its content, the seed gives each a fixed number of 68px rows.

## What changes
- zuiddrecht seed, Start dashboard: `content.sizeToContent: true` (the shipped cards-own-height option) on the four
  stat cards, Calendar today, Continue where you were (and its fallback) and From the organisation. Today first and
  All apps already carry it, so the dashboard already packs its cards up.

## Impact
Seed data only; no code. Only the zuiddrecht seed's Start dashboard changes.
