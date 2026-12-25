# kvk-team-lead-cards-own-height Specification

## Purpose
On board kvk/LpTeamLead every card below the band is as tall as its content and the cards of a row are top-aligned:
Werkvoorraad per medewerker 499px, Doorlooptijd per zaaktype 367px, Termijnen in gevaar 473px with all six rows,
Team vandaag 444px, Agenda 394px. Live every card filled its authored grid rows: both charts 524px (Doorlooptijd
stretched by 157px), and Termijnen 456px, which cut off its last row.

## Requirements

### Requirement: The team lead's cards keep the height of their content
Every card below the title band on the kvk teamleider start page MUST set `content.sizeToContent: true`, so outside
edit mode each card is as tall as its content and the cards under it pack upward.

#### Scenario: Doorlooptijd is shorter than Werkvoorraad
- GIVEN the teamleider start page, where Doorlooptijd per zaaktype lists fewer rows than Werkvoorraad per medewerker
- WHEN ruud.hofstede opens the start page
- THEN Doorlooptijd per zaaktype ends below its footnote instead of stretching to the height of Werkvoorraad

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadCardsKeepTheirContentHeight (phpunit, the seeded placement)

#### Scenario: Termijnen in gevaar shows all six rows
- GIVEN six open cases whose deadline falls within seven days
- WHEN ruud.hofstede opens the start page
- THEN Termijnen in gevaar shows all six rows without cutting off the last one

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadCardsKeepTheirContentHeight (phpunit, the seeded placement)
