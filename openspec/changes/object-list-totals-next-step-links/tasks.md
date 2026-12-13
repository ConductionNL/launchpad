# Tasks
- [x] Spec: capability object-list-host (REQ-WDG-075..081), REQ-TMPL-026 modified
- [x] `utils/objectListExtras.js`: footer sum, weight through a relation, next step pick, row link and header query builders
- [x] `ObjectListHost.vue` around CnObjectListWidget; registry renderer override; reader texts in JS and `lib/widget-text-paths.json`
- [x] `WidgetWrapper` appends `headerLink.query`
- [x] Template `conduction` v4 and seed `conduction-boards` v4 (with English): Mijn leads footer, next step, row link, pipeline link
- [x] Vitest for the utils, the host and the wrapper link; PHPUnit ConductionBoardsTest and ShippedTemplateServiceTest (crmTask and pipeline field lists)
  - 13 Dec 2026: vitest 5549 pass, 1 inherited suite error (bootReads.firstLoad.spec.js, mock without readWorkspaceApiReads); PHPUnit 7886 pass, 13 skipped
- [x] Lint: eslint clean on changed files, 1 inherited error in tests/e2e/edit-mode-save-and-publish.spec.ts; stylelint, manifest, initial-state, translation-domain, l10n parity OK
- [ ] Live check on an instance with pipelinq's conduction example set (not run here: no Nextcloud instance in this lane)
