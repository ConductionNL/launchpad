# Delta for work-packages-widget

## ADDED Requirements

### Requirement: A placement chooses the row layout and due date wording (REQ-WP-007)
A `work-packages` placement MAY set `content.badgePosition` (`end` or `below`) and `content.dueFormat` (`label` or
`relative`). The widget MUST pass them to its status list. An absent or unknown value MUST keep `end` and `label`.

#### Scenario: Two-line rows with relative due dates
- GIVEN a placement with `badgePosition` "below" and `dueFormat` "relative"
- WHEN the work packages are listed
- THEN each status pill sits under its title and a due date of today reads "today"

#### Scenario: Defaults stay
- GIVEN a placement without these options, or with a value the list does not know
- WHEN the work packages are listed
- THEN each row keeps its pill at the end and its due date as "Due <date>"
