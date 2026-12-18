# Proposal: seed-delegates-announcements

## Why

Board LpIntranet draws the communications persona's Woo announcement card with "128 of 164 colleagues confirmed" and
Manage. Live (NC 34.0.7 + PostgreSQL 16), group communicatie was an announcement editor but not delegated Launchpad's
announcements setting, so `GET /api/announcements/receipt-counts` answered 403 (AuthorizedAdminSetting): the count
stayed out and Manage led to a refusal. Coordinator decision 11 Dec 08:09Z (delegated by Ruben), option (a): the
zuiddrecht seed delegates the setting to communicatie; configuration only, demo seed, reversible, no endpoint widened.

## What changes

- Seed key `delegations.announcements` (list of group ids); `demo:load` delegates the announcements setting to each
  existing group through the settings app's authorized-group service, skipping groups that already hold it.
- zuiddrecht seed: `"delegations": {"announcements": ["communicatie"]}`.

## Impact

`AnnouncementDelegation::delegate()`, `DemoSeedPublishing::delegateSettings()`, `DemoSeedService`,
`DemoSeedTranslation::KEEP_KEYS`, `data/demo-seed/zuiddrecht-boards.json`. No new strings, no endpoint change.
