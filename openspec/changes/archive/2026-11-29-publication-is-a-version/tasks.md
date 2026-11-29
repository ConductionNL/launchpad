# Tasks: publication-is-a-version

Spec only. The build is a separate change after this one and the boards (design-system
feat/launchpad-publication-is-a-version) merge.

- [x] 1. (cloud b-launchpad 29 Nov: Version002026Date20261129160000, repair step MapPublicationOntoVersions runs once, VersionStores::translationsOf in every snapshot; PHPUnit + live occ upgrade on NC 34 + MariaDB) Storage (REQ-PUB-001, REQ-PUB-006): migration adding `published_version_id` and `scheduled_version_id` to
      the dashboard, `publish_at`, `published_at`, `published_by`, `unpublish_at` to the version; the upgrade step
      that gives every dashboard a version and maps the old status onto the pointers; snapshots carry
      `translations`. Verify: PHPUnit on the mapping of published, scheduled and draft rows, on a dashboard with no
      version, and on a snapshot holding two languages.
- [x] 2. (local, launchpad#2716) `DashboardPublicationService` (REQ-PUB-001..004): publish, unpublish, schedule, cancel schedule, lazy
      materialisation, the invariants, `publicationStatus` derived. Verify: PHPUnit on each transition, idempotent
      publish, a past go-live refused, comes-down passing, one published and one scheduled at most.
- [x] 3. (local, launchpad#2725; template copy and reader languages from the published snapshot in a follow-up PR) `PlacementReader::forViewer()` and `DashboardAudience::hasReaders()` (REQ-PUB-003, REQ-PUB-002): readers,
      start page, kiosk, public share, embed and template copy get the published snapshot; editors the working copy;
      a dashboard without readers publishes on Save. Verify: PHPUnit per reader route (unpublished answers nothing,
      a draft is not shown, the published snapshot is), and a Newman run of the kiosk, share and embed routes.
- [x] 4. (local, launchpad#2721) Save and publish (REQ-PUB-007): `PUT /api/dashboard/{id}` with `draft: true, publish: true` inside one
      transaction, guarded by `assertMayPublish()` before any write. Verify: PHPUnit on success, on a member who may
      save but not publish (403, nothing written).
- [x] 5. (local: VersionStates, pruning keeps published and scheduled, restore writes a "Restored version {n}" draft) Versions (REQ-VERSUI-001, REQ-VERSUI-003, REQ-VERS-006): `state` per version in the list, restore writes a
      draft with note "Restored version {n}", pruning skips published, scheduled and newest. Verify: PHPUnit on the
      list states, on restore not publishing, on pruning with 60 versions where the published one is the oldest.
- [x] 6. (local, launchpad#2734 server guard for owner, admin and editors; Versions tab offered to editors, Vitest on the read-only state and the gate) Viewing an older version (REQ-VERSUI-006): `?version=` on the dashboard page, read-only render from the
      snapshot, 403 for a plain reader, 404 for a pruned number. Verify: PHPUnit on the guard, Vitest on the read-only
      state (no edit entry, no widget actions).
- [x] 7. (local, launchpad#2703: built with Vitest per state; the live compare against the boards runs with task 10, once tasks 2-3 send the version fields) `PublicationTab.vue` to `LpPublicatie`, `VersionsTab.vue` and `RestoreVersionDialog.vue` to `LpVersies` and
      `LpVersieTerugzetten`; `DraftBar.vue` to `LpConcept` (four states); `VersionViewBar.vue` to `LpVersieBekijken`.
      Verify: Vitest per state; compdiff against the four boards.
- [x] 8. (local, launchpad#2703: 57 keys in nl, en and the 35 other shipped locales) Strings in nl and en, then every shipped locale.
- [x] 9. (local: `publishCopies` on the resync endpoint, the job and ResyncFollowUps -> afterSave; admin-templates delta added) Template re-sync writes a draft on each copy and offers "Publish all copies" (REQ-RESYNC-001 amendment,
      admin-templates delta in the build change). Verify: PHPUnit on both paths.
- [x] 10. (local: 10 tests green on a sandbox NC 34 + PostgreSQL stack; GET /api/dashboard/{id} now gives a reader the published version too) Playwright `tests/e2e/publication-is-a-version.spec.ts`: Save in edit mode leaves colleagues on the published
      version and shows the bar; Publish now switches them; Schedule shows the scheduled bar; a member without the
      right sees the bar without buttons; Versions tab shows Published and Draft; View this version opens the page
      read-only with the bar, Restore makes a draft, Back returns; kiosk and public share show the published version
      only. Live on the reference stack before archive.
- [x] 11. (local: docs/dashboards/publication.md, boards listed in both screens.md) Docs: docs/dashboards/publication.md (what a draft is, who sees what, scheduling, viewing and restoring a
      version); screens.md of dashboards and dashboard-versioning list the new boards.
