- [x] WidgetWrapper: `drawsMenuLinkRows` adds `launchpad-widget--menu-link-rows`
- [x] workspace.css: rows, inset, chevron
- [x] Seed: zuiddrecht Permits guide `linkRows: true`
- [x] Vitest
- [x] Measure zuiddrecht style=baarn LpDepartment (Permits guide inset 19, rows 34px)
  Live on NC 34.0.6 + PostgreSQL 16 (APCu + Redis), launchpad development c54077b, thematiq development f7815f9,
  seed zuiddrecht-boards with the baarn style applied as workspace-demo does, user marieke at 1920x1080: every link row
  34px high, row at inset 19, link text at 27 (8px in), ink rgb(51,51,51) 14px, a 14px chevron in maxcontrast at the end.
  compdiff (design-system, workspace-demo zuiddrecht-baarn.tsv row LpDepartment): card Permits guide 0 flags,
  content.firstRowInsetLeft 19/19, minInsetLeft 19/19.
