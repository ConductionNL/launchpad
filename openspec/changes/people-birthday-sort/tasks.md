# Tasks
- [x] `sortBy=birthday` in PeopleWidgetService (+ controller and query docs)
- [x] PHPUnit: order, total/hasMore, private birthdate left out
- [x] Seed `birthdays` offsets (DemoSeedAccounts::seedBirthdays) + PHPUnit
- [x] zuiddrecht seed: Sanne 0, Kees 1, Fatima 2; users kees and fatima; organisations
- [x] nextcloud-vue: the day chip (Today / Tomorrow / weekday) on a birthdays list
  - Done: nextcloud-vue #2939 (CnPeopleWidget `birthdayDay`, merged 5 Dec 20:06Z) ships in 2.312.0-dev.23, which launchpad locks since #3583; both zuiddrecht Birthdays placements set `birthdayDay: true` (`data/demo-seed/zuiddrecht-boards.json`).
- [ ] Measure zuiddrecht style=baarn LpToday Birthdays
  - Open (6 Dec 2026, integriq-3): measured 0 flags in launchpad#3578 with nextcloud-vue linked; re-measure on development once #3578 (the cake `titleIcon` and its 8px gap) has merged.
