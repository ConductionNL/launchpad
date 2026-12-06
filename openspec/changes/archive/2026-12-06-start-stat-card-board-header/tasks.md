# Tasks
- [x] Stat placements: iconPlacement start, layout horizontal, "<app> · <what>" labels + nl strings
- [x] Start customCss: card metrics per board LpStart; sanitiser output checked (nothing removed)
- [x] DemoSeedServiceTest: labels and padding rule
- [x] Lock bump once nextcloud-vue#3085 is in a -dev release
  - Done: package-lock.json is on 2.312.0-dev.30 (launchpad#3622); dev.30 (gitHead 4e47fec5) contains #3085 (345756e5). Checked 6 Dec 2026 (live-3).
- [x] Measure zuiddrecht style=baarn LpStart
  - MEASURED 6 Dec 2026 (live-3): NC 34 + PostgreSQL 16, php -S, OpenRegister main, launchpad development 1ca5cfde (+ this PR for the calendar rows), nextcloud-vue 2.312.0-dev.30, thematiq development, `launchpad:demo:load --seed zuiddrecht-boards --lang en`, baarn applied as workspace-demo apply_style, Pieter's calendar from workspace-demo demos/zuiddrecht workday.json, compdiff (design-system bbb00bc) LpStart --lang en --ds baarn (1440), login pieter. Sandbox: dossiq, pipelinq and decidiq are not installed, so Today first is empty and the dossiq card is absent. Stat card heads as the board: title 16/700 at inset 67, top 21.6 on both, value 34/700, crop mismatch 1-2.6%. compdiff still flags firstRowInsetLeft 67/21 and gapBelowTitle 0.2/26.4 on pipelinq, decidiq and Tasks: the library draws the app name and its caption in one head row, the board draws the caption as the first body row; the pixels agree.
