# Tasks: title-widget-holds-more

Built against boards design-system `launchpad/LpTitelWidget` and `launchpad/LpVandaag`.

- [x] 1. More inside the title widget (REQ-TTL-007): `TitleWidget.vue` gets an actions slot at its right,
      `headerActionsDock.js` docks the controls there outside edit mode, `Views.vue` drops the page header row when the
      dashboard has a title widget (it stays only while an older version is open) and shows the period control beside
      More. Verify: Vitest on the dock and the widget slot, e2e dashboard-title-widget.
- [x] 2. First paint (REQ-TTL-007): the title frame prints More at its right and no header row above the grid.
      Verify: PHPUnit FirstPaintTemplateTest, e2e first paint without scripts.
- [x] 3. Kind chip (REQ-TTL-005): in description mode the title widget and the first paint draw the kind of dashboard
      as a chip with its icon; the line no longer repeats it. Verify: Vitest TitleWidget, PHPUnit FirstPaintMetaTest.
- [x] 4. One heading (REQ-TTL-001): with a title widget the language heading draws no name or description and hands the
      translation to the title widget; the fallback note stays. Verify: Vitest DashboardLanguageHeading and titleWidget.
- [x] 5. Start page top row (REQ-DWB-008): the seed's first row three high; `ShowWelcomeBannerOnStartPage` moves only
      single-cell brand tiles; repair step `ArrangeStartPageTop` lays out existing start pages, moving only placements
      still where a seed or repair step put them. Verify: PHPUnit, e2e start-welcome-banner on a sandbox after the
      repair, screenshot against LpVandaag.
- [x] 6. Board: design-system `launchpad/LpTitelWidget` draws More inside the title widget (design-system#1247).
