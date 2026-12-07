- [x] WidgetWrapper: `drawsMenuGroupRows` adds `launchpad-widget--menu-group-rows`
- [x] workspace.css: 18px inset, heading rows with chevron, links along a 2px rule
- [x] Seed: zuiddrecht "Intranet menu" (LpToday, LpIntranet) `groupRows: true`
- [x] Vitest
- [x] Measure zuiddrecht style=baarn LpToday (Intranet menu inset 19, gap below title about 20.7)
  Measured 5 Dec 2026 on NC 34.0.6 + PostgreSQL 16 (launchpad:demo:load zuiddrecht-boards, style baarn as workspace-demo applies it),
  compdiff zuiddrecht-baarn rows: LpToday Intranet menu title inset 19/19, content inset 19/19 (was 15), gap below title 22 vs 20.7
  (unflagged); LpIntranet1440 Intranet menu 0 flags. Fixed while measuring: the board look mutes the link colour on
  second-level rows, so the links drew grey; group rows now draw them in the primary colour as the board (rgb(26,122,191)).
  Remaining: LpToday flags 'structure differs' once, because the board draws the last group (Organisation) closed and the
  tree opens every group (per-item initial state is a nextcloud-vue CnMenuTreeNode option). Board totals: LpToday 19 high /
  2 medium (19/3 earlier on 5 Dec), LpIntranet1440 12/6.
