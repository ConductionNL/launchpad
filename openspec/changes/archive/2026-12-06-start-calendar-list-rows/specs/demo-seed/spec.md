# Delta for demo-seed

## ADDED Requirements

### Requirement: The zuiddrecht Start dashboard draws Calendar today as a ruled time list
The zuiddrecht seed's Start dashboard MUST seed its Calendar today placement with the `list` agenda layout and its
"Open calendar" link in the header, and its own CSS MUST give the list a 92px time column for that dashboard only.

#### Scenario: The calendar placement is seeded as a list with a header link
- GIVEN the zuiddrecht-boards seed is loaded
- WHEN the Start dashboard's calendar placement is read
- THEN its `agendaLayout` is `list` and its `headerLink.placement` is `header`

#### Scenario: The time column rule is scoped to the Start dashboard
- GIVEN the same seed
- WHEN the Start dashboard's custom CSS is read
- THEN it holds the rule giving the calendar list rows (`.cn-calendar-widget__list-row`) a 92px time column, scoped to that dashboard's region
