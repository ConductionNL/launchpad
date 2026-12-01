## ADDED Requirements

### Requirement: REQ-ATT-008 The feed can draw ruled rows with a when column

An attention placement whose `content.layout` is `rows` SHALL draw each item as one link row with a when column, the
title, the reason under it and a chevron, rows separated by a 1px rule, without app chip, action button or filter field.
The when column SHALL show the value of the record field named by `content.whenField`: its time when it falls today with
a time, "today" when it falls today without one, else the day and short month; it SHALL be empty without a field or a
value. The when column SHALL take the colour of the item's severity. A placement without `layout: rows` SHALL render as
before.

#### Scenario: Records as rows

- **GIVEN** a placement with `layout` `rows`, `itemCards` true and `whenField` `deadline`, and records due today at
  11:00, today (date only) and on 3 December
- **WHEN** the widget renders on 1 December
- **THEN** the rows read "11:00", "today" and "3 dec" in front of their titles, each row links to its record, and no
  action button shows

#### Scenario: No when field

- **GIVEN** a placement with `layout` `rows` and no `whenField`
- **WHEN** the widget renders
- **THEN** the when column is empty

#### Scenario: Default unchanged

- **GIVEN** a placement without `layout`
- **WHEN** the widget renders
- **THEN** it shows the bordered lines with the app chip and the action button, as before
