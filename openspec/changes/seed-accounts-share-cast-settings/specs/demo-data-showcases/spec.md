## MODIFIED Requirements

### Requirement: REQ-DEMO-043 An example set loads a demo seed through the seed hook

`apply(seed, options)` SHALL also write the Nextcloud settings in `options.userSettings` (each an `app`, `key` and `value`) for every user the seed lists. Only the first-run wizard's `show`, the weather status location (`mode`, `address`, `lat`, `lon`, `altitude`) and an app's `support-dialog-seen` flag SHALL be accepted; any other entry SHALL refuse the call before anything is written. A value that already matches SHALL NOT be written. `revert(seed, record)` SHALL put each old value back, or delete the key when there was none, and SHALL leave a value that changed after the seed wrote it.

#### Scenario: seed accounts get the cast's clean first visit

- **GIVEN** an account the demo seed creates and a fragment listing `firstrunwizard show`, the weather location and a support-dialog flag
- **WHEN** the seed runs
- **THEN** that account holds the same values the zuiddrecht set gives its cast
- @e2e exclude {needs OpenRegister's example-set runner and cron; covered by DemoSeedHookTest and DemoSeedUserSettingsTest}

#### Scenario: removing the seed puts the settings back

- **GIVEN** the seed wrote those settings
- **WHEN** the seed is removed
- **THEN** every value the seed wrote is put back as before, and a value changed since stays
- @e2e exclude {covered by DemoSeedUserSettingsTest}
