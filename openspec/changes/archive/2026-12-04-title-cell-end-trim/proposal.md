# Title cell end trim

## Why
A theme can draw a ground (a band) under a title widget from its grid item. The grid item is a whole number of rows
(68px each), so the band can only be 272, 340, ... px high. Board kvk/LpStart draws its greeting band 263.6px high
from under the header bar; the live band is 300px (four rows plus the theme's 28px rise), a high flag in compdiff.

## What changes
- Generic title option `content.cellEndTrim` (px, 0 to 64, decimals allowed): the title writes it on its grid item as
  `--lp-cell-end-trim`; left out, nothing is written and nothing changes.
- The kvk registratie start page sets `cellEndTrim: 19.4` and `blockOffset: -6` (the shorter band already lifts the
  centred greeting by 9.7px). thematiq's kvk band reads the variable (separate thematiq PR).

## Impact
Neutral for every page without the option (Zuiddrecht, La Frankendesk, other kvk pages).
