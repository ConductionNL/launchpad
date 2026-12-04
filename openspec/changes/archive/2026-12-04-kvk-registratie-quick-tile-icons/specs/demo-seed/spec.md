## ADDED Requirements

### Requirement: The kvk registratie quick tiles draw the board's glyphs
The kvk-boards seed SHALL give the registratie page's "Snel naar" tiles Werkvoorraad, Afspraken balie and Tarieven 2026
the Material Design `text`, `calendar-blank-outline` and `currency-usd` paths.

#### Scenario: Board glyphs on the quick tiles
- **GIVEN** the kvk-boards seed
- **THEN** Werkvoorraad shows three lines, the last one short
- **AND** Afspraken balie shows a plain calendar
- **AND** Tarieven 2026 shows a currency sign with a vertical stroke
