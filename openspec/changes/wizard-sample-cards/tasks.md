# Tasks: wizard-sample-cards

Do not build before this change is merged (Ruben reviews the spec first; coordinator 28 Nov 2026 19:40Z).

- [x] Backend: `GET /api/admin/demo-showcases` adds `dashboardCount` and `widgetCount` counted from the archive, and `wizardSample` with the wizard samples first in REQ-DEMO-012's order (PHPUnit in the showcase list service/controller tests; Newman's list request asserts the new keys)
- [x] Bundle the `zuiddrecht-kcc` showcase (queue, live waiting time, knowledge base links; widget types per REQ-DEMO-005), with its name and description in en and nl
- [x] `SetupWizardModal.vue` step 3: intro line and sample cards per REQ-WIZ-005 (Load / busy / Loaded pill / error on the card), in its own component under `src/components/`; drop `AdminDemoData` and `demoChoice` from the wizard and the install on Next
- [x] Translations (en, nl and every shipped locale) for the intro line, Load, Loaded and the count line (plural forms)
- [x] Vitest: the cards render from the list, Load installs and shows Loaded, a failure stays on its card, Next installs nothing (`src/modals/__tests__/SetupWizardModal.spec.js` and the new component's spec)
- [x] Playwright `tests/e2e/setup-wizard.spec.ts`: step 3 cards, Load then Loaded, Back keeps Loaded, Next installs nothing (live 29 Nov on NC 34: the 8 step-3 tests green, setup-wizard + demo-showcase specs 35/37, the 2 reds need docker occ in the sandbox)
- [x] Live check against board LpInstellen (pixel pass of step 3) and the speed rule (29 Nov, NC 34 sandbox: step 3 matches the board card for card, loaded and unloaded; GET /api/admin/demo-showcases 34 ms median, archive counting ~0.3 ms)
