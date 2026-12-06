# Proposal: calendar-search-in-scope

## Why

`GET /api/widgets/calendar/{placementId}/events` answered in ~130-137 ms on the
sandbox reference stack with dossiq and pipelinq installed (ADR-124 API rule:
<= 100 ms; Nextcloud's own request floor there is ~80-90 ms). An excimer
profile of the read shows ~33 ms in `CalendarWidgetService::getEvents`, of
which `SubscribedCalendarSearch::search` takes ~27 ms: it enumerates every
calendar of the user (`getCalendarsForPrincipal`, ~18 ms) and then SEARCHES
every one the manager did not search already, OpenRegister's register
calendars included (~9 ms), although the widget names only `personal` and the
matches of every other calendar are dropped by the scope filter afterwards.

## What

`SubscribedCalendarSearch::search()` takes the placement's calendars and does
not search a calendar outside them (matched by key, uri or name, the same
identifiers the scope filter keeps a match by). The events the widget gets are
unchanged; only searches whose matches were thrown away are no longer made.
The enumeration itself stays: a calendar the placement names by key or name
can only be found by listing them.
