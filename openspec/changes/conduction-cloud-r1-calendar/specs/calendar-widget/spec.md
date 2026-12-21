## ADDED Requirements

### Requirement: A missing named calendar falls back to the default calendar (REQ-CAL-040)
When none of the calendars a placement names exists for the signed-in person, the widget MUST show the events of that person's default calendar and MUST log the fallback. While at least one named calendar exists, only the named calendars MUST be shown.

#### Scenario: The template names personal, the account has agenda
- GIVEN a placement naming `personal` and an account whose calendars are `agenda` and a shared `team` calendar
- WHEN the widget loads today's events
- THEN it MUST show the events of `agenda` and not those of `team`

@e2e exclude covered by tests/Unit/Service/CalendarWidgetServiceTest.php::testAMissingNamedCalendarFallsBackToTheDefaultCalendar (phpunit; asserts the default calendar's events only and the logged fallback)

### Requirement: Reading events never fails the widget (REQ-CAL-041)
An error while reading the calendar search results MUST be answered as a failure entry with the real error in the log, never as a failed request.

#### Scenario: An unreadable event
- GIVEN one event in the person's calendar that cannot be read
- WHEN the widget loads
- THEN the other events MUST be shown and the error MUST be logged

@e2e exclude covered by tests/Unit/Service/CalendarWidgetServiceTest.php::testOneUnreadableEventIsSkippedAndLogged (phpunit; one corrupt event of three, the other two listed, one warning logged)
