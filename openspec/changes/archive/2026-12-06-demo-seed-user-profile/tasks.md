# Tasks

- [x] `DemoSeedAccounts::applyProfileFields` writes `profile.role|organisation|headline` per user
- [x] `DemoSeedService` passes the run's language to `ensureUsers`
- [x] Unit test: language pick, scope kept, no write when unchanged
- [x] zuiddrecht seed: profiles for yasmina, thomas, lotte; start dates in the board's order
- [x] Measure zuiddrecht style=baarn LpToday New colleagues
  - MEASURED 6 Dec (live-3): NC 34 + PostgreSQL 16, php -S, OpenRegister main, launchpad development 0d38f17f with this PR, nextcloud-vue 2.312.0-dev.30 (the lock), thematiq development a9b9874 with thematiq#3015 (baarn people rows on the 1.5 line), `launchpad:demo:load --seed zuiddrecht-boards --lang en`, baarn applied as workspace-demo apply_style (set confirmed, logo, logoheader, name, `launchpad:demo:rename Zuiddrecht Baarn`, menu pinned [], weather Baarn), pieter, compdiff (design-system bbb00bc) LpToday --lang en --ds baarn --width 1920. Yasmina El Amrani, Thomas Brouwer, Lotte Verhoeven in the board's order, each with the board's role and team on one line (Permits adviser · Permits team, KCC employee · Services, Legal adviser · Governance affairs). The card's 4 compdiff flags all come from the avatar, not the profile fields: the board draws 48px picture avatars (live 44px initials squares, firstRowInsetLeft 79/19 and the 'pill title' structure), and Yasmina's line ends with 'Starts Friday' (nextcloud-vue startsLabel), which the board does not draw; both noted for the coordinator.
