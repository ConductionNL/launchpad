# Tasks

- [x] `DemoSeedAccounts::applyProfileFields` writes `profile.role|organisation|headline` per user
- [x] `DemoSeedService` passes the run's language to `ensureUsers`
- [x] Unit test: language pick, scope kept, no write when unchanged
- [x] zuiddrecht seed: profiles for yasmina, thomas, lotte; start dates in the board's order
- [x] Measure zuiddrecht style=baarn LpToday New colleagues
  - MEASURED 5 Dec (live-launchpad-1): NC 34.0.6 + PostgreSQL 16, php -S, launchpad development 26e4569 with nextcloud-vue development fe8f986d linked (carries #2926 and #2939; launchpad's lock still has 2.312.0-dev.21), OpenRegister main 0b96bd1a, thematiq development 6f41731, `launchpad:demo:load --seed zuiddrecht-boards --lang en`, baarn applied as workspace-demo apply_style (set confirmed, logo, logoheader, name, rename Zuiddrecht=Baarn, emails, menu pinned [], weather Baarn), pieter, compdiff (design-system 5b0aafe) LpToday --lang en --ds baarn --width 1920. Yasmina El Amrani, Thomas Brouwer, Lotte Verhoeven in the board's order, each with the board's role and team (Permits adviser · Permits team, KCC employee · Services, Legal adviser · Governance affairs) on one line (with nextcloud-vue #2926). Left for other changes: the board draws photo avatars (48px with a white ring) where the seed has no photos (live: 44px initials; compdiff firstRowInsetLeft/structure/gapBelowTitle flags all follow from it), and Yasmina's line ends with 'Starts Thursday' (nextcloud-vue startsLabel in new mode), which board LpToday does not draw.
