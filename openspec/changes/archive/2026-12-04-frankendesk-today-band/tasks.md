# Tasks

- [x] 1. Spec delta.
- [x] 2. `frankendesk-boards.json` today: one full-width title placement with figures and summary.
- [x] 3. `frankendesk-boards.nl.json`: Dutch texts.
- [x] 4. compdiff on the La Frankendesk demo with LAUNCHPAD_REF at the merge commit. (done-launchpad 2026-12-04: compdiff frankendesk-LpToday on a sandbox La Frankendesk stack, NC 34.0.6 + PostgreSQL 16, launchpad development ec729b27 + this band fix, thematiq ec29225, dossiq 45e9158d, OpenRegister main 9d1dc0ba, workspace-demo frankendesk seed without Mail/Talk/Deck/Euro-Office: 11 high / 4 medium against the baseline 12 / 4. The band, figures and the three card rows pair with the board, with pageHeader titleX 112/112 and titleY 124.8/124. Left for follow-ups: heading weight 600 vs 700 (thematiq frankendesk set), figure value line-height 28.6 vs 32.5, Vandaag eerst row insets, the Mijn zaken status summary, Nieuws/Element/Documenten card spacing, and the In behandeling pill colours (dossiq))
- [x] 5. The band follows the board as on kvk: `figuresBelow`, `figuresWrap`, `showControls: false`, `figureLinesOneLine`, `inlineInset: 16`, `blockOffset: -12`, figure tiles 158px wide (`--cn-header-figure-min-width`); DemoSeedIntegrityTest::testFrankendeskTodayBandFollowsTheBoard.
