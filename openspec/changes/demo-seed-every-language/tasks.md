# Tasks: demo-seed-every-language

- [ ] 1. The loader merges every shipped `<seed>.<lang>.json` into language maps on the translatable paths and the
      column texts, and writes one translation row per language per dashboard, the seed's source language primary
      (REQ-DEMO-013). Verify: DemoSeedLanguagesTest, DemoSeedServiceTest.
- [ ] 2. `--lang` installs one language: plain texts and one primary translation row (REQ-DEMO-013). Verify:
      DemoSeedServiceTest.
- [ ] 3. Live: a user on default_language=en sees English widget texts and dashboard names; after
      `occ user:setting <user> core lang nl` the same widgets show Dutch.
