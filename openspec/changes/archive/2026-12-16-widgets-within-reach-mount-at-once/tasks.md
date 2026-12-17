# Tasks: widgets-within-reach-mount-at-once

- [x] 1 `inFirstReach()` (first screen + one viewport height) in `src/utils/firstViewport.js`; the first-load and view renderer preloads use it
- [x] 2 `WidgetWrapper.mountsAtOnce` uses `inFirstReach()` instead of `inFirstViewport()`
- [x] 3 Tests (`src/utils/__tests__/firstViewport.spec.js`, `src/components/__tests__/WidgetWrapper.spec.js`)
- [x] 4 Live: Zuiddrecht marieke Permits team before/after on the sandbox reference stack (PR body)
