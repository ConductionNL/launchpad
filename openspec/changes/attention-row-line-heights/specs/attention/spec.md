## ADDED Requirements

### Requirement: A placement sets the list rows' line heights and lets the reason wrap
In `layout: "list"` the attention widget SHALL take the title's line height from `--cn-attention-title-line-height`,
the reason's line height from `--cn-attention-reason-line-height` and the reason's white space from
`--cn-attention-reason-white-space`. Unset, the line heights SHALL be inherited and the reason SHALL stay on one line
with an ellipsis, as before.

#### Scenario: No variables set
- **GIVEN** an attention placement in the list layout without these variables
- **THEN** its rows look as before: inherited line heights, a one-line reason cut with an ellipsis

#### Scenario: Board line heights
- **GIVEN** a placement whose styleConfig.cssVars sets the three variables to `normal`
- **THEN** the title and reason use the font's normal line height
- **AND** a long reason wraps onto a second line instead of being cut
