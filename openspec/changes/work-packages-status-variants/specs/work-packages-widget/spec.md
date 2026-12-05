# Delta for work-packages-widget

## ADDED Requirements

### Requirement: A placement colours a status by name (REQ-WP-005)
A `work-packages` placement MAY set `content.statusVariants`, a map of status name to badge variant. The widget MUST
draw a status in the variant the map names for it when that is one of the badge's variants (`default`, `primary`,
`success`, `warning`, `error`, `info`, `purple`, `teal`), and in `info` otherwise.

#### Scenario: A mapped status takes its variant
- GIVEN a placement with `statusVariants` `{"New": "default"}`
- WHEN a work package with status "New" is listed
- THEN its status badge is drawn in the `default` variant

#### Scenario: Any other status keeps info
- GIVEN the same placement
- WHEN a work package with status "In progress" is listed
- THEN its status badge is drawn in the `info` variant

#### Scenario: An unknown variant or no map changes nothing
- GIVEN a placement whose `statusVariants` is absent, not a map, or names a variant the badge does not know
- WHEN its work packages are listed
- THEN every status badge is drawn in the `info` variant
