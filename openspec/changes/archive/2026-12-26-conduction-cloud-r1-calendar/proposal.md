# Calendar widget: a missing named calendar falls back to the default one

## Why
On cloud.conduction.nl the 'Vandaag' calendar widget of the Conduction staff template failed for one account. The template names the calendar `personal`; an account whose default calendar has another URI (imported, renamed or deleted and recreated) matched nothing, and an unreadable result could fail the whole request.

## What changes
- When none of the calendars a placement names exists for the person, the widget shows the person's default calendar (the first one Nextcloud lists) and logs that it fell back. While any named calendar exists, the scope stays exact (REQ-CAL-024).
- Reading the search results can no longer fail the request: an error there becomes a `failures` entry with the real error in the log, and one event that cannot be read is skipped and logged.

## Impact
lib/Service/CalendarWidgetService.php, tests/Unit/Service/CalendarWidgetServiceTest.php.
