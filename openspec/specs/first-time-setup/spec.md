# first-time-setup Specification

## Purpose
The first-time setup wizard gets a new LaunchPad installation to a working state. The operator picks an example dataset on a card and loads it from that card, and the setup status reports every step the manifest declares. This capability defines those steps and what the server accepts and refuses while running them.

## Requirements

### Requirement: Each example data card loads itself

The `demo-data` setup step MUST be a cards choice step with `loadAction: load-demo-data`. The setup wizard MUST NOT carry a separate run-action step that loads the picked dataset.

#### Scenario: The operator loads a dataset from its card

- GIVEN the setup wizard shows the example data cards
- WHEN the operator presses Load on a card
- THEN the wizard posts `{ "dataset": <card value> }` to `/api/setup/action/load-demo-data`
- AND the server loads that dataset
- AND the server records the dataset as the pick only after the load succeeds
- @e2e exclude the card and its spinner are CnSetupWizard UI, tested in nextcloud-vue; the posted body is covered by tests/Unit/Controller/SetupControllerTest.php

#### Scenario: An unknown dataset is refused

- GIVEN a dataset id that no card offers
- WHEN it is posted to `/api/setup/action/load-demo-data`
- THEN the server answers 400 with `success: false`
- AND nothing is loaded or stored
- @e2e tests/e2e/spec-coverage/demo-data-setup-step.spec.ts

@e2e exclude covered by SetupControllerTest::testAnUnknownPostedDatasetIsRefusedAndNothingLoads (phpunit)

#### Scenario: A call without a body keeps working

- GIVEN a dataset was stored through `/api/setup/config`
- WHEN `/api/setup/action/load-demo-data` is called without a body
- THEN the stored dataset is loaded
- @e2e tests/e2e/spec-coverage/demo-data-setup-step.spec.ts

@e2e exclude covered by SetupControllerTest::testLoadReportsHowMuchLanded (phpunit)

#### Scenario: A failed load leaves the step open

- GIVEN the load of the posted dataset fails
- WHEN the server answers
- THEN the answer carries `success: false`
- AND no pick or decision is stored
- @e2e exclude needs a load that fails on a live instance; covered by tests/Unit/Controller/SetupControllerTest.php

### Requirement: Setup status reports every manifest step

`GET /api/setup/status` MUST report a `done` state for every step id in `manifest.setup.steps`.

#### Scenario: The status ids match the manifest

- GIVEN the LaunchPad manifest
- WHEN an administrator reads `/api/setup/status`
- THEN `steps` holds an entry for every manifest step id
- AND the retired load step is not reported
- @e2e tests/e2e/spec-coverage/demo-data-setup-step.spec.ts

@e2e exclude covered by SetupControllerTest::testStatusReportsEveryManifestStepId (phpunit)

### Requirement: The dataset step offers the demo seeds and shipped templates
The first-time setup wizard's dataset step SHALL offer, besides "None" and the generated example data, one card per
readable demo seed (id `seed:<seedId>`) and one per shipped template (id `template:<templateId>`). None of them SHALL be
preselected or loaded without an administrator picking it.

#### Scenario: An administrator loads a demo organisation from the wizard
- GIVEN a fresh LaunchPad install
- WHEN the administrator opens the setup wizard
- THEN the dataset step shows a card for each demo seed and each shipped template
- AND nothing has been loaded yet

@e2e exclude covered by DemoDatasetChoicesTest::testEveryShippedSeedAndTemplateIsAChoice (phpunit)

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

@e2e exclude covered by DemoDatasetChoicesTest::testASeedLoadsWithAGeneratedPasswordShownForTheAccountsItCreated (phpunit; DemoDatasetChoices holds no config service, so the password can only leave in the answer)

#### Scenario: Two loads at once
- WHEN a load starts while another is running
- THEN the second is refused and loads nothing

@e2e exclude Password generation and locking; pinned by DemoDatasetChoicesTest.
