## ADDED Requirements

### Requirement: REQ-DEMO-019 The kvk team lead start page opens with a greeting band with figures

The seed `kvk-boards` SHALL open the team lead start page (board kvk/LpTeamLead) with one header widget that greets the user, shows the date above the greeting and carries the team's figures at the right of the same band.

#### Scenario: Ruud's greeting band
- **GIVEN** the example set `kvk` ran and `occ launchpad:demo:load --seed kvk-boards` ran after it
- **WHEN** `ruud.hofstede` opens his start page
- **THEN** the first widget greets him by name under the date line, with tiles for "open zaken", "dagen doorlooptijd", "termijnen deze week" and "over tijd" beside the greeting
- **AND** no separate row of stat widgets follows it

#### Scenario: A figure caption in English
- **GIVEN** the same install loaded without `--lang`
- **WHEN** an English reader opens the page
- **THEN** the figure captions read in English
