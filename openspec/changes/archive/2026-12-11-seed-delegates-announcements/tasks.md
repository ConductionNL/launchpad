# Tasks: seed-delegates-announcements

- [x] 1. `AnnouncementDelegation::delegate()` adds only existing groups that do not hold the setting yet; nothing
  without the settings app. PHPUnit: `AnnouncementDelegationTest::testDelegateAddsOnlyNewExistingGroups`
- [x] 2. Seed key `delegations.announcements` reaches it. PHPUnit: `DemoSeedPublishingTest::testDelegationsReachTheAnnouncementsSetting`,
  `DemoSeedIntegrityTest` (delegated groups are seed groups)
- [x] 3. zuiddrecht seed delegates to communicatie.
- [x] 4. Live: NC 34.0.7 + PostgreSQL 16, `demo:load --seed zuiddrecht-boards --lang en`: oc_authorized_groups holds
  communicatie for LaunchPadAnnouncementsAdmin (still one row after a second run); as communicatie receipt-counts 200
  and /settings/admin/launchpad 200 (pieter: 403 / 403); the intranet Woo card reads "0 of 11 colleagues confirmed"
  with Manage.
