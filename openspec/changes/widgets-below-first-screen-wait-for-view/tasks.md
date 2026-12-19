# Tasks: widgets-below-first-screen-wait-for-view

- [x] 1. `WidgetWrapper` mounts its content at once only on the first screen (`inFirstViewport`), and watches the visible area only (`WIDGET_ROOT_MARGIN = '0px'`) for content further down (`src/components/WidgetWrapper.vue`)
- [x] 2. Test: a widget one and a half screens down is left to the observer with rootMargin `0px`; one on the first screen mounts at once (`src/components/__tests__/WidgetWrapper.spec.js`)
- [ ] 3. Proof: the Workspace budget and workspace-first-paint in a full CI dispatch of ci.yml on the branch (before: dispatch 50532477850, 1429 ms, +727 over the floor, first content 1137 ms)
- [x] 4. The Workspace carries the events read of up to two visible agenda calendar widgets on the first screen (`lib/Controller/CalendarBootWindows.php`, `lib/Controller/WorkspaceApiReads.php`), under the window CnCalendarWidget asks in the user's stored time zone; tests in `tests/Unit/Controller/WorkspaceApiReadsTest.php`. Before: dispatch 50546328366 on 525bfea, calendar events 334-352 ms per warm load on the load path
