# Tasks

- [x] 1.1 WidgetWrapper: `content.frame: "announcement"` adds the frame and the flat class (REQ-ACK-012)
- [x] 1.2 workspace.css: the flat card, chip and 17px title inside the frame
- [x] 1.3 zuiddrecht seed: Today's announcement placement sets the frame
- [x] 1.4 Tests: WidgetWrapper.announcement.spec.js, DemoSeedIntegrityTest
- [x] 2.1 Measure LpToday (zuiddrecht-baarn) after merge. Live 5 Dec on NC 34 + PostgreSQL 16 (launchpad development 423dae2,
  OpenRegister main, thematiq development, seed zuiddrecht-boards, thematiq set baarn with --sync-core, theming name
  Gemeente Baarn, `launchpad:demo:rename Zuiddrecht Baarn`), pieter at 1440 px, compdiff vs design-system 98b48b4 board
  LpToday `--ds baarn`: the card wears the frame (4px inset bar in the primary colour, padding 16/20/16/24 as the board,
  no second box, title 17px on 22.1px, no read gate). Left as drawn by the house style (proposal Impact): title weight
  and colour. Width follows the grid (4 of 12 columns, -160 px against the board drawn wider than 1440).
- [x] 2.2 The chip read "Announcement" on a Dutch Today: a seed loaded in every language wrote the category, a single
  text, from the English source. `DemoSeedContent::seedAnnouncements` now takes the display strings, so the category
  is written in the first user's language ("Aankondiging"), as the placement's category filter already is; unit test
  DemoSeedAnnouncementEndTest::testTheCategoryTakesTheDisplayLanguage, live re-measured: chip "Aankondiging".
