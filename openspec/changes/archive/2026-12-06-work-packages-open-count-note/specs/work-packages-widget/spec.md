# Delta for work-packages-widget

## ADDED Requirements

### Requirement: A placement notes the number of open work packages (REQ-WP-006)
A `work-packages` placement MAY set `content.noteOpenCount`. When it is `true` and the work packages were read, the
widget MUST report "<n> open" (the number it lists) as the card's header note, preceded by the placement's
`headerNote` and " · " when that is set. Otherwise it MUST NOT report a note.

#### Scenario: The note follows the source name
- GIVEN a placement with `headerNote` "OpenProject" and `noteOpenCount` true
- WHEN four work packages are listed
- THEN the card's header note reads "OpenProject · 4 open"

#### Scenario: The count alone without a headerNote
- GIVEN a placement with `noteOpenCount` true and no `headerNote`
- WHEN one work package is listed
- THEN the card's header note reads "1 open"

#### Scenario: No option or no read, no note
- GIVEN a placement without `noteOpenCount`, or a read that failed
- WHEN the widget has loaded
- THEN the widget reports no header note
