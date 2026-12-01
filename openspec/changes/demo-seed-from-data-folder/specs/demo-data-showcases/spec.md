## ADDED Requirements

### Requirement: REQ-DEMO-014 A seed is a file in the data folder

LaunchPad SHALL treat every `data/demo-seed/<id>.json` as a seed with id `<id>`, and a file `<id>.<lang>.json` as a
translation of seed `<id>`, not as a seed. `occ launchpad:demo:load` without `--seed` SHALL load `zuiddrecht-boards`.

#### Scenario: A new seed file is a seed

- **GIVEN** a file `data/demo-seed/kvk-boards.json`
- **WHEN** an administrator runs `occ launchpad:demo:load --seed kvk-boards`
- **THEN** that seed is loaded
- **AND** `kvk-boards.en.json` is offered as its English translation, not as a seed

### Requirement: REQ-DEMO-015 A seed may use accounts another installer made

A seed with `"accounts": "existing"` SHALL NOT create, change or reset any user or group. It SHALL check that every user
and group it names exists, and SHALL refuse with a message naming each missing `user:<id>` and `group:<id>`, writing
nothing, when one is missing. When all exist it SHALL write its dashboards, shares and default dashboards as any seed.

#### Scenario: The example set ran first

- **GIVEN** the accounts and groups of the example set `kvk` exist
- **WHEN** an administrator runs `occ launchpad:demo:load --seed kvk-boards`
- **THEN** no user or group is created or changed
- **AND** `kvk-registratie` and `kvk-kcc` each have their group dashboard, and `ruud.hofstede` opens his team start page

#### Scenario: The example set did not run

- **GIVEN** the user `ruud.hofstede` does not exist
- **WHEN** an administrator runs `occ launchpad:demo:load --seed kvk-boards`
- **THEN** the command fails naming `user:ruud.hofstede`
- **AND** no dashboard is written
