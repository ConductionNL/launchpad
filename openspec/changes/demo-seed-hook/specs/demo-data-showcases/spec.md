## ADDED Requirements

### Requirement: An example set loads a demo seed through the seed hook

LaunchPad SHALL load a demo seed through one route, `DemoSeedHook`, which `occ launchpad:demo:load` and an OpenRegister example set both call. `apply(seed, options)` SHALL load the seed, give `options.password` to the users the seed creates (existing users keep theirs, unless `options.followPassword` is true: then every existing user the seed names whose password differs gets it too), write the LaunchPad preferences in `options.preferences`, mark the setup done, and return the UUIDs of the boards it created, or nothing when it created none. `revert(seed, record)` SHALL delete those boards with their children and placements and SHALL skip a board that is already gone.

#### Scenario: the Zuiddrecht set brings the boards

- **GIVEN** OpenRegister and LaunchPad are enabled and LaunchPad's `zuiddrecht` fragment names the seed hook with seed `zuiddrecht-boards`
- **WHEN** an administrator installs example set `zuiddrecht` with a run password
- **THEN** pieter's start page shows the Zuiddrecht boards, hanneke does not see the closed maintenance notice, and the users the seed created log in with the run password
- @e2e exclude {needs OpenRegister's example-set runner and cron; covered by DemoSeedHookTest and OpenRegister's ExampleSetSeedHookTest}

#### Scenario: a changed demo password reaches the seed's existing users

- **GIVEN** the set was installed with password A, so hanneke, communicatie, beheer and nieuw (made by the seed) log in with A
- **WHEN** the set runs again with password B and LaunchPad's fragment sets `followPassword`
- **THEN** they log in with B; users the seed does not name keep their password
- @e2e exclude {needs OpenRegister's example-set runner and cron; covered by DemoSeedPasswordsTest; proven on a fresh Nextcloud 35.0.4 on 23 Dec 2026}

#### Scenario: removing the set removes the boards it created

- **GIVEN** the set was installed and created board `u-1`
- **WHEN** the set is removed
- **THEN** board `u-1` and its placements are deleted, and boards the seed only updated stay
- @e2e exclude {covered by DemoSeedHookTest}
