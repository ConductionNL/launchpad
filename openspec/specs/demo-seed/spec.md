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
@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkQuickTilesDrawTheBoardGlyphs (phpunit): the seeded Snel naar paths are Material Design text, calendar-blank-outline and currency-usd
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

@e2e exclude covered by DemoSeedServiceTest::testTheKvkRegistratieWorkQueueRowsCarryAMark (phpunit, the seeded placement)

### Requirement: The kvk registratie top blocks keep the height of their content
The kvk-boards seed SHALL set `content.sizeToContent: true` on the registratie page's Vandaag eerst, Mijn werkvoorraad
and Agenda cards, and `content.clear: true` on its "Snel naar" heading.

#### Scenario: Top aligned blocks of their own height
- **GIVEN** the kvk-boards seed
- **THEN** the three top cards of the registratie page keep their content's height
- **AND** the "Snel naar" heading starts below the tallest of them

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTopBlocksKeepTheirContentHeight (phpunit)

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

@e2e exclude covered by DemoSeedScenarioFactsTest::testNewColleaguesShowPictures (phpunit)

### Requirement: Today's wiki is compact
The zuiddrecht seed's Today Wiki placement SHALL set `layout: 'compact'`, `recentTitle: 'Recently viewed'` and
`headerNote: 'XWiki · Zuiddrecht knowledge base'`.

#### Scenario: Seeded Today
- GIVEN the zuiddrecht-boards seed is loaded
- THEN the Today dashboard's `wiki-pages` placement carries `layout` `compact` and `recentTitle` `Recently viewed`

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheTodayWikiIsCompact (phpunit)

### Requirement: The zuiddrecht Today Wiki shows the board's pages without a wiki
The zuiddrecht seed's Today dashboard Wiki placement MUST set `pagesWhenNotConnected` with three favourites and three
recently viewed pages (board LpToday), each translated in the nl strings.

#### Scenario: The pages are seeded
- GIVEN the zuiddrecht-boards seed is loaded
- WHEN the Today dashboard's wiki-pages placement is read
- THEN its content has three favourites and three recent pages

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheTodayWikiCarriesTheBoardsPages (phpunit)

### Requirement: Today's unread mail shows initials tiles

The zuiddrecht seed's Today dashboard SHALL configure its Unread mail placement with `itemIcon: "initials"`.

#### Scenario: Seeded Today (today's unread mail shows initials tiles)
- **GIVEN** the zuiddrecht-boards seed is loaded
- **THEN** the Today dashboard's `mail-unread` placement carries `itemIcon` `initials`

@e2e exclude covered by DemoSeedScenarioFactsTest::testTodaysUnreadMailShowsInitials (phpunit)

### Requirement: The zuiddrecht Start dashboard's title sits at the board's height
The zuiddrecht seed's Start dashboard title widget MUST move its text 16px up in its cell and MUST put 6px between
the title and its line.

#### Scenario: The title options are seeded
- GIVEN the zuiddrecht-boards seed is loaded
- WHEN the Start dashboard's title widget content is read
- THEN `blockOffset` is -16 and `textGap` is 6

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheTitleOptionsAreSeeded (phpunit)

### Requirement: The zuiddrecht Start dashboard's cards keep the height of their content
Every card of the zuiddrecht seed's Start dashboard below the title and the section headings MUST set
`content.sizeToContent: true`.

#### Scenario: The cards are seeded to keep their own height
- GIVEN the zuiddrecht-boards seed is loaded
- WHEN the Start dashboard's attention, stat, calendar, recent-work and announcements placements are read
- THEN each content has `sizeToContent` true

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheCardsAreSeededToKeepTheirOwnHeight (phpunit)

### Requirement: The zuiddrecht Start dashboard draws Calendar today as a ruled time list
The zuiddrecht seed's Start dashboard MUST seed its Calendar today placement with the `list` agenda layout and its
"Open calendar" link in the header, and its own CSS MUST give the list a 92px time column for that dashboard only.

#### Scenario: The calendar placement is seeded as a list with a header link
- GIVEN the zuiddrecht-boards seed is loaded
- WHEN the Start dashboard's calendar placement is read
- THEN its `agendaLayout` is `list` and its `headerLink.placement` is `header`

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheCalendarIsSeededAsAListWithAHeaderLink (phpunit)

#### Scenario: The time column rule is scoped to the Start dashboard
- GIVEN the same seed
- WHEN the Start dashboard's custom CSS is read
- THEN it holds the rule giving the calendar list rows (`.cn-calendar-widget__list-row`) a 92px time column, scoped to that dashboard's region

@e2e exclude covered by DemoSeedServiceTest::testSeededCustomCssIsScopedToTheDashboard (phpunit)

### Requirement: The zuiddrecht Start dashboard's "My work" cards follow the board's card layout
The zuiddrecht seed's Start dashboard stat cards MUST carry their icon at the start, the horizontal layout and a
"<app> · <what>" label, and the dashboard's customCss MUST pad those cards 20px.

#### Scenario: The cards are seeded with the board labels
- GIVEN the zuiddrecht-boards seed is loaded
- WHEN the Start dashboard's stat placements are read
- THEN their labels are "dossiq · Cases", "pipelinq · Customer contact", "decidiq · Decision-making" and "Tasks · From all apps"

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheCardsAreSeededWithTheBoardLabels (phpunit)

#### Scenario: The card padding is scoped to the dashboard
- GIVEN the zuiddrecht-boards seed is loaded
- WHEN the Start dashboard's customCss is read
- THEN it holds a 20px padding rule for wrapper content that contains a `.cn-kpi-card`, scoped to that dashboard

@e2e exclude covered by DemoSeedServiceTest::testSeededCustomCssIsScopedToTheDashboard (phpunit)

### Requirement: The zuiddrecht Start dashboard shows one count card per app under "My work"
The zuiddrecht seed's Start dashboard MUST place, under its "My work" heading, one `stat` card each for dossiq,
pipelinq, decidiq and Tasks, in that order, in one row. The dossiq card MUST count the open dossiq cases from
OpenRegister and MUST hide when that source is not available.

#### Scenario: The four cards are seeded
- GIVEN the zuiddrecht-boards seed is loaded
- WHEN the Start dashboard's placements are read
- THEN it has four `stat` placements labelled dossiq, pipelinq, decidiq and Tasks

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheFourCardsAreSeeded (phpunit)

#### Scenario: The dossiq card counts live
- GIVEN the same dashboard
- WHEN the dossiq card is read
- THEN its source is register dossiq, schema case, metric count

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheDossiqCardCountsLive (phpunit)

### Requirement: The Start page's My work tiles stand as board LpStart
The zuiddrecht demo seed's Start dashboard MUST draw the "My work" heading without a rule and its four count tiles with
16px between them, the row keeping the outer edges of the cards above and below it.

#### Scenario: Pieter opens Start
@e2e exclude covered by DemoSeedAgendaMarkFactsTest::testMyWorkHasNoRuleAndFourEqualCards (phpunit: the heading's showRule false and four 3-column cards in one row; the 292px and 16px are that grid drawn at 1440px)
- GIVEN the zuiddrecht demo seed
- WHEN Pieter opens the Start dashboard at a 1440px or wider viewport
- THEN the "My work" heading has no rule under it
- AND the four count tiles are 292px wide with 16px between them

### Requirement: The Start page's Today first rows follow the title as board LpStart
The zuiddrecht demo seed's Start dashboard MUST draw the "Today first" title on a 27px line, 9px above the rule of the
first row, with no extra list padding.

#### Scenario: Pieter opens Start (start page's Today first rows follow the title as)
- GIVEN the zuiddrecht demo seed
- WHEN Pieter opens the Start dashboard
- THEN the first attention row's text starts about 30px below the "Today first" title

@e2e exclude covered in part by DemoSeedScenarioFactsTest::testTheStartTodayFirstRowsFollowTheTitleAsTheBoardDoes (phpunit, the seeded board CSS): the heading is drawn on a 27px line, 9px above the rule of the first row, and the list under it has no top padding; the resulting 30px distance is a layout measurement

### Requirement: The demo's project work package cards read a project the demo's OpenProject has
Every `scope: "project"` work package placement of the zuiddrecht demo seed MUST name the OpenProject project
identifier `zuiddrecht`, the one project the demo's OpenProject seed creates.

#### Scenario: the Permits team page
- GIVEN the zuiddrecht demo with its OpenProject seeded
- WHEN Pieter opens the Permits team page
- THEN "Team work packages" lists the open work packages of project `zuiddrecht`, not a load failure

@e2e exclude covered by DemoSeedBoardWidgetsTest::testWorkPackageWidgetsNameTheirScope (phpunit: every seeded work package placement with `scope: "project"` names the project `zuiddrecht`, the one project the demo's OpenProject seed creates); the list itself is OpenProject's answer on the live demo

### Requirement: Recente bestanden shows the board's three files

The kvk-boards seed SHALL configure the Dashboard's Recente bestanden widget to show at most three items and no
"Show all" link, so the card lists the three files board kvk/Dashboard draws under its "Bestanden" header link.

#### Scenario: Three recent files
- **GIVEN** the kvk-boards seed
- **THEN** the Recente bestanden widget's content has `limit` 3 and `showAll` false

@e2e exclude covered by DemoSeedScenarioFactsTest::testRecentFilesListsThree (phpunit)

### Requirement: The kvk registratie team strip starts its initials after the presence line
The kvk-boards seed SHALL configure "Team registratie Utrecht" with `--cn-widget-single-row-title-grow` 0,
`--cn-widget-single-row-body-offset` -6px, `--cn-widget-single-row-padding` 18px 22px and
`--cn-widget-head-note-font-size` 14px.

#### Scenario: Board spacing
- **GIVEN** the kvk-boards seed
- **THEN** the team strip's style variables hold those four values

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheTeamStripHoldsTheBoardSpacing (phpunit)

### Requirement: The kvk team lead's Team vandaag list draws initials rows
The kvk example set's teamleider page SHALL configure "Team vandaag" with `listAvatar: "initials"` and the board's
row variables, so each row is a 32px initials badge, a 14px name at weight 500 over a 12px role, and the presence,
with 9px above and below.

#### Scenario: Seeded placement
- **GIVEN** the kvk example set is installed
- **WHEN** the teamleider page is read
- **THEN** its "Team vandaag" placement has `content.listAvatar` "initials" and `--cn-people-list-row-padding` "9px 0"

@e2e exclude covered by DemoSeedScenarioFactsTest::testTeamTodayDrawsInitialsRows (phpunit)

### Requirement: Team vandaag lists team registratie in the board's order

The kvk-boards seed SHALL configure Team vandaag to show Sanne Verhoeven, Yusuf Demir, Iris Brouwer, Petra Kwakman,
Lotte de Graaf, Noor El Idrissi and Thomas Akkerman, in that order, each with their organisation line and status.

#### Scenario: Seven in order
- **GIVEN** the kvk-boards seed
- **THEN** Team vandaag's `order` names those seven uids in that order and its `limit` is seven
- **AND** its `showFields` are organisation and status

@e2e exclude covered by DemoSeedScenarioFactsTest::testTeamTodayListsSevenInOrder (phpunit)
