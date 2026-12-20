# kvk-team-lead-case-type-title Specification

## Purpose
On board kvk/LpTeamLead the Zaak column of "Termijnen in gevaar" names the kind of work in bold
("Deponering jaarrekening 2025", "UBO-opgave") with the case number muted under it; the company has its own
Onderneming column. Live the cell showed the seeded case title, which carries the company
("Kwakkel Advies B.V., boekjaar 2025"). The case titles stay as seeded: the case pages' headings use them (NOTE KH).

## Requirements

### Requirement: The team lead's Zaak cell names the case type
The kvk teamleider "Termijnen in gevaar" list MUST extend `caseType` and draw its Zaak column from
`caseType.title`, falling back to the case title.

#### Scenario: A case at risk
- GIVEN an open annual-accounts case for Kwakkel Advies B.V. due within a week
- WHEN ruud.hofstede opens the start page
- THEN its Zaak cell shows "Deponering jaarrekening" in bold with the case number muted under it, and the company stays in the Onderneming column

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadZaakCellNamesTheCaseType (phpunit, the seeded placement)

#### Scenario: The case type is not inlined
- GIVEN a row whose case type could not be extended
- WHEN the list renders
- THEN the Zaak cell shows the case title

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadZaakCellNamesTheCaseType (phpunit, the seeded placement: firstOf falls back to the case title)
