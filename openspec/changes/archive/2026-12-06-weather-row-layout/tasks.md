# Tasks
- [x] WeatherWidget `layout: row`
- [x] vitest: row markup, default unchanged
- [x] zuiddrecht seed: Today's weather `layout: row`
- [x] Row centred in the whole card (12px above, against the content box's 12px inset below)
- [x] Measure zuiddrecht style=baarn LpToday weather card
  - MEASURED 6 Dec (live-3): NC 34 + PostgreSQL 16, php -S, OpenRegister main, launchpad development 0d38f17f with this PR, nextcloud-vue 2.312.0-dev.30 (the lock), thematiq development a9b9874 with thematiq#3015 (baarn people rows on the 1.5 line), `launchpad:demo:load --seed zuiddrecht-boards --lang en`, baarn applied as workspace-demo apply_style (set confirmed, logo, logoheader, name, `launchpad:demo:rename Zuiddrecht Baarn`, menu pinned [], weather Baarn), pieter, compdiff (design-system bbb00bc) LpToday --lang en --ds baarn --width 1920. Weather card 0 flags: content inset top 69.8 / 69.8, place 13px rgb(111,111,111) as the board, card 297x188 at 1595,224 on both sides.
