# A work packages placement can colour a status by name

## Why
Board LpToday (zuiddrecht, also with `&ds=baarn`) draws the statuses of "My work packages" in their own tones: a
new work package in the neutral grey with the ink, one in progress in the light blue. Launchpad paints every status
`info`, so "New" reads blue (compdiff zuiddrecht-baarn 20261205-2327, badge "New": 232,242,249 on 21,98,153 against
the board's 240,241,243 on 51,51,51).

## What changes
- `work-packages` content takes `statusVariants`: a map of status name to badge variant (`default`, `primary`,
  `success`, `warning`, `error`, `info`, `purple`, `teal`). A status it does not name, or a variant outside that set,
  keeps `info`, so every existing placement looks as today.
- zuiddrecht seed: the five work packages placements set `{"New": "default"}`.

## Impact
Generic option, default unchanged. Only the zuiddrecht seed (and so the Baarn style on it) sets it.
