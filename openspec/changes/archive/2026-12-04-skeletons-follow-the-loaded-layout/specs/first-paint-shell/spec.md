# Delta: first-paint-shell

## ADDED Requirements

### Requirement: A list waits in the rows it loads into

A placement's placeholder SHALL be, in order: its own `placeholder` declaration, the shape its content asks for under
`first-paint-kinds.json` `byContent`, its type's registry declaration, the Nextcloud widget's, the fallback table, and
`rows`. The server's first paint and the mounted card SHALL resolve the same shape.

#### Scenario: Vandaag eerst waits in dated rows

- GIVEN an `attention` placement with `content.layout` `list`
- WHEN the page is first painted and when the card mounts
- THEN both draw `dated` rows

#### Scenario: Mijn werkvoorraad waits in marked rows

- GIVEN an `object-list` placement whose content has a `rowMark`
- WHEN the page is first painted
- THEN it draws `marked` rows

#### Scenario: Agenda waits in timed rows

- GIVEN a `calendar` placement in agenda view (or without a view mode)
- WHEN the page is first painted
- THEN it draws `timed` rows; in month or week view a block
