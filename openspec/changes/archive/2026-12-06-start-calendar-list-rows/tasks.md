# Tasks

- [x] Start dashboard Calendar today: `agendaLayout: "list"`, `headerLink.placement: "header"`
- [x] Start customCss: time column 92px in the ink, row gap 14px, time 14/600/21
- [x] DemoSeedServiceTest asserts the scoped time column rule
- [x] Measure zuiddrecht style=baarn LpStart
  - MEASURED 6 Dec 2026 (live-3): NC 34 + PostgreSQL 16, php -S, OpenRegister main, launchpad development 1ca5cfde (+ this PR for the calendar rows), nextcloud-vue 2.312.0-dev.30, thematiq development, `launchpad:demo:load --seed zuiddrecht-boards --lang en`, baarn applied as workspace-demo apply_style, Pieter's calendar from workspace-demo demos/zuiddrecht workday.json, compdiff (design-system bbb00bc) LpStart --lang en --ds baarn (1440), login pieter. Sandbox: dossiq, pipelinq and decidiq are not installed, so Today first is empty and the dossiq card is absent. Calendar today 0 flags (2 before this PR): the customCss still aimed at launchpad's old agenda classes; it now styles nextcloud-vue's list rows (cn-calendar-widget__list-*): 92px time column 14/600/21 in the ink, 14px gap, rows 12px padded and 4px apart, title and place on the 1.5 line, first row 9px down. Time inset 25 / 25, gapBelowTitle 30 / 30, row pitch 72 / 73.
