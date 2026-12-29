# title-widget Specification

## Purpose
Coordinator note (1 Dec 13:45): the greeting band of the role start pages is broken (kvk/LpStart, kvk/LpTeamLead): the
greeting and date are pushed out of view. A probe on kvk-demo (run 46669790192, ruud.hofstede) measured why: the
title widget's figures are a CnHeaderWidget whose own sheet (`width: 100%; height: 100%`, loaded after launchpad's)
beats the title widget's `width/height: auto`. The figures take the whole cell (1232 x 271) and, with figuresWrap,
wrap to a row of the cell's height, so the text row sits above the cell (y -3.9, under the header bar). Its empty
320px text column also pushes the tiles to the right. compdiff finds no h1 on either page.

## Requirements

### Requirement: Title widget figures take their own size

The title widget SHALL draw its `content.figures` at the tiles' own width and height, whatever the header widget's
default size, so the greeting text stays inside the cell. With `figuresWrap` the tiles SHALL wrap to a row under the
text at its left.

#### Scenario: The team lead's band
@e2e exclude covered by src/components/Widgets/Renderers/__tests__/TitleWidgetFiguresSize.spec.js (vitest): the figures keep `width/height: auto !important` against the header widget's inline 100%, its empty text column is hidden, and figuresWrap lets the tiles wrap under the text at its left; the measured layout at 1440px on the kvk dashboard is outside a unit test, and tests/e2e/title-figures-layout.spec.ts measures the wrapped row on a real dashboard

- **GIVEN** the kvk teamleider title widget (greeting heading, summary, four figures, figuresWrap, 4 rows high)
- **WHEN** ruud.hofstede opens his start page at 1440px
- **THEN** the date, greeting and summary are inside the band and the figure tiles sit under them at the left
