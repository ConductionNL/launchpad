## ADDED Requirements

### Requirement: REQ-DEMO-020 The kvk seed's KCC page greets on the page ground

The `kcc` dashboard of the seed `kvk-boards` SHALL open with a header widget that greets the reader with today's date
above the greeting, drawn on the page ground without a card or a page title.

#### Scenario: A KCC colleague opens launchpad

- **GIVEN** the example set `kvk` ran and `occ launchpad:demo:load --seed kvk-boards` ran after it
- **WHEN** `esmee.vos` opens `/apps/launchpad/`
- **THEN** the page opens with today's date and "Goedemorgen, Esmée" (by time of day) as the heading, without a card
- **AND** the row "Mijn werk", "Vragen van het KCC", "Agenda" starts directly under it
