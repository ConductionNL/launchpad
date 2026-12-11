# Tasks: today-announcement-small-card

- [x] 1. `cardSize: "small"` on the single display: `AnnouncementFeatureCard` prop `small`. Vitest:
  `AnnouncementsWidget.single.spec.js` "small single card" (REQ-ANN-016)
- [x] 2. zuiddrecht seed: Today's announcement is the small single card. PHPUnit: `DemoSeedIntegrityTest::testZuiddrechtTodayShowsTheAnnouncementCard`
- [x] 3. Live: NC 34.0.7 + PostgreSQL 16, zuiddrecht seed in en, as pieter at 1920: the Read button's bottom is 3px
   inside the card (before: 23px below its edge, cut off); compdiff LpToday pairs the card with 0 flags (title inset
   42.6 vs 44, gap below title 9.2 vs 11.1; before: 3 flags incl. title weight and structure); board 11 -> 10 flagged.
