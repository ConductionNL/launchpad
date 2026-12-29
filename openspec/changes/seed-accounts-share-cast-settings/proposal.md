## Why

The accounts LaunchPad's demo seed creates (hanneke, communicatie, beheer, nieuw) sit outside the example set's cast, so OpenRegister's Nextcloud settings (REQ-EXS-029/030) skip them. A visitor who signs in as one of them meets the first-run wizard, an empty weather widget and the support letters that pieter never sees.

## What changes

- `DemoSeedHook` takes a `userSettings` option: a list of `app`, `key`, `value` written for every user the seed lists. A new `DemoSeedUserSettings` class accepts only Nextcloud's own settings (the first-run wizard `show`, the weather status location, and each app's support-dialog-seen flag), records every old value and puts it back on revert.
- LaunchPad's `zuiddrecht` fragment lists the settings the set gives its cast.

Route chosen: extend the seed hook, because the seed's accounts are created by LaunchPad, not by the set, and making them cast members would move their definition into OpenRegister.

## Impact

LaunchPad only. Spec: `demo-data-showcases`, REQ-DEMO-043.
