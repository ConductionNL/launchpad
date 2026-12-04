## ADDED Requirements

### Requirement: The widget's counts and all-cases link are optional
The `assigned-cases` widget MUST show the counts per status and the "All n open cases" link unless its content sets
`showCounts: false` or `showAllLink: false` respectively; with `showCounts: false` it MUST pass no counts to the list
and with `showAllLink: false` it MUST NOT render the link. Its form MUST keep content keys it does not edit.

#### Scenario: Defaults
- GIVEN an `assigned-cases` widget whose content sets neither key, and more open cases than its limit
- WHEN it renders
- THEN the counts per status and the "All n open cases" link MUST show

#### Scenario: Both off
- GIVEN an `assigned-cases` widget with `showCounts: false` and `showAllLink: false`
- WHEN it renders
- THEN the list MUST get no counts, still list its cases, and the link MUST NOT render
