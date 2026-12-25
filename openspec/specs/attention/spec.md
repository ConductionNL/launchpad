# attention Specification

## Purpose
Board kvk/LpStart sets the "Vandaag eerst" rows at the browser's normal line height (15px title on ~18px lines, 13px
meta on ~16px lines) and lets the meta line wrap to a second line. Live inherits Nextcloud's 1.5 line height and cuts
the reason to one line with an ellipsis, so every row is taller or loses text, and the card is not the board's 420px.

## Requirements

### Requirement: A placement sets the list rows' line heights and lets the reason wrap
In `layout: "list"` the attention widget SHALL take the title's line height from `--cn-attention-title-line-height`,
the reason's line height from `--cn-attention-reason-line-height` and the reason's white space from
`--cn-attention-reason-white-space`. Unset, the line heights SHALL be inherited and the reason SHALL stay on one line
with an ellipsis, as before.

#### Scenario: No variables set
- **GIVEN** an attention placement in the list layout without these variables
- **THEN** its rows look as before: inherited line heights, a one-line reason cut with an ellipsis

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/AttentionWidget.cssVars.style.spec.js 'without the variables the rows keep inherited line heights and a one-line reason cut with an ellipsis' (vitest, stylesheet grounding)

#### Scenario: Board line heights
- **GIVEN** a placement whose styleConfig.cssVars sets the three variables to `normal`
- **THEN** the title and reason use the font's normal line height
- **AND** a long reason wraps onto a second line instead of being cut

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/AttentionWidget.cssVars.style.spec.js 'takes the line heights and the reason white space from the three variables, so `normal` gives normal lines and a wrapping reason' (vitest, stylesheet grounding)

### Requirement: A placement can move the attention list under its title and colour its row titles

An attention placement with `layout: "list"` SHALL draw its list with a top margin of `--cn-attention-list-offset-top`
when the placement's `styleConfig.cssVars` sets it, and 0px otherwise. With `plainRows: true` the row title colour
SHALL be `--cn-attention-title-color` when set, else today's colour.

#### Scenario: Offset set

- **GIVEN** an attention placement with `layout: "list"` and `--cn-attention-list-offset-top: -15px`
- **WHEN** the page renders
- **THEN** the first row starts 15px higher under the title than without the variable

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/AttentionWidget.cssVars.style.spec.js 'moves the list by --cn-attention-list-offset-top, and by nothing without it' (vitest, stylesheet grounding)

#### Scenario: Default unchanged

- **GIVEN** an attention placement with neither variable
- **WHEN** the page renders
- **THEN** the list and its row titles render as before

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/AttentionWidget.cssVars.style.spec.js 'moves the list by --cn-attention-list-offset-top, and by nothing without it' and 'colours plain-row titles from --cn-attention-title-color, else as before' (vitest, stylesheet grounding)
