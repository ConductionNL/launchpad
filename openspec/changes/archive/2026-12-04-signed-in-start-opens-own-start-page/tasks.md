# Tasks: signed-in-start-opens-own-start-page

- [x] 1.1 `PageController::start()` renders the workspace without a deep link for a signed-in user
- [x] 1.2 Unit test `PageControllerStartTest::testASignedInUserGetsTheWorkspaceOnTheirStartPage`
- [x] 2.1 Live: kvk LpStart / LpTeamLead measured at `/apps/launchpad/` and `/apps/launchpad/start` as sanne.verhoeven / ruud.hofstede
  - Measured 2026-12-04 (verify-and-archive, NC 34.0.6 + PostgreSQL 16, launchpad development 8970c69, OpenRegister main 7ee61dce, `occ launchpad:demo:load --seed kvk-boards`): sanne.verhoeven opens Vandaag (kvk/LpStart, `demo-registratie`) at both `/` and `/start`; ruud.hofstede opens Mijn team (kvk/LpTeamLead, `demo-teamleider`) at both. Control: iris.brouwer (no chosen start page) gets the default group's `start` page at both. 6/6 as specified.
