# Tasks

- [x] Four `stat` placements under "My work" on the zuiddrecht Start dashboard; rows below moved down
- [x] Dutch strings for the captions and notes
- [x] DemoSeedServiceTest: the Start dashboard has the four cards, dossiq counts live
- [x] Measure zuiddrecht-baarn LpStart and set the card metrics if they differ
  - MEASURED 6 Dec 2026 (live-3): NC 34 + PostgreSQL 16, php -S, OpenRegister main, launchpad development 1ca5cfde (+ this PR for the calendar rows), nextcloud-vue 2.312.0-dev.30, thematiq development, `launchpad:demo:load --seed zuiddrecht-boards --lang en`, baarn applied as workspace-demo apply_style, Pieter's calendar from workspace-demo demos/zuiddrecht workday.json, compdiff (design-system bbb00bc) LpStart --lang en --ds baarn (1440), login pieter. Sandbox: dossiq, pipelinq and decidiq are not installed, so Today first is empty and the dossiq card is absent. Card metrics agree (head, value row and note as in start-stat-card-board-header); no change needed. Cards are 286 wide at a 24px gutter against the board's 292 at 16px; the grid's gutter is the dashboard's, shared with the two-column row below, which the board draws at 24px, so it stays. decidiq's note is plain grey text here (the board marks it as a deadline) because decidiq is not installed.
