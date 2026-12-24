# Tasks: first-paint-page-column

- [x] 1.1 `.lp-fp__c` centres its content in `--lp-first-paint-column-width` with the 20px inset; `.lp-fp__f` pads by `--lp-first-paint-item-margin` (`templates/index.php`)
- [x] 2.1 Test: the options and their defaults (`src/utils/__tests__/firstPaintPageColumn.spec.js`)
- [x] 3.1 thematiq: kvk and rijkshuisstijl set the two options (separate PR; shipped by thematiq change first-paint-page-column-options, archived 2026-12-16)
- [x] 3.2 Live: e2e first-paint-shell (1440 and 1100 px) and first-paint-subline-and-tiles in kvk and rijkshuisstijl
  - 4 Dec (live-launchpad-2, NC 34.0.6 + PG16 + Redis, launchpad development 1d179b51 + this change, thematiq development 85c14c3 + the two options): kvk 5/5 and rijkshuisstijl 5/5 for those cases, both red before (shell 700 vs grid 620 frame width, title x 28 vs 110). The 390px case stays red in kvk and rijkshuisstijl as in zuiddrecht: the set's webfonts (Roboto, Fira Sans) finish loading inside the shell and rewrap the notice text, a thematiq matter, not this change.
