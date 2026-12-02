## ADDED Requirements

### Requirement: REQ-CAL-023 A subscribed calendar shows its events

The calendar widget SHALL show the events of a subscribed calendar (a webcal subscription of the signed-in user) that the placement names by key, uri or name, the same as an own calendar. A calendar SHALL be searched once.

#### Scenario: A pupil's timetable subscription on her start page

- **GIVEN** `vo-leerling-121`'s Nextcloud Calendar subscribes to her learniq timetable feed as `Lesrooster`
- **AND** her start page's calendar widget names `personal` and `Lesrooster`
- **WHEN** she opens launchpad on a school day
- **THEN** the widget lists that day's lessons with their rooms

#### Scenario: A subscription the placement does not name stays out

- **GIVEN** the same subscription
- **WHEN** a calendar widget names only `personal`
- **THEN** no lesson from `Lesrooster` is listed
