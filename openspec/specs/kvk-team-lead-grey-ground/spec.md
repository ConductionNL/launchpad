# kvk-team-lead-grey-ground Specification

## Purpose
On board kvk/LpTeamLead the page below the light blue band is KVK grey (#efefef), as on the registratie start page
(kvk/LpStart) and the KCC dashboard (kvk/Dashboard). Live the team lead's page stayed white below the band.

## Requirements

### Requirement: The team lead's page is KVK grey below the band
The kvk teamleider start page MUST set `themeBackgroundColor` to `#efefef`, like the registratie and kcc pages.

#### Scenario: Ruud opens his start page
- GIVEN the kvk example set is installed
- WHEN ruud.hofstede opens the start page
- THEN the page below the title band is #efefef and the cards stay white

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadPageIsGrey (phpunit, the seeded placement)
