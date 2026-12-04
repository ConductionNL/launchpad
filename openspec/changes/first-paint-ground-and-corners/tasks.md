# Tasks: first-paint-ground-and-corners

- [x] 1.1 `.lp-fp__c` background: CnAppRoot's page-ground chain (`templates/index.php`)
- [x] 1.2 `.lp-fp__d` corner and top line read `--lp-first-paint-card-radius` / `--lp-first-paint-card-accent`, defaults unchanged
- [x] 2.1 Test: the shell's ground equals the mounted app root's; the options and their defaults (`src/utils/__tests__/firstPaintShellGround.spec.js`)
- [x] 3.1 thematiq: kvk and rijkshuisstijl set the two options (separate PR): thematiq#2868 (change first-paint-card-options, archived in thematiq#2873)
- [ ] 3.2 Live: loading vs loaded in kvk, zuiddrecht, baarn and rijkshuisstijl (coordinator, NEEDS-LOCAL)
  - FAILS live 4 Dec (verify-and-archive, NC 34.0.6 + PG16, launchpad dev 3f5d996, OR main ab2b13d2, thematiq dev 086e04d): kvk and zuiddrecht match (ground and card corners/top line equal loading vs loaded); baarn: shell cards 12px corners, loaded cards 0px (baarn.css sets no `--lp-first-paint-card-radius`); rijkshuisstijl: shell ground rgb(241,245,249), loaded page ground rgb(255,255,255) (`.app-content`), so the page still jumps at hand-over.
