## ADDED Requirements

### Requirement: The La Frankendesk start page follows board LpToday
The `today` dashboard of seed `frankendesk-boards` MUST open with a full-width `title` band with figures,
followed by the rows of board LpToday: Vandaag eerst, Agenda and Element; Mijn zaken, Klantvragen and
Documenten; the Je werkplek heading with eight app tiles; Nieuws van het bureau and Team werkplekken.

#### Scenario: The start page reads in the board's order
@e2e exclude Seed file check
- GIVEN `data/demo-seed/frankendesk-boards.json`
- WHEN the `today` dashboard's widgets are read by row
- THEN the first is a `title` band over all 48 columns and the cards follow in the board's order

#### Scenario: Every Dutch text is used
@e2e exclude Seed file check: DemoSeedIntegrityTest
- GIVEN `frankendesk-boards.nl.json`
- WHEN its keys are compared with the texts of the seed
- THEN every key MUST be a text of the seed
