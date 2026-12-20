# kvk-team-lead-overdue-bar Specification

## Purpose
Coordinator fix list kvk 20261202-2158, board kvk/LpTeamLead "Werkvoorraad per medewerker": a person with overdue
cases draws the bar in KVK red #bc3f38 (rgb 188, 63, 56); live draws the theme error colour rgb 215, 13, 13.

## Requirements

### Requirement: The kvk team lead's workload bars draw overdue in KVK red

The kvk teamleider "Werkvoorraad per medewerker" SHALL draw the bar of a person with overdue cases in the kvk negative
token colour.

#### Scenario: A team member with an overdue case
- **GIVEN** the kvk-boards seed is loaded and the kvk token set is active
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** that person's bar is rgb 188, 63, 56, as on board kvk/LpTeamLead

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadWorkloadBarFlagsOverdueInKvkRed (phpunit, the seeded chart)
