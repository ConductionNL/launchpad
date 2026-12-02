## ADDED Requirements

### Requirement: Figure lines can stay on one line

A title placement with figures and `content.figureLinesOneLine` `true` SHALL keep each figure's caption and note on one
line, so each tile is as wide as its longest line (at least its minimum width). Without it the lines SHALL wrap at the
tile's minimum width, as before.

#### Scenario: One line

- **GIVEN** a title placement with the figure caption "werkdagen doorlooptijd" and `figureLinesOneLine` `true`
- **WHEN** the page renders
- **THEN** the caption stands on one line and the tile is wider than its 128px minimum

#### Scenario: Default unchanged

- **GIVEN** a title placement with figures and without `figureLinesOneLine`
- **WHEN** the page renders
- **THEN** a caption longer than the tile wraps

## MODIFIED Requirements

### Requirement: The title's inline inset is configurable

A title placement with `content.inlineInset` a number from 0 to 64 SHALL inset its text and figures by that many
pixels at the start and end, also on a page outside edit mode. Without it the page SHALL keep the title at its cell's
edge, as before.

#### Scenario: Inset set on the page

- **GIVEN** a title placement with `inlineInset` 8 outside edit mode
- **WHEN** the page renders
- **THEN** the greeting starts 8px from the placement's left edge
