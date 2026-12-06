# Design

- `DemoSeedAccounts` takes an optional `IAccountManager` (autowired; tests without it keep working). `ensureUsers`
  gets the run's language; `DemoSeedService::run` passes the translation applied (`''` without `--lang`).
- Keys map to `IAccountManager::PROPERTY_ROLE`, `PROPERTY_ORGANISATION`, `PROPERTY_HEADLINE`. Other keys are ignored.
- The property keeps its scope and verification state, so an administrator's visibility choice survives a re-run.
- One `updateAccount` per user, only when a value changed.
- `users` stays in `DemoSeedTranslation::KEEP_KEYS`: a profile is translated by its own language map, not by the
  seed's string table, because one account holds one value.
