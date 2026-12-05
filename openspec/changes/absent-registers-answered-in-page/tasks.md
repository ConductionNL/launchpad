# Tasks: absent-registers-answered-in-page

- [x] 1 `HideableSourceAnswers::absent()` answers `false` for hideable sources whose register does not exist (`lib/Service/HideableSourceAnswers.php`); `DashboardPayloads::firstLoad()` carries them as `sourceAnswers` when there is one
- [x] 2 `probeFirstLoadSources` takes a carried `false` as the answer and asks no question for it (`src/services/sourceAvailability.js`)
- [x] 3 Tests (`tests/Unit/Service/HideableSourceAnswersTest.php`, `tests/Unit/Controller/DashboardPayloadsTest.php`, `src/services/__tests__/sourceAvailability.spec.js`)
- [ ] 4 Live: a Frankendesk board before/after on the sandbox reference stack (PR body)
