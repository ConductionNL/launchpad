# Tasks

- [x] 1 Seeds zuiddrecht, frankendesk and voorbeeldzaken: `walkthroughSeenVersion` "3"
- [x] 2 `DemoSeedFirstRun::markTourSeenForSeed()`: listed users plus group members, not the first-run user, at the newer of the seed's and the manifest's version; `DemoSeedPreferences::markTourSeenAtLeast()` never lowers
- [x] 3 PHPUnit `DemoSeedTourSeenTest` (5, mutation-checked); `DemoSeedServiceTest` expects tour 3
- [x] 4 Live: NC 34 + PostgreSQL 16, `occ launchpad:demo:load --seed zuiddrecht-boards`: marleen.postma (group medewerkers, not listed, had 2) and pieter read 3, the first-run user none
