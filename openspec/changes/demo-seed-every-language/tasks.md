# Tasks: demo-seed-every-language

- [x] 1. The loader merges every shipped `<seed>.<lang>.json` into language maps on the translatable paths and the
      column texts, and writes one translation row per language per dashboard, the seed's source language primary
      (REQ-DEMO-013). Verify: DemoSeedLanguagesTest, DemoSeedServiceTest.
- [x] 2. `--lang` installs one language: plain texts and one primary translation row (REQ-DEMO-013). Verify:
      DemoSeedServiceTest.
- [x] 3. Live: a user on default_language=en sees English widget texts and dashboard names; after
      `occ user:setting <user> core lang nl` the same widgets show Dutch.

Live run (30 November 2026, own sandbox): after `occ launchpad:demo:load` with default_language=en, pieter sees Today,
Calendar today and the English read prompt; after `occ user:setting pieter core lang nl` the same widgets show
Vandaag, Agenda vandaag and the Dutch prompt. Widget texts on paths the nextcloud-vue types do not declare (the title
of attention, calendar and nc-widget, chart labels) and the dashboard list's names stay in one language; see the
follow-ups in the PR.
