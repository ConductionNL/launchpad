# Tasks: demo-seed-hook

- [x] 1. `DemoSeedHook` (`apply`, `revert`, `load`, `markSetUp`); `DemoLoadCommand` loads through it
- [x] 2. `lib/Settings/example-sets/zuiddrecht.json`: the seed hook with seed `zuiddrecht-boards`, `retireShowcases`, hanneke's dismissed notice
- [x] 3. Unit tests: `DemoSeedHookTest`; `DemoLoadCommandTest` unchanged
- [x] 4. Proof on a fresh Nextcloud with OpenRegister's config line (OpenRegister change example-sets-from-config, task 4.1)
  - Done in OpenRegister's example-sets-from-config tasks 4.1 and 4.1c: a fresh Nextcloud 35.0.4 with the zuiddrecht-prod pins and the config line, where the seven demo users log in and see their start pages. After two password changes in the config line, the users this seed created (hanneke, communicatie, beheer, nieuw) log in with the newest password through `followPassword`. Task 4.2 repeated it through the wizard on a second fresh instance.
