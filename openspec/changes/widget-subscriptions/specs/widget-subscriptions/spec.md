## ADDED Requirements

### Requirement: A widget reads again when a source it shows changes
A widget that reads OpenRegister objects SHALL subscribe to changes of the register and schema pairs it reads, and SHALL
read again when a `cn:objects-changed` event names one of them (a part the event leaves out matches every pair). It SHALL
forget cached counts of that pair before reading, SHALL keep what it shows until the new answer arrives, and SHALL stop
listening when it unmounts. A widget whose source sends no such event keeps its own refresh.

#### Scenario: A task ticked in Mijn taken leaves Vandaag eerst
- GIVEN the Vandaag board with Mijn taken and the today-first hero, both showing the open task "Gherson en Johan bij
  dossiq betrekken", and the banner saying "Je hebt 1 open taak"
- WHEN the reader ticks the task in Mijn taken
- THEN the task leaves the hero's rows and the banner recounts, without a page reload

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/TodayFirstWidget.spec.js 'drops a task ticked elsewhere and recounts the sentence, without a reload' (vitest)

#### Scenario: A change of another source reads nothing
- GIVEN the today-first hero reading tasks
- WHEN a lead is saved elsewhere on the board
- THEN the hero does not read again

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/TodayFirstWidget.spec.js 'ignores a change of a source it does not show, and stops listening once unmounted' (vitest)

#### Scenario: A burst of changes
- GIVEN a widget reading tasks
- WHEN three tasks are ticked before its read settles
- THEN it reads once more after that read, not three times

@e2e exclude covered by src/services/__tests__/widgetSubscriptions.spec.js 'folds a burst of changes into one more read after the running one' (vitest)

#### Scenario: A cached count is not reused after a write
- GIVEN a tile count of tasks read less than a minute ago
- WHEN a task changes
- THEN the next read of that count asks the server, and other counts stay cached

@e2e exclude covered by src/services/__tests__/widgetSubscriptions.spec.js 'forgets the cached count of the changed pair, so the reread asks the server' (vitest)
