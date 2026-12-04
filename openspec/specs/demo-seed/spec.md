# demo-seed Specification

## Purpose
Board kvk/LpStart draws three "Snel naar" tiles with other glyphs than live: Werkvoorraad is three lines (live: a
bulleted list), Afspraken balie a plain calendar (live: a calendar with a person), Tarieven 2026 a currency sign with a
vertical stroke (live: the euro sign).

## Requirements

### Requirement: The kvk registratie quick tiles draw the board's glyphs
The kvk-boards seed SHALL give the registratie page's "Snel naar" tiles Werkvoorraad, Afspraken balie and Tarieven 2026
the Material Design `text`, `calendar-blank-outline` and `currency-usd` paths.

#### Scenario: Board glyphs on the quick tiles
- **GIVEN** the kvk-boards seed
- **THEN** Werkvoorraad shows three lines, the last one short
- **AND** Afspraken balie shows a plain calendar
- **AND** Tarieven 2026 shows a currency sign with a vertical stroke

### Requirement: The kvk registratie work queue marks use the KVK red and orange
The kvk-boards seed SHALL set `--cn-row-mark-overdue` and `--cn-row-mark-soon` on the registratie page's
"Mijn werkvoorraad" placement to the KVK negative and warning tokens, each with the theme colour as fallback.

#### Scenario: Board colours on the work queue marks
- **GIVEN** the kvk-boards seed and the kvk token set
- **WHEN** a case in "Mijn werkvoorraad" is overdue
- **THEN** its row mark is rgb(188, 63, 56)
- **AND** a case due within a week has a mark of rgb(245, 102, 0)

### Requirement: The kvk registratie top blocks keep the height of their content
The kvk-boards seed SHALL set `content.sizeToContent: true` on the registratie page's Vandaag eerst, Mijn werkvoorraad
and Agenda cards, and `content.clear: true` on its "Snel naar" heading.

#### Scenario: Top aligned blocks of their own height
- **GIVEN** the kvk-boards seed
- **THEN** the three top cards of the registratie page keep their content's height
- **AND** the "Snel naar" heading starts below the tallest of them
