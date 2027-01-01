# kvk-kcc-board-flags Specification

## Purpose
compdiff kvk/Dashboard (local measure 20261202-0756, launchpad 0e38710), 5 high:
- an extra "Gesprek" card (1240x72.8, "Could not load this integration.") above the greeting: launchpad's
  DashboardDiscussion, shown because the KCC page is shared; it also pushes the greeting 88px down (pageHeader titleY);
- page background white on live vs rgb(239,239,239) on the board: the look's background is drawn on the dashboard
  region, which the kvk set narrows to a 1280px column, so the window's sides stay white;
- "Vragen van het KCC" content.gapBelowTitle 27.8 vs 30.8 (no header gap of its own, the set's 8px);
- Agenda content.firstRowInsetLeft 81 vs 23 (separate nextcloud-vue change: an agenda layout with the time in the title).

## Requirements

### Requirement: A dashboard look exposes its background colour as a variable
A dashboard whose look has a background colour MUST expose that colour as `--launchpad-look-background` on its
dashboard region, beside the region's `background-color`. A dashboard without a background colour MUST NOT set it.

#### Scenario: the kvk KCC page carries its ground to the window's sides
- GIVEN the kvk-boards seed is loaded and the kvk theme set is active
- WHEN sanne.verhoeven opens the KCC page at 1440px
- THEN the region carries `--launchpad-look-background: #efefef`
- AND the page is #efefef from the window's left edge to its right edge, as board kvk/Dashboard

@e2e exclude covered in part by tests/e2e/demo-seed-kvk-boards.spec.ts (the KCC page region is #efefef: the KCC page's grid paints rgb(239, 239, 239) with the seed loaded); also DemoSeedScenarioFactsTest::testTheKvkTeamLeadPageIsGrey (phpunit; the seed gives the kcc page #efefef) and src/utils/__tests__/dashboardLook.spec.js 'draws a look as scoped variables, and nothing for a dashboard that follows the theme' (vitest; the background becomes --launchpad-look-background on the region). The edge-to-edge width at 1440px is not asserted by these tests.

#### Scenario: a dashboard that follows the theme
- GIVEN a dashboard without a look background
- WHEN it opens
- THEN its region carries no `--launchpad-look-background`

@e2e exclude covered by src/utils/__tests__/dashboardLook.spec.js 'draws a look as scoped variables, and nothing for a dashboard that follows the theme' (vitest; Views.vue binds the region's style to lookStyle)

### Requirement: The kvk KCC page draws no discussion box
The kvk-boards seed MUST switch the KCC page's conversation off, so no discussion card sits above its greeting.

#### Scenario: the KCC page opens with its greeting first
- GIVEN the kvk-boards seed is loaded
- WHEN sanne.verhoeven opens the KCC page
- THEN no "Gesprek" card is drawn and the greeting is the first thing under the header bar

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkKccPageHasNoDiscussionBoxAndOpensOnItsGreeting (phpunit, the seeded page)
