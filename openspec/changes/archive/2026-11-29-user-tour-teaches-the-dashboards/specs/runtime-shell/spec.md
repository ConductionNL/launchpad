# Delta: runtime-shell

## MODIFIED Requirements

### Requirement: REQ-SHELL-010 First-visit tour

LaunchPad MUST declare one guided tour in `src/manifest.json` (`walkthrough`), and the shell MUST hand that manifest to the shared library's `CnAppRoot` (`src/App.vue`), which draws the tour with `CnWalkthrough`. The tour SHALL be `launchpad:getting-started`, titled "Getting started", triggered on a user's first visit. It teaches the four things a person does with dashboards, each step anchored on the real control in the More menu (REQ-SHELL-013), in this order (en / nl):

1. **Open More**, on the More button (`launchpad-more-menu`): "Your dashboards are under More" / "Uw dashboards staan onder Meer", "Open More to switch, star, create and edit dashboards." / "Open Meer om dashboards te wisselen, een ster te geven, te maken en te bewerken.", task "Open More" / "Open Meer". It moves on when the person opens More and offers no Next before that.
2. **Switch**, on the dashboard list (`launchpad-more-menu-dashboard-list`): "Switch dashboards" / "Wissel van dashboard", "Choose a dashboard in this list to open it. The open one is marked." / "Kies een dashboard in deze lijst om het te openen. Het open dashboard is gemarkeerd."
3. **Favourite**, on the first star (`launchpad-more-menu-star`, REQ-SHELL-016): "Star your favourites" / "Geef uw favorieten een ster", "Choose the star next to a dashboard. Starred dashboards come first in this list." / "Kies de ster naast een dashboard. Dashboards met een ster staan bovenaan in deze lijst."
4. **Create**, on New dashboard (`launchpad-more-menu-item-new-dashboard`, REQ-SHELL-015): "Create a dashboard" / "Maak een dashboard", "Choose New dashboard to start a dashboard of your own." / "Kies Nieuw dashboard om een eigen dashboard te beginnen."
5. **Edit**, on Edit in This dashboard (`launchpad-more-menu-item-edit`): "Edit a dashboard" / "Bewerk een dashboard", "Choose Edit to add, move and resize widgets. Save dashboard ends editing." / "Kies Bewerken om widgets toe te voegen, te verplaatsen en van formaat te veranderen. Met Dashboard opslaan stopt u met bewerken.", task "Choose Edit" / "Kies Bewerken". Choosing Edit enters edit mode and ends the tour; Finish ends it too.

Steps 2 to 5 move on with Next. Steps 3, 4 and 5 are optional: a person who lacks the control (no star on any row, creating not allowed, the open dashboard cannot be changed) skips that step. While a tour is on screen, the More menu MUST stay open on a click outside it (the tour's Next) and MUST open with the full dashboard list, so New dashboard is there; without a tour it folds and closes as REQ-SHELL-013 and REQ-SHELL-015 say. Escape and the More button still close it.

Completion MUST be stored per user under `walkthrough_completed_version` against the declared tour `version` (3), so raising the version shows the tour again. The version went from 2 to 3 when the tour changed from "dashboards and Flows" to these steps, so a person who finished the old tour sees the new one once. Drawing, dimming, skipping and reopening the tour belong to the library; this requirement covers only what LaunchPad declares and how its More menu behaves during the tour. The tour does not visit the admin settings.

Rewritten on 29 November 2026 (change user-tour-teaches-the-dashboards, REVIEW-LAUNCHPAD 50): the two-step tour (dashboards, then Flows) did not teach a person how to use their dashboards.

#### Scenario: A first visit starts the tour
- GIVEN Pieter has never completed the LaunchPad tour
- WHEN he opens LaunchPad
- THEN step 1, "Your dashboards are under More", MUST open on the Workspace page

#### Scenario: The tour points at More
- GIVEN the tour shows step 1
- WHEN Pieter reads it
- THEN the step MUST ring the More button, not the centre of the page, and offer no Next until he opens More

#### Scenario: The tour walks switch, star, create and edit
- GIVEN Pieter may create dashboards and is on a dashboard he can edit
- WHEN he opens More from step 1 and chooses Next on each step
- THEN the tour MUST ring, in order, the dashboard list, a star, New dashboard and Edit, and More MUST stay open throughout

#### Scenario: Choosing Edit ends the tour
- GIVEN the tour shows the Edit step
- WHEN Pieter chooses Edit
- THEN the dashboard MUST be in edit mode and the tour MUST end

#### Scenario: A finished tour stays closed
- GIVEN Pieter completed tour version 3
- WHEN he opens LaunchPad again
- THEN the tour MUST NOT start
