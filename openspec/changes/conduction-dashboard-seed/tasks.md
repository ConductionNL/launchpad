# Tasks

- [x] `today-first` widget: renderer (`TodayFirstWidget.vue`), form (`TodayFirstWidgetForm.vue`), registry entry, `lib/widget-types.json`, `lib/widget-text-paths.json`, picker line, sample (REQ-TFW-001..005)
- [x] Summary counts read a Nextcloud dashboard widget (`type: "nc-widget"`, `widgetId`, `limit`); the title widget reads the same counts (REQ-TFW-002)
- [x] Unit tests: `TodayFirstWidget.spec.js`, `TodayFirstWidgetForm.spec.js`, `titleSummary.spec.js`, `tileCount.spec.js`, golden props recorded
- [x] Shipped template `conduction` (board conduction/LpToday with the hero) and `commonground-werkplek` (board commonground/LpWorkspace) in `ShippedTemplateServiceInterface::SHIPPED_IDS` (REQ-TMPL-024, REQ-TMPL-025)
- [x] Register fixtures `pipelinq-client`, `tasks-nc-task`; `pipelinq-ticket` refreshed (adds `reference`)
- [x] Demo seed `conduction-boards` with English strings, a first-run user and one example file
- [x] `ConductionBoardsTest`: the hero's fields exist, no faked figures, no operator named, the seed page equals the template
- [x] Conduction staff's "Naar mijn zaken" and "Mijn zaken" read pipelinq tickets, not dossiq cases (Ruben, 12 Dec)
- [x] Motion from board block 13 "Beweging": hero mesh drift, row entrance and number lift (REQ-TFW-006); cards enter in reading order, figure lift, hairline and row hover, `--lp-motion-*` tokens, all off under reduced motion (REQ-MOT-001..003)
- [x] "Mijn klanten" becomes "Mijn leads" on pipelinq `lead` (REQ-TMPL-026); template and seed version 3
- [x] "Mijn leads" closes the board gaps (REQ-TMPL-026, decision D-N7): open and weighted sum, next step, rows open the lead in pipelinq, "Pijplijn Uitbreidingen" opens that pipeline; template version 4, seed version 4. Needs nextcloud-vue `object-list-totals-next-step-links`
- [ ] Ruben: install `conduction` on cloud.conduction.nl and check the people widget's group id there (decision 2 in the hand-back)
- [ ] Pixel pass against the Fable lane's TodayFirst board once it is merged; tune `--today-first-*` in the thematiq conduction theme
- [ ] Gaps 1 to 7 of the proposal, each its own change
