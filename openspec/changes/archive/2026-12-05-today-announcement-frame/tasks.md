# Tasks

- [x] 1.1 WidgetWrapper: `content.frame: "announcement"` adds the frame and the flat class (REQ-ACK-012)
- [x] 1.2 workspace.css: the flat card, chip and 17px title inside the frame
- [x] 1.3 zuiddrecht seed: Today's announcement placement sets the frame
- [x] 1.4 Tests: WidgetWrapper.announcement.spec.js, DemoSeedIntegrityTest
- [x] 2.1 Measure LpToday (zuiddrecht-baarn) after merge
  - Measured 5 Dec (live-launchpad-1: NC 34 + PG16, launchpad dev 423dae23 + this PR, OR main 2160e0e9, thematiq dev 93f5bba,
    `openregister:example-set:install zuiddrecht`, `launchpad:demo:load --seed zuiddrecht-boards`, style baarn as `./demo style`
    sets it; compdiff design-system 98b48b4 `--board LpToday --lang en --ds baarn --width 1920`, pieter). The announcement
    card pairs by title; bar, width 610.7, padding 16/24/20, 17px/300 title and its insets all match. Fixed here: 11px under
    the title (was 7) and the body at 14px/21 (was 15px). Left, by design: the board draws the read-gate footer (Read, dismiss,
    'Before Friday · 128 of 164 confirmed', Open) and an author meta; since launchpad#3504 this slot is an announcements
    widget without a read gate, so the card shows the date and the confirm-before line (one `structure` flag).
- [x] 2.2 The chip read "Announcement" on a Dutch Today: a seed loaded in every language wrote the category, a single
  text, from the English source. `DemoSeedContent::seedAnnouncements` now takes the display strings, so the category
  is written in the first user's language ("Aankondiging"), as the placement's category filter already is; unit test
  DemoSeedAnnouncementEndTest::testTheCategoryTakesTheDisplayLanguage, live re-measured: chip "Aankondiging".
