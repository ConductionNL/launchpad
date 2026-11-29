# Design: publication-is-a-version

## Data model

### `oc_launchpad_dashboards` (new columns)

- `published_version_id BIGINT NULL`: the version readers get. NULL means nothing is published.
- `scheduled_version_id BIGINT NULL`: the version that goes live at its `publish_at`. NULL means nothing is scheduled.
- `published_version_id`, `scheduled_version_id` and `id` of the newest version give the three answers the UI needs:
  published (what readers see), draft (newest version when it is not the published one), scheduled (the scheduled
  pointer).
- The three old columns `publication_status`, `publish_at`, `published_at` and `unpublish_at` stay one release,
  read by nothing after the migration, and are dropped by a later migration.

### `oc_launchpad_dash_versions` (new columns)

- `publish_at DATETIME NULL`: when this version goes live (set while it is the scheduled version).
- `published_at DATETIME NULL`, `published_by VARCHAR(64) NULL`: stamped when it became the published version.
- `unpublish_at DATETIME NULL`: when the dashboard comes down while this version is live.
- `snapshot_json` gains `translations`: every row of `oc_launchpad_dash_translations` for the dashboard (language,
  name, description, widgetTreeJson, isPrimary), so a version holds every language variant.

Invariants, enforced by `DashboardPublicationService`: at most one published and one scheduled version per
dashboard; the scheduled version is never older than the published one; `publish_at > now()` at the moment of
scheduling; `unpublish_at > publish_at` when both are set.

### Derived publication status (`Dashboard::jsonSerialize()`)

`publicationStatus` stays in the JSON envelope for the frontend, derived: `published` when `published_version_id`
is set and `now()` is before its `unpublish_at` (or none), `scheduled` when `scheduled_version_id` is set and its
`publish_at` is in the future, otherwise `draft`. New fields: `publishedVersion` ({versionNumber, createdAt,
createdBy, publishedAt}), `draftVersion` (the same shape, or null when the newest version is the published one),
`scheduledVersion` ({versionNumber, publishAt}), `unpublishAt`, `hasDraft`, `canPublish`.

### Lazy materialisation

Every read that resolves the published version first runs `materialise()`: when `scheduled_version_id` is set and
its `publish_at <= now()`, it becomes `published_version_id` (stamped `published_at`, `published_by`) and the pointer
clears; when the published version's `unpublish_at <= now()`, `published_version_id` clears. The existing
`materialiseScheduledDashboards()` does the same eagerly for cron. Correctness never depends on cron
(REQ-DASH-034 kept).

## Who sees what

| Person | Dashboard page | Edit mode and settings |
|---|---|---|
| Owner, administrator | working copy + draft bar with Publish, Schedule, View published version | working copy, bar under the edit bar with Save and publish |
| Member who may change the dashboard but not publish | working copy + draft bar without buttons, naming who can publish | working copy, same bar |
| Reader (colleague, group member who may only view) | published version's snapshot; nothing when none is published | not reachable |
| Start page, kiosk, public share, embed, template copy source | published version's snapshot | not reachable |

`PlacementReader::forViewer(dashboard, viewer)` is the one place that decides: editors get
`placementMapper->findByDashboardId()`, everyone else gets the published snapshot's `placements` (and its
`translations` for the language variant). `KioskService`, `PublicShareService`, `EmbedService`,
`PublicStartController` and `DashboardApiController::show()` call it; none of them reads the placement table directly
any more. Widget data endpoints keep answering by placement id: ids are stable across saves, so a published snapshot's
placement ids resolve. A placement removed in the draft but still in the published snapshot still answers for a
reader until the draft is published.

A dashboard with no readers (REQ-PUB-002 decision 5) is detected by `DashboardAudience::hasReaders(dashboard)`: any
share row, public share, kiosk link, embed token, group audience, template flag or child dashboard means readers.

## Publishing

- `POST /api/dashboards/{uuid}/publish` (kept): sets `published_version_id` to the newest version (the draft),
  stamps it, clears `scheduled_version_id` and its `publish_at`. Idempotent when the newest version is published.
  Body `{unpublishAt}` optional.
- `POST /api/dashboards/{uuid}/unpublish` (kept): clears `published_version_id`; the version keeps `published_at`
  for the history. "Take offline" on the boards.
- `POST /api/dashboards/{uuid}/schedule` (kept): `{publishAt, unpublishAt?}` sets `scheduled_version_id` to the
  newest version with its `publish_at`; `unpublishAt` goes on the version that will be live. `DELETE` on the same
  route cancels the schedule.
- `PUT /api/dashboard/{id}` with `draft: true` and `publish: true` (new flag): `saveWithVersion` then publish in the
  same transaction. "Save and publish" on `LpConcept`.
- Permission: `DashboardPublicationGuard::assertMayPublish()` (owner or administrator; group dashboards: the
  administrator and the Editor who owns it), checked before any write. The action matrix entries
  `dashboard.publish`, `dashboard.unpublish`, `dashboard.schedule` stay.

## Versions

- `GET /api/dashboards/{uuid}/versions` adds per version `state`: `published`, `draft`, `scheduled` (with
  `publishAt`) or `history`.
- `GET /apps/launchpad/{slug}?version={n}` renders the page from that version's snapshot, read-only, with the viewing
  bar; the API side is `GET /api/dashboards/{uuid}/versions/{n}` (kept) plus the page reading it. 403 for whoever may
  not open the Versions tab; 404 for a pruned number.
- Restore (kept endpoint) writes the pre-restore version only when the newest version differs from the working copy
  (it normally does not, since every save versions), then applies the snapshot to the working copy, including the
  translations, and writes a new version with note "Restored version {n}". The dashboard now has a draft.
- Retention: `pruneOldVersions()` skips the published, scheduled and newest version, so the 50 limit never deletes
  what readers see.

## Migration (`Version002026Date2026113000000`)

1. Add the columns above.
2. For every dashboard without a version: write one from the working copy (note "Saved at upgrade", `created_by`
   the owner), so every dashboard has a version to point at.
3. Map the old state onto the pointers, per dashboard, newest version `v`:
   - `published`: `published_version_id = v`, `v.published_at = published_at` (or `updated_at`), `v.unpublish_at =
     unpublish_at`.
   - `scheduled`: `scheduled_version_id = v`, `v.publish_at = publish_at`, `v.unpublish_at = unpublish_at`.
   - `draft`: no pointer; the newest version is the draft.
4. Nothing is deleted. Reversal: the old columns still hold the old state until the later drop migration.

No reader loses a dashboard: a published dashboard's working copy becomes its published version, byte for byte.

## Frontend

- `useDashboardStore`: `publishedVersion`, `draftVersion`, `scheduledVersion`, `hasDraft`, `canPublish`; actions
  `publish`, `unpublish`, `schedule`, `cancelSchedule`, `saveAndPublish`, `viewVersion(n)`.
- `DraftBar.vue` (new, under the header; `LpConcept`): four states by props `canPublish`, `scheduledVersion`,
  `inEditMode`, `dirty`.
- `VersionViewBar.vue` (new; `LpVersieBekijken`) and the read-only page state (`route.query.version`).
- `PublicationTab.vue` rewritten to `LpPublicatie`; `VersionsTab.vue` gains the Status column, View per version and
  the footer View this version; `RestoreVersionDialog.vue` copy per `LpVersieTerugzetten`.
- Every string in nl and en, then the other shipped locales.

## Risks

- A reader's widget asks data for a placement the draft deleted: it still exists until publish, so the data route
  answers. After publish the snapshot no longer lists it. No dangling calls.
- Template re-sync (REQ-RESYNC-001) now writes a draft on each copy; an administrator who wants the copies live at
  once gets "Publish all copies" in the re-sync dialog (task 9), otherwise each owner publishes.
