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

### Requirement: The Omgevingen card counts Stackiq environments and their outages
The `conduction` template and the `conduction-boards` seed SHALL count the Omgevingen card's number from Stackiq's schema
`clientEnvironment` (status active) and its red sub-count from Stackiq's `environmentCheck` rows with service `workplace`
and state `failed` (Stackiq keeps one current check per environment and service, so this counts environments). The card
links to Stackiq's environments page; the main page carries no "Omgevingen met storing" table. A repair step brings boards
seeded earlier in line: it fixes the card's source, removes the shipped storing table and gives a stale Issues card
("checks met een storing") its open-issues source back, and changes only placements that still hold what was shipped.

#### Scenario: A board seeded before the fix is upgraded
- GIVEN a board seeded from `conduction-boards` whose Omgevingen card reads schema `environment` and which has the shipped storing table
- WHEN Launchpad is upgraded
- THEN the card reads `clientEnvironment` and counts failed workplace checks
- AND the storing table is gone
- AND a storing table or fault count a user changed is left alone

@e2e exclude Data and a repair step; pinned by ConductionBoardsTest and RepairSeededEnvironmentsKpiTest.

### Requirement: A seeded card's view-all link sits in its footer
The `conduction` template and the `conduction-boards` seed SHALL ship the view-all links of Mijn taken ("Alle taken"),
the calendar ("Agenda"), Klanttickets ("Alle tickets") and Van Conduction ("Alle berichten") without a `placement`, so
each draws centred in the card's footer and nothing but the actions menu sits in the header's right corner. A repair
step brings boards seeded earlier in line: a stored header link with `placement: header` whose widget type, link and
label (Dutch or English) are what an earlier seed shipped loses its placement; a header link a user set on purpose, with
another link or label, stays where it is.

#### Scenario: A board seeded before the widget chrome is upgraded
- GIVEN a board seeded from `conduction-boards` whose Mijn taken card stores `headerLink` "Alle taken" with `placement: header`
- WHEN Launchpad is upgraded
- THEN the card's headerLink equals the template's, without `placement`, and "Alle taken" draws in the footer
- AND a header link with another label or link keeps `placement: header`
- AND running the upgrade again changes nothing

@e2e exclude Data and a repair step; pinned by MoveSeededViewAllLinksToFooterTest.
