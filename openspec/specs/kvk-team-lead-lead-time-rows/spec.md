# kvk-team-lead-lead-time-rows Specification

## Purpose
Coordinator fix list kvk 20261202-2158, board kvk/LpTeamLead "Doorlooptijd per zaaktype": the board lists case types
from fast to slow, with short labels and no norm mark; the slowest bar fills about 93% of its track (6,5 of 7).
Live follows the endpoint's order, cuts the long case-type titles off and marks the norm on every track.

## Requirements

### Requirement: The kvk team lead's lead-time list reads fast to slow with short labels

The kvk teamleider "Doorlooptijd per zaaktype" SHALL list case types by ascending working days, with the board's short
labels, without a norm mark, and with a track of 7 working days.

#### Scenario: The team lead views Mijn team in the kvk set
- **GIVEN** the kvk-boards seed is loaded and launchpad's lock carries nextcloud-vue a9bd6ba
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** the first row is the fastest case type and the last "Buitenlandse rechtspersoon"
- **AND** no track shows a norm mark, and a row past 5 working days is still drawn in the warning colour

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadLeadTimesReadFastToSlow (phpunit, the seeded placement)
