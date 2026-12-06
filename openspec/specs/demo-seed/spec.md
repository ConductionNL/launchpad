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

### Requirement: The La Frankendesk start page follows board LpToday
The `today` dashboard of seed `frankendesk-boards` MUST open with a full-width `title` band with figures,
followed by the rows of board LpToday: Vandaag eerst, Agenda and Element; Mijn zaken, Klantvragen and
Documenten; the Je werkplek heading with eight app tiles; Nieuws van het bureau and Team werkplekken.

#### Scenario: The start page reads in the board's order
@e2e exclude Seed file check
- GIVEN `data/demo-seed/frankendesk-boards.json`
- WHEN the `today` dashboard's widgets are read by row
- THEN the first is a `title` band over all 48 columns and the cards follow in the board's order

#### Scenario: Every Dutch text is used
@e2e exclude Seed file check: DemoSeedIntegrityTest
- GIVEN `frankendesk-boards.nl.json`
- WHEN its keys are compared with the texts of the seed
- THEN every key MUST be a text of the seed

### Requirement: New colleagues show picture placeholders

The zuiddrecht seed SHALL configure every "New colleagues" people placement with `listAvatar: "picture"`.

#### Scenario: Seeded Today and intranet
- **GIVEN** the zuiddrecht-boards seed is loaded
- **THEN** each `people` placement titled "New colleagues" carries `listAvatar` `picture`

### Requirement: Today's wiki is compact
The zuiddrecht seed's Today Wiki placement SHALL set `layout: 'compact'`, `recentTitle: 'Recently viewed'` and
`headerNote: 'XWiki · Zuiddrecht knowledge base'`.

#### Scenario: Seeded Today
- GIVEN the zuiddrecht-boards seed is loaded
- THEN the Today dashboard's `wiki-pages` placement carries `layout` `compact` and `recentTitle` `Recently viewed`

### Requirement: The zuiddrecht Today Wiki shows the board's pages without a wiki
The zuiddrecht seed's Today dashboard Wiki placement MUST set `pagesWhenNotConnected` with three favourites and three
recently viewed pages (board LpToday), each translated in the nl strings.

#### Scenario: The pages are seeded
- GIVEN the zuiddrecht-boards seed is loaded
- WHEN the Today dashboard's wiki-pages placement is read
- THEN its content has three favourites and three recent pages

### Requirement: Today's unread mail shows initials tiles

The zuiddrecht seed's Today dashboard SHALL configure its Unread mail placement with `itemIcon: "initials"`.

#### Scenario: Seeded Today
- **GIVEN** the zuiddrecht-boards seed is loaded
- **THEN** the Today dashboard's `mail-unread` placement carries `itemIcon` `initials`
