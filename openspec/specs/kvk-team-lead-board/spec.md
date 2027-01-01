# kvk-team-lead-board Specification

## Purpose
compdiff kvk 20261203-0813 (launchpad 52b0ed6, thematiq f143ed4), board kvk/LpTeamLead:
- band.h 300 vs 279.6 (FLAG). thematiq 31fd213 (#2690) lowers the kvk band rise from 28 to 11px, so the band becomes
  283px with no text movement; the remaining 3.4px is the title cell's end trim (launchpad #3149, `content.cellEndTrim`).
- The greeting sits at y 132.9 vs 135 (FLAG). The next build also draws the figure numbers at 33.6px lines (tiles
  92.6 high), which grows the centred block by about 2px and lifts the greeting by about 1px more.

## Requirements

### Requirement: The kvk team lead greeting band follows the board

The kvk example set's teamleider title placement SHALL end its band 3.4px before its grid cell (`cellEndTrim`) and
offset its centred block by -6px (`blockOffset`), so the band measures 279.6px and the greeting sits at y 135.

#### Scenario: The kvk team lead start page
- **GIVEN** the kvk example set's teamleider dashboard and the kvk token set
- **WHEN** ruud.hofstede opens his start page at 1440px
- **THEN** the greeting band is about 279.6px high and the greeting's top is at about y 135

@e2e exclude pixel geometry of the greeting band (about 279.6px high, its top at about y 135), which is compared against the board by compdiff and not asserted by a test; that the page opens with the greeting is asserted by tests/e2e/demo-seed-kvk-boards.spec.ts 'Mijn team opens with Goedemorgen, Ruud in the morning, and Herverdelen in Dossiq on the workload card'.

### Requirement: The kvk team lead processing time rows follow the board

The kvk example set's teamleider "Doorlooptijd per zaaktype" placement SHALL set `--cn-chart-bar-list-gap` to 20px,
so its bar rows sit 36px apart.

#### Scenario: The kvk team lead start page (kvk team lead processing time rows follow the board)
- **GIVEN** the kvk example set's teamleider dashboard and the kvk token set
- **WHEN** ruud.hofstede opens his start page at 1440px
- **THEN** the rows of "Doorlooptijd per zaaktype" are about 36px apart

@e2e exclude covered by tests/Unit/Service/DemoSeedScenarioFactsTest.php::testTheKvkTeamLeadBarListsKeepTheBoardsRhythm (phpunit: the seeded "Doorlooptijd per zaaktype" placement sets `--cn-chart-bar-list-gap` to 20px, with the 12px track the rows sit 36px apart; the measured distance in the browser is compared by compdiff, not asserted here)

### Requirement: The kvk team lead greeting and Agenda follow the board

The kvk example set's teamleider title placement SHALL offset its centred block by -3.8px (`blockOffset`), and its
Agenda placement SHALL set `--cn-widget-header-gap` to 10.4px, so the greeting's top is at y 135 and the Agenda's first
row starts 25px under its title.

#### Scenario: The kvk team lead start page (kvk team lead greeting and Agenda follow the board)
- **GIVEN** the kvk example set's teamleider dashboard and the kvk token set
- **WHEN** ruud.hofstede opens his start page at 1440px
- **THEN** the greeting's top is at about y 135 and the figure tiles at about y 229
- **AND** the Agenda's first row starts about 25px under the title

@e2e exclude covered by tests/Unit/Service/DemoSeedScenarioFactsTest.php::testTheKvkTeamLeadGreetingAndAgendaCarryTheBoardsOffsets (phpunit: the seeded title placement carries `blockOffset` -3.8 and `cellEndTrim` 3.4, the Agenda placement `--cn-widget-header-gap` 10.4px; the measured y 135 and 25px in the browser are compared by compdiff, not asserted here)

### Requirement: Upcoming deadlines on the kvk team lead page are KVK orange

The kvk example set's teamleider "Termijnen in gevaar" placement SHALL draw its warning deadlines and their dots in
`--kvk-basis-color-warning-color-default`.

#### Scenario: A deadline within the week
- **GIVEN** a case whose deadline is between tomorrow and seven days ahead
- **WHEN** ruud.hofstede opens his start page
- **THEN** its Termijn cell and dot are KVK orange (rgb 245, 102, 0)

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadWarningDeadlinesAreKvkOrange (phpunit, the seeded placement)

### Requirement: The kvk team lead workload footnote follows the board

The kvk example set's teamleider Werkvoorraad per medewerker placement SHALL show the footnote "Balk: open zaken. Het
eerste getal is het aantal over tijd; Petra en Lotte dragen de ambtshalve zaken en de deponeringen."

#### Scenario: The kvk team lead start page (kvk team lead workload footnote follows the board)
- **GIVEN** the kvk example set's teamleider dashboard
- **WHEN** ruud.hofstede opens his start page
- **THEN** the Werkvoorraad card ends with the board's two-clause footnote

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadWorkloadFootnoteFollowsTheBoard (phpunit, the seeded placement)
