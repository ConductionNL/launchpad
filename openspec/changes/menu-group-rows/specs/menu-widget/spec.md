## ADDED Requirements

### Requirement: REQ-MENU-015 A menu placement can draw its groups as headings over indented links
A menu placement with `content.groupRows: true` MUST draw each group as a heading row of at least 34px with a chevron
at its start that opens and closes the group, and the group's links under it, indented along a straight rule, on the
card's 18px inset. A placement without the option, or with any other value, MUST keep the flat link list.

#### Scenario: The intranet menu on the start page
- GIVEN a menu placement in tree style, opened fully, with `content.groupRows: true`
- WHEN the dashboard renders
- THEN each group heading shows its chevron at the start, pointing down
- AND the group's links stand 22px in from a 2px rule

#### Scenario: The organisation menu keeps its look
- GIVEN a menu placement without `groupRows`
- WHEN the dashboard renders
- THEN the placement is not marked `launchpad-widget--menu-group-rows`
