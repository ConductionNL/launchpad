# Proposal: first-paint-phone-notices-in-title

## Why

Since phone-notices-under-title (#4199) the mounted page draws the phone's install offer and hidden-widgets notice
inside the title widget's cell, which keeps its content's height (board LpMobile). The first-paint shell still drew
the offer above the grid, with the title frame at its authored rows, so on a phone every card in the shell sat about
160 px higher than in the mounted page (`first-paint-shell.spec.ts` at 390 px: the text card at 136 px in the shell,
300.9 px in the page). The mounted page also handed over before the title's cell had grown, so the cards slid down on
screen after the hand-over.

## What changes

- On a phone the shell draws the offer and the notice inside the title's frame, in InstallBanner's and
  PhoneHiddenNotice's words and metrics; the title's text takes TitleWidget's one-column sizes.
- A small inline script after the grid measures the title's frame in the grid's packed rows (68/80 px, as
  CnDashboardGrid's content fit) and sets `--tg`, which moves the frames under the title. It runs before the first
  paint; the shell makes no request.
- The page hands over on a phone with a title widget once the title's cell has its content's height
  (`whenFitCellsSettle`, at most 3 s).

## Impact

`templates/index.php`, `lib/Controller/FirstPaintPage.php` (`TITLE_FIT_SCRIPT`), `lib/Service/FirstPaintShell.php`,
`lib/Service/FirstPaintPhoneNotice.php` (new), `src/utils/fitCellsSettled.js` (new), `src/views/Views.vue`.
