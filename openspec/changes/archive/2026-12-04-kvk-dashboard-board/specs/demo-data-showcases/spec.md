## ADDED Requirements

### Requirement: REQ-DEMO-017 The kvk seed's KCC page carries the widgets of its board

The `kcc` dashboard of the seed `kvk-boards` SHALL show, in this order, the reader's open cases, the reader's open
contact questions, the agenda, news, mail and recent files, three to a row.

#### Scenario: A KCC colleague opens launchpad

- **GIVEN** the example set `kvk` ran and `occ launchpad:demo:load --seed kvk-boards` ran after it
- **WHEN** `esmee.vos` opens `/apps/launchpad/`
- **THEN** the first row shows "Mijn werk" (Dossiq cases), "Vragen van het KCC" (Pipelinq tickets) and "Agenda"
- **AND** the second row shows "Nieuws van KVK", "Mail" and "Recente bestanden"
