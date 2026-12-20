# kvk-team-lead-bar-rows Specification

## Purpose
Board kvk/LpTeamLead draws "Werkvoorraad per medewerker" with rows 48px apart (28px avatar, 7px padding, 6px gap) and
"Doorlooptijd per zaaktype" with rows about 37px apart, both with a 12px straight track, a 56px value column and values
at weight 500 (coordinator fix list from reports/kvk/20261202-1215: "48px rows"). Live the rows sit 42px and about 31px
apart on a 14px rounded track with a content-wide value column at weight 600.

## Requirements

### Requirement: The team lead's bar lists keep the board's row rhythm

The kvk-boards seed SHALL set the bar-list variables on the teamleider charts so "Werkvoorraad per medewerker" draws its
rows 48px apart and both bar lists draw 12px straight tracks with a 56px value column at weight 500.

#### Scenario: The team lead views Mijn team in the kvk set

- **GIVEN** the kvk-boards seed is loaded with a nextcloud-vue that reads the bar-list variables
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** the avatars in "Werkvoorraad per medewerker" are 48px apart and the tracks are 12px high and square
- **AND** bar lists on other pages keep their default rows

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadBarListsKeepTheBoardsRhythm (phpunit, the seeded placement)
