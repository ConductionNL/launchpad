# Tasks: calendar-search-in-scope

- [x] 1 `SubscribedCalendarSearch::search()` takes the placement's calendars (`principals`) and skips a calendar outside them; `CalendarWidgetService::fetchInternalEvents()` passes them (`lib/Service/SubscribedCalendarSearch.php`, `lib/Service/CalendarWidgetService.php`)
- [x] 2 Test: a calendar outside the scope is never searched, one named by its name is (`tests/Unit/Service/CalendarWidgetServiceTest.php`)
- [x] 3 Live: events read before/after on the sandbox reference stack (PR body): sequential medians of 31 x 3 interleaved rounds, 134/140/133 -> 105/105/117 ms and 135/137/113 -> 107/94/118 ms, identical answers
