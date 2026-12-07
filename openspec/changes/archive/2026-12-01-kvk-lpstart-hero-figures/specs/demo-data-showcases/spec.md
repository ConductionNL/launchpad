## ADDED Requirements

### Requirement: REQ-DEMO-018 The kvk registratie start page opens with a greeting band with figures

The seed `kvk-boards` SHALL open the registratie start page (board kvk/LpStart) with one header widget that greets the user, shows the date above the greeting and carries the user's four figures at the right of the same band.

#### Scenario: Sanne's greeting band
- **GIVEN** the example set `kvk` ran and `occ launchpad:demo:load --seed kvk-boards` ran after it
- **WHEN** `sanne.verhoeven` opens her start page
- **THEN** the first widget greets her by name under the date line, with tiles for "zaken op mijn naam", "termijnen deze week", "over tijd" and "vragen van het KCC" beside the greeting, each showing her own count
- **AND** no separate row of stat widgets follows it

#### Scenario: A figure caption in English
- **GIVEN** the same install loaded without `--lang`
- **WHEN** an English reader opens the page
- **THEN** the figure captions read in English
