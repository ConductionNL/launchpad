# Tasks: my-apps-single-tiles

- [x] 1. Start page seed: "My apps" is one row of square single App or link tiles (REQ-DWB-008). Verify:
      `tests/Unit/Service/StartPageWidgetSeedsTest.php`, `DashboardServiceCreateGoldenTest`.
- [x] 2. Starter set without an app menu: single app tiles of the enabled most-used apps, no well. Verify:
      `tests/Unit/Service/StarterWidgetSeedsTest.php`, `DashboardServiceCreateDefaultsTest`.
- [x] 3. Repair step `UnpackMyAppsWell`: seeded "My apps" wells become single tiles at their place, the well's id kept
      on the first tile, added widgets kept. Verify: `tests/Unit/Repair/UnpackMyAppsWellTest.php`.
- [x] 4. e2e: `tests/e2e/start-page.spec.ts`, the "My apps" tiles are separate widgets on one row and the start page
      holds no well.
- [x] 5. Live check against board LpVandaag after deploy, then archive and sync the delta into
      `openspec/specs/default-widget-bundle/spec.md`.
      Done 29 Nov (help-launchpad-1, launchpad#2599) on NC 34 + MariaDB: "My apps" single 1x2 app tiles, no well;
      "Working together" brought to the board too (square icon-only brand tiles, the delta's "each over one row of
      square tiles"); start-page e2e 3/3.
