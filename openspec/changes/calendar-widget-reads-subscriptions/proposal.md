# The calendar widget shows a subscribed calendar

## Why

The calendar widget's picker lists every calendar of the user, subscriptions included (`IManager::getCalendarsForPrincipal`), but events came only from `IManager::search()`, which searches the user's own calendars and never a subscription. A placement that picked a subscribed calendar stayed empty.

Zuiddrecht College (workspace-demo `education`, Ruben 2 Dec 2026) needs exactly that: each teacher's and pupil's Nextcloud Calendar subscribes to their learniq timetable feed (`occ dav:create-subscription <uid> Lesrooster <feed url>`), and the start page's "De rest van vandaag" (board vaartveld/LpStart) shows those lessons.

## What changes

- `CalendarWidgetService` also searches the signed-in user's calendars that `IManager::search()` does not reach (their subscriptions), each match tagged with its calendar's key, uri, name and colour, so the placement's `internalCalendars` selects it by key, uri or name like any calendar.
- Seed `zuiddrecht-college-boards`: the calendar widgets name `Lesrooster` beside `personal`.
