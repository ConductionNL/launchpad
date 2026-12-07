# A work packages placement can note how many it lists

## Why
Board LpToday (zuiddrecht, also with `&ds=baarn`) heads "My work packages" with "OpenProject · 4 open" right of the
title. Launchpad draws no note there: a placement's static `headerNote` cannot carry the number, and the widget
reported none (compdiff zuiddrecht-baarn 20261206-0013, card "My work packages").

## What changes
- `work-packages` content takes `noteOpenCount` (boolean). When `true` and the work packages are read, the widget
  reports "%n open" (the number it lists) as the card's header note, after the placement's own `headerNote` and
  " · ". Absent or `false` reports nothing, so every existing placement looks as today.
- zuiddrecht seed: Pieter's Today "My work packages" sets `headerNote` "OpenProject" and `noteOpenCount` true.

## Impact
Generic option, default unchanged. Only the zuiddrecht seed (and so the Baarn style on it) sets it.
