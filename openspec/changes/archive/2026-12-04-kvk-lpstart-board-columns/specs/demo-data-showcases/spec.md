## ADDED Requirements

### Requirement: REQ-DEMO-021 The kvk registratie page keeps its board's column proportions

The `registratie` dashboard of the seed `kvk-boards` SHALL lay out its first row in the proportions 6:5:5 and its news
row in 2:1, on a grid whose column count holds both exactly, and SHALL draw its team strip as a plain card.

#### Scenario: A registratie colleague opens launchpad at 1440px

- **GIVEN** the example set `kvk` ran and `occ launchpad:demo:load --seed kvk-boards` ran after it
- **WHEN** `sanne.verhoeven` opens `/apps/launchpad/` in a 1440px window
- **THEN** "Vandaag eerst" is 1.2 times as wide as "Mijn werkvoorraad" and "Agenda"
- **AND** "Nieuws van KVK" is twice as wide as "Werkinstructies"
- **AND** the "Team registratie Utrecht" card has a 1px top line and 8px corners
