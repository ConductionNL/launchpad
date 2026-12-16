# Tasks

- [x] `DemoDatasetChoices`: seeds and templates as dataset cards, load with lock, generated password shown once
- [x] `DemoDataService::listChoices()` adds them; `install(string $dataset = 'demo')` routes `seed:` / `template:` ids
- [x] `SetupController` passes the picked id to `install()` and returns `passwords` when accounts were created
- [x] Unit tests: `DemoDatasetChoicesTest`, `SetupControllerTest` (seed card, template card)
