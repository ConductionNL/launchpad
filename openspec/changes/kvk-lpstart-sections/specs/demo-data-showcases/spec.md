## ADDED Requirements

### Requirement: REQ-DEMO-017 The kvk registratie start page shows the sections of its board

The seed `kvk-boards` SHALL give the registratie start page (board kvk/LpStart) the board's shortcut row, news and work
instructions as configuration of existing widgets, and SHALL seed the news as announcements for the group
`kvk-registratie`.

#### Scenario: A registratiemedewerker reads the news

- **GIVEN** the example set `kvk` ran and `occ launchpad:demo:load --seed kvk-boards` ran after it
- **WHEN** `sanne.verhoeven` opens her start page
- **THEN** "Nieuws van KVK" lists "Nieuwe werkinstructie UBO-opgave vanaf 1 december", "Storing Mijn KVK verholpen" and
  "Balie Utrecht op zaterdag 5 december open", newest first

#### Scenario: The shortcut row

- **GIVEN** the same install
- **WHEN** `sanne.verhoeven` opens her start page
- **THEN** "Snel naar" shows eight shortcuts in one row, from "Werkvoorraad" to "Verlof en rooster", each with an icon above its label
