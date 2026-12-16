# The setup wizard loads the demo seeds and the shipped templates

## Why
LaunchPad's demo organisations (`data/demo-seed/*.json`) and its ready-made start page templates (`data/templates/*.json`)
could only be loaded from the command line (`occ launchpad:demo:load`, `occ launchpad:template:install`). An
administrator who installs LaunchPad from the app store has no shell, so the demo data the app ships was out of reach.
Ruben (14 Dec 2026): every app gets an example data step like decidiq's, so demo data loads from the browser.

LaunchPad already has the ADR-042 dataset step (cards with a Load button, `load-demo-data` / `skip-demo-data`), but it
offered only the generated sample values of its own schemas (`demo`).

## What changes
- The dataset step also offers every demo seed (`seed:<id>`) and every shipped template (`template:<id>`). The server
  owns the list (`DemoDataService::listChoices()`), so a card exists exactly when its seed or template can be read.
- `DemoDataServiceInterface::install()` takes the picked dataset id; `demo` remains the default, so the legacy
  `install-demo-data` action and existing callers keep working.
- A seed loads with a generated password (ISecureRandom). The password is returned once, in the response's `message`
  (which the wizard shows) and in `passwords` (account => password); it is stored nowhere.
- Loads are serialised with an exclusive lock, so two administrators clicking Load at once cannot create the same
  accounts twice. An unknown id is refused before anything loads.
- Nothing is preselected and nothing loads on a fresh install: a seed creates accounts, so it is only ever loaded when an
  administrator picks it.

## Not in this change
- OpenRegister example sets (`occ openregister:example-set:install`): LaunchPad ships no register example set of its
  own. Its seeds are the start pages of the example sets other apps load.
