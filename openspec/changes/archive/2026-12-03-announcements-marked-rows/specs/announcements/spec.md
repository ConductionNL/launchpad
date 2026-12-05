## ADDED Requirements

### Requirement: REQ-ANN-013 Compact announcement rows can be marked

The announcements widget's compact display SHALL, when the placement sets `content.itemLayout: 'marked'`, draw a
straight bar before each row in the colour `--announcements-row-mark-color` (else the primary colour) and keep each
title on one line, cut with an ellipsis. Without the option the compact display SHALL render as before. The `full` and
`cards` displays SHALL ignore the option.

#### Scenario: A marked news list

- **GIVEN** an announcements placement with `display: 'compact'` and `itemLayout: 'marked'`
- **WHEN** it lists two announcements
- **THEN** each row starts with a bar and its title stays on one line

#### Scenario: The default compact list

- **GIVEN** an announcements placement with `display: 'compact'` and no `itemLayout`
- **WHEN** it lists two announcements
- **THEN** no row carries a bar
