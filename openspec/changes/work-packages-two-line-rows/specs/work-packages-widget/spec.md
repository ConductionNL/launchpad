# Delta for work-packages-widget

## ADDED Requirements

### Requirement: A placement draws two-line rows with relative due dates (REQ-WP-007)
A `work-packages` placement MAY set `content.badgePosition` (`end` or `below`) and `content.dueFormat` (`label` or
`relative`). The widget MUST pass them to its status list, and MUST use `end` and `label` when a value is absent or
not one of those.

#### Scenario: Two-line rows
- GIVEN a placement with `badgePosition` `below` and `dueFormat` `relative`
- WHEN its work packages are listed
- THEN each row shows the title and the due date relative to today on its first line, and the status pill and the
  project on its second

#### Scenario: Defaults
- GIVEN a placement without those options, or with a value outside them
- WHEN its work packages are listed
- THEN each row shows the status pill at its end and the due date as "Due {date}", as before
