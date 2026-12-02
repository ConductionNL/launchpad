## ADDED Requirements

### Requirement: REQ-WDG-058 A widget's reported total shows after the title
When a widget's renderer reports a numeric `count` in its `header` event, the card SHALL draw that number right after
the card title. A later `header` payload without a numeric `count` SHALL remove it. The number SHALL take its look from
the `--cn-widget-count-*` variables (`background`, `padding`, `radius`, `color`, `font-size`, `font-weight`, `align`),
a small chip when none is set.

#### Scenario: list with headerCount
- GIVEN an object-list placement titled "Termijnen in gevaar" with `content.headerCount: true` and six matching records
- WHEN the page renders
- THEN the card head reads "Termijnen in gevaar" followed by "6"

#### Scenario: no count reported
- GIVEN a placement whose widget reports no `count`
- THEN the card head shows no number after the title
