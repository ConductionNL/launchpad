# kvk-agenda-start-rows Specification

## Purpose
compdiff kvk/LpTeamLead and kvk/LpStart (local measure 20261203-0813): the boards draw the Agenda as rows 64px apart
with a 46px time column, the time 13px medium in petrol, the title 15px medium and the place 2px below it; live rows
are 54px apart with a 14px semibold time in the text colour and a semibold title.

## Requirements

### Requirement: The kvk start pages draw the Agenda rows of their boards

The kvk example set's teamleider and registratie Agenda placements SHALL set `--cn-calendar-start-row-padding: 12px 0`,
`--cn-calendar-start-row-gap: 4px`, `--cn-calendar-start-time-width: 46px`, `--cn-calendar-start-time-size: 13px`,
`--cn-calendar-start-time-weight: 500`, `--cn-calendar-start-time-color` to the kvk accent colour,
`--cn-calendar-start-title-weight: 500` and `--cn-calendar-start-text-gap: 2px`.

#### Scenario: The kvk team lead start page
- **GIVEN** the kvk example set's teamleider dashboard, the kvk token set and a nextcloud-vue with #2723
- **WHEN** ruud.hofstede opens his start page at 1440px
- **THEN** the Agenda rows are about 64px apart and each time is 13px medium in petrol

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkStartAgendasDrawTheBoardsRows (phpunit, the seeded placement)
