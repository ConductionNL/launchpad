## ADDED Requirements

### Requirement: The dataset step offers the demo seeds and shipped templates
The first-time setup wizard's dataset step SHALL offer, besides "None" and the generated example data, one card per
readable demo seed (id `seed:<seedId>`) and one per shipped template (id `template:<templateId>`). None of them SHALL be
preselected or loaded without an administrator picking it.

#### Scenario: An administrator loads a demo organisation from the wizard
- GIVEN a fresh LaunchPad install
- WHEN the administrator opens the setup wizard
- THEN the dataset step shows a card for each demo seed and each shipped template
- AND nothing has been loaded yet

#### Scenario: An unknown dataset is refused
- WHEN the wizard posts a dataset id no card answers to
- THEN the response is a 400 and nothing loads

@e2e exclude Server-side choice list; pinned by DemoDatasetChoicesTest and SetupControllerTest.

### Requirement: A seed's accounts get a generated password shown once
Loading a demo seed from the wizard SHALL give the accounts it creates a password generated for that load, return it
once in the response (in the shown message and as `passwords`), and store it nowhere. Concurrent loads SHALL be
serialised; a second load while one runs is refused.

#### Scenario: The administrator loads a seed
- WHEN the administrator clicks Load on a seed card
- THEN the accounts the seed created are listed with their password in the response
- AND the password is not written to app config

#### Scenario: Two loads at once
- WHEN a load starts while another is running
- THEN the second is refused and loads nothing

@e2e exclude Password generation and locking; pinned by DemoDatasetChoicesTest.
