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
