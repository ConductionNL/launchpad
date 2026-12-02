## ADDED Requirements

### Requirement: A placement can move the attention list under its title and colour its row titles

An attention placement with `layout: "list"` SHALL draw its list with a top margin of `--cn-attention-list-offset-top`
when the placement's `styleConfig.cssVars` sets it, and 0px otherwise. With `plainRows: true` the row title colour
SHALL be `--cn-attention-title-color` when set, else today's colour.

#### Scenario: Offset set

- **GIVEN** an attention placement with `layout: "list"` and `--cn-attention-list-offset-top: -15px`
- **WHEN** the page renders
- **THEN** the first row starts 15px higher under the title than without the variable

#### Scenario: Default unchanged

- **GIVEN** an attention placement with neither variable
- **WHEN** the page renders
- **THEN** the list and its row titles render as before
