# Tasks

- [x] AttentionWidget `content.layout: "rows"` (mark, text, app chip, action; ruled; no row filter)
- [x] vitest: the row's parts in order, no filter; no mark without the option
- [x] zuiddrecht seed Start "Today first" `layout: "rows"`
- [x] Measure LpStart on zuiddrecht-baarn (Today first firstRowInsetLeft 25, card height)
  - 6 Dec 2026 live-launchpad-2 (sandbox NC 34.0.6 + PostgreSQL 16, APCu + Redis, php -S; OpenRegister main 02c42826, launchpad development 4232fc9d, thematiq development 89d4c5a, dossiq development 30dbc5db with every package, opencatalogi development; `launchpad:demo:load --seed zuiddrecht-boards --lang en`, `openregister:example-set:install zuiddrecht --adopt=pieter --adopt=marieke`, baarn as workspace-demo apply_style; as Pieter): the example set gives Pieter three dossiq cases due by today, so Today first draws three rows. compdiff (design-system main) LpStart `--lang en --ds baarn --width 1920`: firstRowInsetLeft 25/25, card height 304.6 vs 307, title inset 25/25, separator 1/1; rows mark, title over reason, app tag and action on one line. One flag on the card, title lineHeight 21.6 vs 27, cleared in the same PR (Start custom CSS: title line 27px, content top 8px, head 9px): then 0 flags, card 304 vs 307, firstRowInsetLeft 25/25. Row texts differ (sandbox has dossiq only, the board also draws pipelinq and decidiq items).
