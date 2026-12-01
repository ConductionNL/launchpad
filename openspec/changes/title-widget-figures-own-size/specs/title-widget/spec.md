## ADDED Requirements

### Requirement: Title widget figures take their own size

The title widget SHALL draw its `content.figures` at the tiles' own width and height, whatever the header widget's
default size, so the greeting text stays inside the cell. With `figuresWrap` the tiles SHALL wrap to a row under the
text at its left.

#### Scenario: The team lead's band
- **GIVEN** the kvk teamleider title widget (greeting heading, summary, four figures, figuresWrap, 4 rows high)
- **WHEN** ruud.hofstede opens his start page at 1440px
- **THEN** the date, greeting and summary are inside the band and the figure tiles sit under them at the left
