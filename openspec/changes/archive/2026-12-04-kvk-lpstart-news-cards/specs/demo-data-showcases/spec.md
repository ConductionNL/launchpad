## ADDED Requirements

### Requirement: REQ-DEMO-022 The kvk registratie page shows news and instructions on the page ground

The `registratie` dashboard of the seed `kvk-boards` SHALL show "Nieuws van KVK" as a heading on the page ground over
one card per announcement, and "Werkinstructies" as a heading on the page ground over one link row per instruction,
each with its header link.

#### Scenario: A registratie colleague reads the news
- **GIVEN** the example set `kvk` ran and `occ launchpad:demo:load --seed kvk-boards` ran after it
- **WHEN** `sanne.verhoeven` opens `/apps/launchpad/`
- **THEN** "Nieuws van KVK" heads three news cards side by side, with "Alle berichten" on its right
- **AND** "Werkinstructies" heads four instruction rows, with "Alle instructies" on its right
