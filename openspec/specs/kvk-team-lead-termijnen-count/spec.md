# kvk-team-lead-termijnen-count Specification

## Purpose
Board kvk/LpTeamLead shows "Termijnen in gevaar 6" (the total in grey 15px after the title) and each row's action as an
outlined 32px button (`.k-btn-3`). The live card had neither.

## Requirements

### Requirement: The team lead's deadline card shows its total and outlined actions
The kvk teamleider "Termijnen in gevaar" placement MUST set `headerCount`, draw the total as plain grey 15px text after
the title, and draw each row's next action as an outlined button.

#### Scenario: Six cases at risk
- GIVEN six open cases with a deadline within seven days
- WHEN ruud.hofstede opens the start page
- THEN the card title reads "Termijnen in gevaar 6" with 6 in grey, and each Actie cell is an outlined button

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadDeadlinesCountAndOutlineTheirActions (phpunit, the seeded placement)
