## ADDED Requirements

### Requirement: The conduction seed shows board conduction/LpToday
LaunchPad SHALL ship a demo seed `conduction-boards` (Dutch, English beside it) that loads the board's people (Noor de
Vries, Jules Bakker, Sam Pieters, Fenna Smit) in group `conduction-dienstverlening`, the release note of the board as an
announcement, and one start page for that group whose widgets are the widgets of the shipped template `conduction`
(REQ-TMPL-024), so the seed and the template cannot drift apart. Every person and mail address in it is fictitious
(`@conduction.example`).

#### Scenario: Noor logs in on a demo instance
- GIVEN `occ launchpad:demo:load --seed conduction-boards`
- WHEN Noor de Vries logs in
- THEN she starts on "Vandaag" with the hero, the counts, her tasks, the calendar, the tickets, her open leads, the team and the release note
- AND Jules, Sam and Fenna start on the same page

@e2e exclude The seed is data; pinned by ConductionBoardsTest and DemoSeedIntegrityTest.
