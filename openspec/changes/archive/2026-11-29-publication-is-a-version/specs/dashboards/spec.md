# Delta: dashboards

## ADDED Requirements

### Requirement: Exactly one version of a dashboard is published (REQ-PUB-001)

A dashboard MUST point at at most one published version (`published_version_id`) and at most one scheduled version
(`scheduled_version_id`), both rows of its own versions. The version that is live carries `published_at`,
`published_by` and an optional `unpublish_at`; the scheduled version carries `publish_at`. Every Save of edit mode
or of the dashboard settings writes a version (dashboard-versioning REQ-VERS-010); the newest version is the draft
whenever it is not the published version. `publicationStatus` in the dashboard payload is derived: `published` while
the published version is live, `scheduled` while a scheduled version waits, otherwise `draft`; the payload also
carries `publishedVersion`, `draftVersion`, `scheduledVersion`, `unpublishAt`, `hasDraft` and `canPublish`.

#### Scenario: A save makes a draft, not a publication

- **GIVEN** Femke's group dashboard "Intranet Zuiddrecht" has version 14 published
- **WHEN** Pieter moves a widget in edit mode and chooses Save
- **THEN** version 15 MUST be written, `publishedVersion` MUST still be 14, `draftVersion` MUST be 15 and `hasDraft`
  MUST be true

#### Scenario: Publishing points at the draft

- **GIVEN** the same dashboard with version 14 published and version 15 the draft
- **WHEN** Femke sends `POST /api/dashboards/{uuid}/publish`
- **THEN** `published_version_id` MUST be 15 with `published_at` now and `published_by` Femke, `draftVersion` MUST be
  null, and version 14 MUST stay in the list as history

#### Scenario: Only one scheduled version

- **GIVEN** version 15 is scheduled for Monday 08:00
- **WHEN** Pieter saves again (version 16) and Femke schedules for Tuesday 08:00
- **THEN** `scheduled_version_id` MUST be 16 with Tuesday's `publish_at`, and version 15 MUST carry no `publish_at`

@e2e exclude an invariant of the stored pointers, not visible on a page; pinned by PHPUnit on DashboardPublicationService

### Requirement: A dashboard nobody else can see publishes on Save (REQ-PUB-002)

When a dashboard has no readers besides the people who may change it (no share, no public link, no kiosk link, no
embed token, no group audience, not a template, no child dashboard), a Save MUST publish the new version at once and
no draft bar MUST be shown. The first share, public link, kiosk link, embed token or group audience MUST switch the
dashboard to the draft flow, with the version of that moment published.

#### Scenario: A private personal dashboard

- **GIVEN** Sanne's personal dashboard "Mijn week", shared with nobody
- **WHEN** she saves edit mode
- **THEN** the new version MUST be the published version and the page MUST show no draft bar

@e2e exclude pinned by PHPUnit on DashboardPublicationService::afterSave without readers

#### Scenario: The first share starts the draft flow

- **GIVEN** the same dashboard, version 3 published on save
- **WHEN** Sanne shares it with Jan and then saves a change (version 4)
- **THEN** Jan MUST see version 3, Sanne MUST see version 4 with the draft bar, and the bar MUST offer Publish now

@e2e exclude pinned by PHPUnit on DashboardAudience::hasReaders and afterSave

### Requirement: Readers always get the published version (REQ-PUB-003)

Every reader who may not change the dashboard, and every unattended reader (the start page, kiosk mode, a public
share, an embed, a template copy taking its source), MUST receive the published version's snapshot: its placements,
columns, look and language variants. A dashboard without a published version MUST be absent for them (not listed,
404 or the share's "not available" state), whatever its draft holds. People who may change the dashboard MUST
receive the working copy. One reader function, `PlacementReader::forViewer()`, MUST make this choice; no reader route
MUST read the placement table directly.

#### Scenario: Colleague keeps the published layout

- **GIVEN** "Intranet Zuiddrecht" with version 14 published and a draft 15 that removed the widget Verjaardagen
- **WHEN** Jan, who may only view, opens the dashboard
- **THEN** he MUST see Verjaardagen, as in version 14

#### Scenario: Kiosk, share and embed

- **GIVEN** the same dashboard with a kiosk link, a public share and an embed token on its Nieuws widget
- **WHEN** the kiosk screen, the public link and the embed load
- **THEN** each MUST render version 14; after Femke publishes 15, each MUST render 15 on its next load

#### Scenario: Nothing published, nothing to see

- **GIVEN** Sanne's new group dashboard "Open dag 2027" that has never been published
- **WHEN** a group member lists dashboards and opens its link
- **THEN** it MUST not be listed and the link MUST answer 404, while Sanne and administrators open it with the draft bar

@e2e exclude pinned by PHPUnit per reader route in PlacementReaderTest

### Requirement: Publishing can be scheduled on the draft (REQ-PUB-004)

`POST /api/dashboards/{uuid}/schedule` with `{publishAt, unpublishAt?}` MUST make the newest version the scheduled
version with that `publish_at`; `publishAt` MUST be in the future and `unpublishAt`, when given, after it, else 400
with the existing message. `DELETE` on the same route MUST cancel the schedule. When `publish_at` passes, the
scheduled version MUST become the published version on the next read (lazy) or cron run, stamped as a publish. When
the live version's `unpublish_at` passes, the dashboard MUST have no published version until someone publishes again.

#### Scenario: Goes live on Monday

- **GIVEN** Femke schedules draft 15 for Monday 08:00 and it is Sunday
- **WHEN** Jan opens the dashboard on Sunday and again on Monday 08:05
- **THEN** he MUST see version 14 on Sunday and 15 on Monday, and `publishedVersion` MUST then read 15

#### Scenario: Comes down on

- **GIVEN** "Open dag" is published with `unpublishAt` yesterday 17:00
- **WHEN** a colleague lists dashboards today
- **THEN** "Open dag" MUST not be among them, and its owner MUST see the Publication tab reading Nothing published

@e2e exclude needs the clock to pass a take-down time; pinned by PHPUnit on DashboardPublicationService::materialise

#### Scenario: Cancel the schedule

- **GIVEN** draft 15 is scheduled
- **WHEN** Femke chooses Cancel schedule
- **THEN** `scheduledVersion` MUST be null, 15 MUST stay the draft and 14 MUST stay published

### Requirement: Who may publish (REQ-PUB-005)

Publish, Take offline, Schedule, Cancel schedule and Save and publish MUST be allowed to the dashboard's owner and to
a Nextcloud administrator (and, for a group dashboard, to the Editor who created it), checked by
`DashboardPublicationGuard::assertMayPublish()` before any write. A person who may change the dashboard but may not
publish MUST get 403 on these actions and MUST see the draft bar without its buttons, naming who can publish.

#### Scenario: A member saves but cannot publish

- **GIVEN** Pieter may add widgets to "Intranet Zuiddrecht" and is not its owner
- **WHEN** he saves a change and then sends `POST /api/dashboards/{uuid}/publish`
- **THEN** the save MUST succeed as a draft, the publish MUST answer 403, and his bar MUST read "Only Femke de Wit
  or an administrator can publish"

#### Scenario: Save and publish refused as one

- **GIVEN** the same Pieter in edit mode with changes
- **WHEN** he sends `PUT /api/dashboard/{id}` with `draft: true, publish: true`
- **THEN** the server MUST answer 403 and MUST write neither the version nor the publication

@e2e exclude pinned by PHPUnit on the guarded save (403, nothing written)

### Requirement: The upgrade keeps every dashboard as readers saw it (REQ-PUB-006)

The migration MUST give every dashboard without a version one version from its working copy (note "Saved at
upgrade"), and MUST map the old `publication_status` onto the pointers: `published` makes the newest version the
published version (keeping `published_at` and `unpublish_at`), `scheduled` makes it the scheduled version with the
old `publish_at`, `draft` leaves both pointers empty. The old columns MUST stay until a later migration drops them.
No version, placement or translation MUST be deleted.

#### Scenario: A published dashboard after the upgrade

- **GIVEN** an instance where "Intranet Zuiddrecht" is `published` with three versions
- **WHEN** the migration runs
- **THEN** its newest version MUST be the published version and Jan MUST see exactly what he saw before the upgrade

@e2e exclude runs once in the upgrade; pinned by PHPUnit on MapPublicationOntoVersions

#### Scenario: A dashboard that never had a version

- **GIVEN** a `draft` dashboard with no version rows
- **WHEN** the migration runs
- **THEN** it MUST have one version "Saved at upgrade", no published version, and its owner MUST see the draft bar

@e2e exclude runs once in the upgrade; pinned by PHPUnit on MapPublicationOntoVersions

### Requirement: The draft bar says what colleagues see (REQ-PUB-007)

While a person who may change a dashboard views it and it has a draft, a bar MUST run under the header (board
`launchpad/LpConcept`): "You are working in a draft. Colleagues still see the version of {when} until you publish."
with View published version, Schedule and Publish now for whoever may publish, and without buttons but naming who
can publish for whoever may not. A scheduled draft's bar MUST read "This draft goes live on {when}. Until then
colleagues see the version of {when}." with Change schedule and Publish now. In edit mode the bar MUST sit under the
edit bar and offer Save and publish, which saves the draft and publishes in one request. Working in the dashboard
settings MUST show the same bar. No bar MUST be shown when the newest version is published, or when the dashboard
has no readers (REQ-PUB-002).

#### Scenario: Bar for a publisher

- **GIVEN** Femke opens "Intranet Zuiddrecht" with draft 15 and published 14
- **WHEN** the page renders
- **THEN** the bar MUST name the version of 2 October and offer View published version, Schedule and Publish now, and
  Publish now MUST make 15 the published version and remove the bar

#### Scenario: Save and publish in edit mode

- **GIVEN** Femke in edit mode with two unsaved changes
- **WHEN** she chooses Save and publish under the edit bar
- **THEN** one request MUST save the draft and publish it, edit mode MUST end and no bar MUST remain

@e2e exclude pinned by Vitest ViewsVersionView (Save and publish asks the save to publish) and PHPUnit on the save

#### Scenario: Viewing the published version

- **GIVEN** the same page with the bar
- **WHEN** Femke chooses View published version
- **THEN** the page MUST show version 14 read-only with the version bar (dashboard-versioning REQ-VERSUI-006)

## MODIFIED Requirements

### Requirement: A manager can publish, unpublish and schedule a dashboard (REQ-SCHEDUI-001)

The owner of a dashboard, or an administrator, MUST find publication in the dashboard settings on their own
"Publication" tab (board `launchpad/LpPublicatie`), and nowhere else: the "Meer" menu and the dashboard row menu MUST
NOT offer Publish, Take offline or Schedule, and the Sharing tab MUST NOT carry a schedule of its own. The tab MUST
show the card Published (the version, by whom, live since, with View and Take offline, or "Nothing published" and who
sees it), the card Draft (the version, by whom, what changed since the published version, with Publish now and
Schedule, or that the published version is the newest), and Schedule publication with Goes live on, Comes down on and
Save schedule. With a schedule set it MUST show Scheduled with the moment, Publish now, Change schedule and Cancel
schedule. It MUST show the server's message in the tab when a time is in the past. An administrator MUST get
"Settings" in the Meer menu on a dashboard they do not own, with Details, Publication and Versions.

#### Scenario: Schedule go-live

- **GIVEN** Sanne manages the dashboard "Open day" with a draft
- **WHEN** she opens Settings, tab Publication, and schedules it to go live tomorrow at 09:00
- **THEN** the tab reads Scheduled with that moment, and colleagues see the previous published version until then

#### Scenario: Past time refused

- **GIVEN** Sanne opens the Publication tab
- **WHEN** she enters a go-live time in the past and saves the schedule
- **THEN** the tab shows the refusal and nothing changes

#### Scenario: Publish and unpublish from the settings

- **GIVEN** Sanne's dashboard "Open day" has a draft and nothing published
- **WHEN** she chooses Publish now, then Take offline
- **THEN** the card Published first names the draft's version as live, then reads Nothing published, and the Meer
  menu offers neither action

### Requirement: REQ-DASH-032 Publish action

`POST /api/dashboards/{uuid}/publish` MUST make the dashboard's newest version its published version, stamping
`published_at` and `published_by` on that version and clearing any schedule, and MUST be idempotent when the newest
version is already published. It is gated to the owner or a Nextcloud administrator (REQ-PUB-005). The optional
body `{unpublishAt}` sets when the dashboard comes down.

#### Scenario: Publish a draft dashboard

- **GIVEN** alice's dashboard with version 7 published and version 8 the draft
- **WHEN** alice sends `POST /api/dashboards/{uuid}/publish`
- **THEN** `publishedVersion.versionNumber` MUST be 8, `draftVersion` MUST be null and the response MUST be 200

#### Scenario: Only owner or admin can publish

- **GIVEN** alice's dashboard has a draft
- **WHEN** bob (non-owner, non-admin) sends `POST /api/dashboards/{uuid}/publish`
- **THEN** the system MUST return HTTP 403 with `Forbidden: owner or admin only` and the published version MUST not
  change, while an administrator MUST be able to publish it through the same endpoint

#### Scenario: Publish is idempotent

- **GIVEN** version 8 is the newest and published, with `published_at` 14:30
- **WHEN** alice publishes again
- **THEN** the response MUST be 200 and `published_at` MUST stay 14:30

### Requirement: REQ-DASH-034 Schedule action

`POST /api/dashboards/{uuid}/schedule` MUST schedule the newest version per REQ-PUB-004, refusing a past or
unparseable `publishAt` with 400 `publishAt must be a future timestamp`. A scheduled version whose `publish_at` has
passed MUST count as published on every read (lazy materialisation), with no dependency on a background job for
correctness; `DashboardService::materialiseScheduledDashboards()` MAY flip the rows eagerly.

#### Scenario: Schedule a draft dashboard

- **GIVEN** alice's dashboard with version 7 published and version 8 the draft, at 10:00
- **WHEN** alice sends `POST /api/dashboards/{uuid}/schedule` with `{"publishAt": "2026-04-01T10:00:00Z"}`
- **THEN** `scheduledVersion` MUST read version 8 with that `publishAt`, `publicationStatus` MUST read `scheduled`,
  and the response MUST be 200

#### Scenario: Scheduled dashboard becomes visible when publishAt passes (lazy materialisation)

- **GIVEN** alice scheduled version 8 for 14:30 and it is 14:35
- **WHEN** bob calls `GET /api/dashboards/visible` and opens the dashboard
- **THEN** he MUST get version 8, and the dashboard's `publicationStatus` MUST read `published`, whether or not cron
  has run

#### Scenario: Future-scheduled dashboard hidden from non-owners

- **GIVEN** alice scheduled version 8 of a never-published dashboard for next week
- **WHEN** bob calls `GET /api/dashboards/visible`
- **THEN** bob MUST NOT see the dashboard, and alice MUST see it with `publicationStatus` `scheduled`

#### Scenario: Cannot schedule with past date

- **GIVEN** it is 10:00
- **WHEN** alice schedules for 09:00
- **THEN** the response MUST be 400 with `publishAt must be a future timestamp` and nothing changes

#### Scenario: Cannot schedule with empty / unparseable publishAt

- **GIVEN** any logged-in owner
- **WHEN** they send `{}` or `{"publishAt": "not-a-date"}`
- **THEN** the response MUST be 400 with the same message and nothing changes

#### Scenario: Optional eager materialisation via DashboardService

- **GIVEN** rows whose scheduled version's `publish_at <= now()`
- **WHEN** `DashboardService::materialiseScheduledDashboards()` runs
- **THEN** each MUST get that version as its published version, stamped, and the method MUST return the count
@e2e exclude every read materialises lazily, so no HTTP response shows whether the stored row flipped; pinned by PHPUnit on the service

## REMOVED Requirements

### Requirement: REQ-DASH-031 Publication-state schema

**Reason**: replaced by REQ-PUB-001; publication is a pointer to a version, no longer a status column of the
dashboard. The columns stay one release for the migration of REQ-PUB-006.

### Requirement: REQ-DASH-035 Migration backfill to published state

**Reason**: replaced by REQ-PUB-006, the migration onto version pointers.

### Requirement: REQ-DASH-036 Draft visibility restrictions

**Reason**: replaced by REQ-PUB-003; a draft is a version only editors see, and a dashboard without a published
version is absent for readers.
