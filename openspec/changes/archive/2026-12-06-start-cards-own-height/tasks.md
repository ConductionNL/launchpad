# Tasks

- [x] sizeToContent on the Start stat, calendar, recent-work (+ fallback) and announcements cards
- [x] DemoSeedServiceTest asserts it
- [x] Measure zuiddrecht style=baarn LpStart
  - MEASURED 6 Dec 2026 (live-3): NC 34 + PostgreSQL 16, php -S, OpenRegister main, launchpad development 1ca5cfde (+ this PR for the calendar rows), nextcloud-vue 2.312.0-dev.30, thematiq development, `launchpad:demo:load --seed zuiddrecht-boards --lang en`, baarn applied as workspace-demo apply_style, Pieter's calendar from workspace-demo demos/zuiddrecht workday.json, compdiff (design-system bbb00bc) LpStart --lang en --ds baarn (1440), login pieter. Sandbox: dossiq, pipelinq and decidiq are not installed, so Today first is empty and the dossiq card is absent. Cards take their content's height: My work cards 157 / 161 (188 before), From the organisation 276 / 288, Calendar today and Continue where you were sized to their rows (4 rows each here, 3 and 4 on the board). Not observable here: whether the cards below pack up under a short Today first (empty in the sandbox, 112px against the board's 307 with three items).
