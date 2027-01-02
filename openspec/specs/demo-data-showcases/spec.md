---
status: done
---

# Demo Data Showcases Specification

## Purpose

The `demo-data-showcases` capability provides administrators with one-click installation of pre-built, fully populated example dashboards that illustrate different organizational use cases. Showcases are bundled as ZIP archives containing a machine-readable `export.json` manifest plus per-locale page JSON files and media assets, loaded from disk on demand, and installed as `group_shared` dashboards visible to all users (via REQ-DASH-012 default-group sentinel). The capability includes widget type validation, graceful skip-on-missing for unknown widgets, NL-only localization in v1, and idempotent installation via API and CLI commands.

## Data Model

Showcases are stored as ZIP archives under `showcases/{id}/{id}.zip` within the app bundle. Each ZIP contains:

- `export.json` — the canonical machine-readable manifest with full page content
- `{locale}/` — per-locale directory tree (e.g. `nl/`)
- `{locale}/home.json` — home page layout and widget definitions
- `{locale}/navigation.json` — navigation configuration
- `{locale}/footer.json` — footer configuration
- `{locale}/_media/*.jpg` — bundled image assets referenced by widget `src` fields

**`export.json` top-level shape:**

```json
{
  "exportVersion": "1.3",
  "schemaVersion": "1.3",
  "exportDate": "2026-03-07T12:00:00.000Z",
  "requiresMinVersion": "0.8.11",
  "language": "nl",
  "pages": [
    {
      "_exportPath": "home",
      "uniqueId": "page-<stable-uuid>",
      "title": "...",
      "content": { }
    }
  ],
  "navigation": { "type": "megamenu", "items": [] },
  "footer": { "content": "..." },
  "comments": []
}
```

**Per-page content object shape** (from `{locale}/home.json` or inline in `export.json` pages):

```json
{
  "uniqueId": "page-<stable-uuid>",
  "title": "...",
  "language": "nl",
  "layout": {
    "columns": 1,
    "rows": [
      {
        "columns": 1,
        "backgroundColor": "",
        "collapsible": false,
        "widgets": [
          {
            "type": "heading",
            "column": 1,
            "order": 1,
            "content": "Welkom",
            "level": 2
          },
          {
            "type": "text",
            "column": 1,
            "order": 2,
            "content": "Markdowntekst hier"
          },
          {
            "type": "image",
            "column": 1,
            "order": 3,
            "src": "zorgteam.jpg",
            "alt": "Het zorgteam",
            "objectFit": "cover"
          }
        ]
      }
    ],
    "sideColumns": {
      "left":  { "enabled": false, "backgroundColor": "", "widgets": [] },
      "right": { "enabled": false, "backgroundColor": "", "widgets": [] }
    }
  }
}
```

Widget objects use **inline flat fields** — there is no `position.{x,y,w,h}` or `config` sub-object. Placement is specified by `column` (integer) and `order` (integer) within a row. The layout is row-based, not grid-coordinate-based.

The 8 widget types used across bundled showcases are:

| Type | Required fields | Notes |
|---|---|---|
| `heading` | `content`, `level` (1–5) | |
| `text` | `content` (markdown) | |
| `divider` | `style`, `color`, `height` | |
| `links` | `layout` (`tiles`\|`list`), `columns`, `items[]` | |
| `image` | `src` (bare filename), `alt`, `objectFit` | `src` resolves relative to `_media/` on install |
| `file` | `path` (relative), `name` | File may not exist in fresh install; skip-on-missing applies |
| `news` | `sourcePath`, `layout`, `columns`, `limit`, `sortBy`, `sortOrder`, `showImage`, `showDate`, `showExcerpt`, `autoplayInterval`, `filters` | Runtime resolution — no embedded data |
| `video` | `provider`, `src` (URL), `title`, `autoplay`, `loop`, `muted` | |
| `people` | `selectionMode`, `filters`, `layout`, `columns`, `limit`, `sortBy`, `showFields{}` | Queries live user data at render time |

Showcase installations create `group_shared` dashboard records with:
- `type = 'group_shared'`
- `groupId = 'default'` (visible to all users via REQ-DASH-012)
- `metadata.showcaseId = '{showcase-id}'` (for idempotency tracking)
- `metadata.sourceLanguage = '{language-code}'`

> **NOTE — LaunchPad improvement**: Per-showcase idempotency tracking via `metadata.showcaseId` is a LaunchPad design decision. The reference implementation used a single app-wide boolean flag (`demo_data_imported`) which only works for a single dataset and cannot distinguish between multiple installed showcases. LaunchPad's per-showcase approach is strictly more correct and is not a port of the reference behavior.

The system maintains a registry of installed showcases by querying existing dashboards with matching showcase ID in metadata.

## Requirements

### Requirement: REQ-DEMO-001 Bundled showcase ZIP archives

The system MUST ship a showcase ZIP archive per bundled id under
`data/demo-showcases/{id}/{id}.zip`, and `DemoShowcasesService::BUNDLED_IDS` is the
list of record. Each ZIP MUST carry a `manifest.json` plus one
`dashboards/{uuid}.json`, and MAY carry `metadata-fields.json` and an `assets/`
tree. Each `manifest.json` MUST contain:
- `schemaVersion`: schema version integer
- `scope`: `"dashboard"`
- `dashboardCount`: number of dashboards in the archive
- `showcaseId`: the bundled id, matching the directory and file name
- `showcaseName`: the name an admin sees in the gallery
- `showcaseDescription`: one sentence saying what the dashboard shows
- `showcaseLanguage`: locale code of the dashboard's own copy

Each `dashboards/{uuid}.json` MUST declare `type: "group_shared"`, a null `userId` and a `showcase-{id}` slug, so an installed showcase is a group dashboard rather than someone's personal one. Its `permissionLevel` MUST be `view_only`, except for a showcase that shows a shared intranet colleagues add to, which MAY be `add_only`.

**This paragraph previously described an `export.json` plus a `nl/` locale tree, and
neither has ever been in any bundled ZIP.** The archives have always been
`manifest.json` + `dashboards/`, which is what `ExportService` writes and
`ImportService` reads. The spec described a format the code does not produce, so a
reader implementing against it would have built something no bundled archive matches.

Two kinds of showcase are bundled, and the difference is what a reader takes away.

**Organisation showcases** answer "what does an intranet built on this look like".
They are Dutch, and they mirror the reference source dataset so existing copy and
screenshots stay reusable:
- `de-bron`, a healthcare and nursing organisation
- `de-linden`, a university
- `gemeente-duin`, a municipality
- `horizon-labs`, a tech startup
- `van-der-berg`, a law firm
- `zuiddrecht-intranet`, the intranet of the demo municipality Zuiddrecht, which every colleague may add widgets to (`add_only`)
- `zuiddrecht-management`, the management information of Zuiddrecht (`view_only`)

**Role showcases** answer a different question: what one person's working day looks
like on one page.
- `case-handler`, a case handler's cases, tasks, agenda and unread mail

**Feature showcases** show one capability on its own.
- `drilldown`, four bar lists over 50,000 reports that filter each other along the
  province, municipality and district hierarchy (cross-widget filter, board
  LpDemoDrilldown). The archive carries the dashboard's `hierarchies`; the reports
  themselves live in the `cwf-perf` register, which is seeded separately.

Every showcase is drawn as a board (LpDemo*, LpIntranet, LpManagement) and the archive
follows its board.

A role showcase MAY be in English. `case-handler` places the fleet's own widgets (a
dossiq case list, the Tasks app, a calendar, unread mail) and those carry English
labels, so a Dutch shell around English content would read as a half-translation.
Its texts carry Dutch as a second language (language maps on the declared widget text
paths, widget-texts-per-language REQ-WTL-001), because its board LpDemoCaseHandler is
drawn and compared in Dutch. A manifest's `showcaseTranslations` names the showcase in
each language; an install SHALL write them as the dashboard's translation rows, the
`showcaseLanguage` row primary (REQ-DEMO-013), so the title and the dashboard list follow
the reader's language. The five organisation showcases stay NL-only.

#### Scenario: Showcase ZIP archives exist and load without error
- **GIVEN** LaunchPad is installed and enabled
- **WHEN** the system initializes
- **THEN** every id in `BUNDLED_IDS` MUST be readable from `data/demo-showcases/{id}/{id}.zip`
- **AND** each ZIP MUST contain a `manifest.json` parseable as JSON, carrying the required fields
- **AND** each `manifest.json` `showcaseId` MUST equal the directory and file name it was read from

@e2e exclude Archive shape is a packaging contract with no browser surface; pinned for every bundled id by DemoShowcasesServiceTest::testEveryBundledIdShipsAReadableArchive.

#### Scenario: export.json version is checked against minimum app version
- **GIVEN** showcase `de-bron` with `"requiresMinVersion": "0.8.11"` in `export.json`
- **WHEN** the running app version is older than `0.8.11`
- **THEN** the system MUST reject the install with HTTP 422 and a clear version mismatch message
- **AND** the showcase MUST still appear in the list endpoint with `isInstalled: false`

@e2e exclude Not implemented: the archives carry a manifest.json with no requiresMinVersion, and the install path has no version check or 422 response.

#### Scenario: A showcase declares the language of its own copy
- **GIVEN** showcase `gemeente-duin` and showcase `case-handler`
- **WHEN** an admin lists the available showcases
- **THEN** `gemeente-duin` MUST declare `showcaseLanguage: "nl"`
- **AND** `case-handler` MUST declare `showcaseLanguage: "en"`, because a role showcase places widgets whose labels are English

#### Scenario: A Dutch reader sees the English case-handler showcase in Dutch

- **GIVEN** showcase `case-handler` (`showcaseLanguage: "en"`) whose manifest names it "Zaakbehandelaar" in `nl`
- **WHEN** an admin installs it
- **THEN** the dashboard MUST have a translation row `en` "Case handler", primary, and a row `nl` "Zaakbehandelaar"
- **AND** a reader whose Nextcloud language is Dutch MUST see "Zaakbehandelaar", "Mijn zaken", "Nieuwe zaak" and "Agenda openen"

@e2e exclude covered by `tests/Unit/Service/DemoShowcasesServiceTest.php::testInstallWritesTheManifestTranslationsAsDashboardRows` (phpunit); the install writes the translation rows and the Dutch texts the widgets resolve by reader language

#### Scenario: A role showcase installs as a read-only group dashboard
- **GIVEN** showcase `case-handler`
- **WHEN** an admin installs it
- **THEN** the installed dashboard MUST carry `type: "group_shared"` and `permissionLevel: "view_only"`
- **AND** it MUST place exactly four widgets: the case list, tasks, today's agenda and unread mail

#### Scenario: Invalid showcase ZIP is rejected
- **GIVEN** a showcase ZIP whose `manifest.json` is malformed or missing
- **WHEN** the system attempts to load it
- **THEN** the system MUST log an error
- **AND** the showcase MUST NOT appear in the available list
- **AND** installation attempts MUST return HTTP 500

@e2e exclude The bundled archives are all valid, so a browser run cannot arrange a broken one; a missing archive is pinned by DemoShowcasesServiceTest::testDescribeShowcaseReturnsNullWhenZipMissing, a malformed one by no test yet.

#### Scenario: The Zuiddrecht intranet lets colleagues add widgets
- **GIVEN** an administrator installed the `zuiddrecht-intranet` showcase
- **WHEN** a colleague opens "Intranet Zuiddrecht"
- **THEN** the dashboard is a group dashboard the colleague may add widgets to, and not edit or delete

#### Scenario: The management information is read only
- **GIVEN** an administrator installed the `zuiddrecht-management` showcase
- **WHEN** a colleague opens "Managementinformatie"
- **THEN** the dashboard shows the counts from the registers and offers no editing

### Requirement: REQ-DEMO-002 List available showcases endpoint

@e2e exclude Endpoint auth and install-state flags are API contracts: 401/403 and the list shape are pinned by AdminDemoShowcasesControllerTest and Newman's GET /api/admin/demo-showcases. The case-handler gallery entry is covered in the browser under REQ-DEMO-001.

The system MUST expose `GET /api/admin/demo-showcases`, admin-only, returning a JSON array with one item per available showcase: `id`, `name`, `description`, `thumbnailUrl`, `language`, `dashboardCount`, `widgetCount`, `wizardSample` (REQ-DEMO-012), `isInstalled` and, when installed, `installedDashboardUuid`.

#### Scenario: List endpoint requires admin role
- **GIVEN** a non-admin user
- **WHEN** they send `GET /api/admin/demo-showcases`
- **THEN** the system MUST return HTTP 403

#### Scenario: All showcases appear in the list
- **GIVEN** 5 showcase ZIP archives are present
- **WHEN** admin calls `GET /api/admin/demo-showcases`
- **THEN** the response MUST include 5 items
- **AND** each item MUST have `id`, `name`, `description`, `thumbnailUrl`, `language`, `dashboardCount`, `widgetCount`, `wizardSample`, `isInstalled`

#### Scenario: The counts come from the archive
- **GIVEN** a showcase archive holds 2 dashboards with 7 and 5 widget placements
- **WHEN** admin calls `GET /api/admin/demo-showcases`
- **THEN** that item MUST have `dashboardCount: 2` and `widgetCount: 12`
- **AND** the counts MUST be read from the archive itself, not from a stored number

#### Scenario: Installation status is accurate
- **GIVEN** admin has installed showcase `de-bron`
- **WHEN** they call `GET /api/admin/demo-showcases`
- **THEN** the `de-bron` item MUST have `isInstalled: true`
- **AND** MUST include `installedDashboardUuid`

#### Scenario: Installation status is false if not yet installed
- **GIVEN** showcase `horizon-labs` has never been installed
- **WHEN** admin calls `GET /api/admin/demo-showcases`
- **THEN** the `horizon-labs` item MUST have `isInstalled: false`
- **AND** MUST NOT include `installedDashboardUuid` (or it MUST be null)

### Requirement: REQ-DEMO-003 Install showcase endpoint

@e2e exclude The endpoint contract (201, 200 when already installed, 404, 403, surfaced skips) is pinned by AdminDemoShowcasesControllerTest and Newman's unknown-id 404; the group_shared result is covered in the browser for case-handler under REQ-DEMO-001. The nl/ locale tree, metadata.sourceLanguage and media extraction scenarios describe behaviour the archive format does not have.

The system MUST expose `POST /api/admin/demo-showcases/{id}/install` creating an installed showcase as a `group_shared` dashboard with `groupId = 'default'`. An optional `?lang=` query parameter is accepted for forward compatibility but always resolves to `nl` in v1. The created dashboard MUST be visible to all users (via REQ-DASH-012). Response format:

```json
{
  "installedDashboardUuid": "9b2df4a1-2e8c-4a3b-8f1c-5d7e9a1b2c3d",
  "skippedWidgets": []
}
```

If any widget types are unknown at install time, they MUST be silently skipped and listed in `skippedWidgets` array (graceful degradation). The endpoint MUST be admin-only (HTTP 403 for non-admin). Return HTTP 201 on success, HTTP 404 if showcase not found, HTTP 422 if version check fails, HTTP 400 if validation fails.

#### Scenario: Install showcase creates visible group-shared dashboard
- **GIVEN** admin sends `POST /api/admin/demo-showcases/gemeente-duin/install`
- **WHEN** the installation completes successfully
- **THEN** the system MUST create a dashboard with `type = 'group_shared'`, `groupId = 'default'`
- **AND** all users MUST see it in their `GET /api/dashboards/visible` response
- **AND** the response MUST return HTTP 201 with `installedDashboardUuid`

#### Scenario: Language parameter is accepted but resolves to NL in v1
- **GIVEN** admin sends `POST /api/admin/demo-showcases/de-linden/install?lang=en`
- **WHEN** the installation completes
- **THEN** the system MUST load the `nl/` locale tree (the only available locale)
- **AND** the installed dashboard MUST carry `metadata.sourceLanguage = 'nl'`

#### Scenario: Media assets are extracted on install
- **GIVEN** admin installs showcase `de-bron` which contains `nl/_media/zorgteam.jpg` inside the ZIP
- **WHEN** the installation completes
- **THEN** the service MUST extract all files from `nl/_media/` and store them in an accessible location
- **AND** `image` widgets referencing `"src": "zorgteam.jpg"` MUST resolve correctly at render time
- **AND** the response MUST not return an error due to missing media

#### Scenario: Unknown showcase returns 404
- **GIVEN** admin sends `POST /api/admin/demo-showcases/unknown-id/install`
- **WHEN** no showcase with that ID exists
- **THEN** the system MUST return HTTP 404 with message "Showcase not found"

#### Scenario: Non-admin user cannot install
- **GIVEN** a non-admin user
- **WHEN** they send `POST /api/admin/demo-showcases/de-bron/install`
- **THEN** the system MUST return HTTP 403

#### Scenario: Widgets with unknown types are skipped
- **GIVEN** showcase JSON references widget type `future-widget-v2` which is not registered
- **WHEN** admin installs the showcase
- **THEN** the widget MUST NOT be created
- **AND** the response MUST include `skippedWidgets: ["future-widget-v2"]`
- **AND** the installation MUST succeed (HTTP 201) with remaining valid widgets installed

#### Scenario: Response warns of skipped widgets
- **GIVEN** a showcase installation where 2 widgets are skipped
- **WHEN** the installation completes
- **THEN** the response MUST include `skippedWidgets: ["unknown-type-1", "unknown-type-2"]`
- **AND** the frontend or CLI MUST display a warning to the user

#### Scenario: Showcase metadata preserved for idempotency
- **GIVEN** an installed showcase dashboard
- **WHEN** the system queries it by dashboard ID
- **THEN** the dashboard metadata MUST contain `showcaseId: 'de-bron'` (or the relevant showcase ID)
- **AND** MUST also contain the source language

### Requirement: REQ-DEMO-004 Idempotent installation

@e2e exclude Not observable in the browser beyond the gallery's installed state; pinned by DemoShowcasesServiceTest::testInstallIsIdempotent and AdminDemoShowcasesControllerTest::testInstallReturns200WhenAlreadyInstalled. Installation is tracked by an app-config marker, not by dashboard metadata as written.

Reinstalling an already-installed showcase MUST return the existing dashboard's UUID without creating a duplicate. The system MUST track installation state by querying existing `group_shared` dashboards with matching `showcaseId` in metadata.

> **NOTE**: The reference implementation tracked idempotency using a single app-wide boolean flag, which only supports one demo dataset. LaunchPad's per-showcase `metadata.showcaseId` approach is more granular and is the correct design for a multi-showcase system. This is a LaunchPad improvement, not a port.

#### Scenario: Reinstall returns same UUID
- **GIVEN** admin has installed showcase `van-der-berg`, receiving UUID `U1`
- **WHEN** they install `van-der-berg` again
- **THEN** the system MUST return the same UUID `U1`
- **AND** no new dashboard MUST be created
- **AND** the existing dashboard MUST NOT be modified

#### Scenario: Each showcase maintains separate installation state
- **GIVEN** admin has installed both `de-bron` and `de-linden`
- **WHEN** they query installation status for both
- **THEN** both MUST show `isInstalled: true` with different UUIDs
- **AND** each has its own showcase metadata

### Requirement: REQ-DEMO-005 Widget type validation and skip-on-missing

At install time the system MUST decide, per widget, whether LaunchPad can render it, and place only those. A widget MUST be kept when any of these holds:

- it is a tile (`tileType` set), rendered by LaunchPad's tile renderer;
- its `widgetId` is one of LaunchPad's own widget types, listed in `lib/widget-types.json` (`object-list`, `nc-widget`, `calendar`, `text` and the rest);
- its `widgetId` is a Nextcloud dashboard widget registered on this instance (`IManager::getWidgets()`).

Anything else MUST be skipped, recorded in `skippedWidgets` and logged, and the installation MUST still succeed with the widgets that were kept. The case this exists for is a bare Nextcloud widget id whose app is not installed.

`lib/widget-types.json` is the one list of LaunchPad's own types. The frontend widget registry MUST equal it (`widgetRegistry.completeness.spec.js` reads the same file), so the types the installer keeps and the types the workspace renders cannot drift. A missing or malformed list MUST fail the install loudly rather than skip every LaunchPad widget.

An `nc-widget` MUST be kept whatever Nextcloud widget it proxies. The check is on the widget's type; whether the proxied app is installed decides what the tile shows, not whether it is placed. Checking the target would make a showcase's shape depend on which apps an instance happens to have.

A kept widget MUST keep its configuration: its `content` (the register an object-list reads, the widget an nc-widget proxies, a calendar's layout) MUST be copied onto the placement.

**Why this requirement was rewritten.** It used to say widgets were validated against "the registered widget registry", and the code read that as Nextcloud's registry only. LaunchPad's own types are not in it, so the `case-handler` showcase, built entirely from them, installed as an empty dashboard and still reported success. Behind that, the installer did not copy `content`, so a kept widget would have landed unconfigured. The first was caught by the e2e in `tests/e2e/demo-showcase-case-handler.spec.ts`, not by the unit suite, which opened the archive but never ran the install. The second was found while fixing the first, and the same e2e's configuration assertions would have been its next failure.

#### Scenario: A LaunchPad widget type is installed although Nextcloud does not register it
- **GIVEN** showcase `case-handler`, whose widgets are `object-list`, `nc-widget`, `calendar` and `nc-widget`
- **AND** none of those ids is in Nextcloud's dashboard registry
- **WHEN** an admin installs it
- **THEN** all four widgets MUST be placed
- **AND** `skippedWidgets` MUST be empty

#### Scenario: A kept widget keeps its configuration
- **GIVEN** showcase `case-handler`
- **WHEN** an admin installs it
- **THEN** the `object-list` placement MUST read register `dossiq`, schema `case`
- **AND** the two `nc-widget` placements MUST proxy `tasks` and `mail-unread`
- **AND** the `calendar` placement MUST carry its `internalCalendars` setting

#### Scenario: A Nextcloud widget whose app is not installed is skipped
- **GIVEN** a showcase with a `text` widget, a `recommendations` widget and a `mail-unread` widget
- **AND** Nextcloud registers `recommendations` but not `mail-unread`, because the Mail app is not installed
- **WHEN** the showcase is installed
- **THEN** `text` and `recommendations` MUST be placed
- **AND** `skippedWidgets` MUST be `["mail-unread"]`

@e2e exclude Needs an instance where a Nextcloud widget's app is deliberately absent, and no bundled showcase carries such a widget in a stable way; pinned by DemoShowcasesServiceTest::testInstallStillSkipsANextcloudWidgetWhoseAppIsMissing.

#### Scenario: Unknown widget type is skipped
- **GIVEN** a showcase with widget type `future-timeline` (neither a LaunchPad type nor registered)
- **WHEN** the showcase is installed
- **THEN** that widget MUST NOT be created
- **AND** `skippedWidgets` MUST include `"future-timeline"`
- **AND** other widgets in the showcase MUST still be created

@e2e exclude The bundled archives contain no unknown widget type, so no browser run can arrange one; pinned by DemoShowcasesServiceTest::testInstallSkipsUnknownWidgetTypes and testPartitionWidgetsTreatsTilesAsValid.

#### Scenario: Mixed valid and invalid widgets
- **GIVEN** a showcase with 5 widgets: 3 known, 2 unknown
- **WHEN** the showcase is installed
- **THEN** 3 valid widgets MUST be created
- **AND** 2 invalid widgets MUST be skipped
- **AND** `skippedWidgets` MUST be `["unknown-1", "unknown-2"]`
- **AND** the response MUST warn the admin

@e2e exclude Same limit as the scenario above, the bundled archives carry no unknown types; the partition is pinned by DemoShowcasesServiceTest and the surfaced list by AdminDemoShowcasesControllerTest::testInstallSurfacesSkippedWidgets.

#### Scenario: The list of LaunchPad types is the list the workspace renders
- **GIVEN** `lib/widget-types.json` and the frontend widget registry
- **WHEN** the frontend unit tests run
- **THEN** the registry's keys MUST equal the types in `lib/widget-types.json`

@e2e exclude A build-time contract with no runtime surface, enforced by src/constants/__tests__/widgetRegistry.completeness.spec.js, which reads lib/widget-types.json.

#### Scenario: Skip is logged for audit
- **GIVEN** a showcase installation with skipped widgets
- **WHEN** the installation completes
- **THEN** the system MUST log the event with showcase ID, widget types skipped, and admin user ID
- **AND** logs MUST be queryable for audit purposes

@e2e exclude Log output has no browser surface. Note the install log today carries the showcase id, dashboard uuid, skipped list and language, but not the admin user id this scenario asks for.

### Requirement: REQ-DEMO-006 Uninstall showcase endpoint

@e2e exclude An API contract pinned by the DemoShowcasesServiceTest uninstall tests, the AdminDemoShowcasesControllerTest destroy tests and Newman's DELETE. The case-handler e2e uninstalls in afterAll but asserts nothing about it.

The system MUST expose `DELETE /api/admin/demo-showcases/{id}` soft-removing an installed showcase (delete the dashboard and cascade to widget placements). The endpoint MUST be idempotent: calling it twice MUST both return HTTP 204, whether the showcase was installed or not.

#### Scenario: Uninstall deletes the dashboard
- **GIVEN** admin has installed showcase `gemeente-duin`, creating dashboard `D1`
- **WHEN** they send `DELETE /api/admin/demo-showcases/gemeente-duin`
- **THEN** the system MUST soft-delete dashboard `D1` and all its widget placements
- **AND** the response MUST return HTTP 204
- **AND** `GET /api/dashboards/visible` for any user MUST no longer include `D1`

#### Scenario: Uninstall is idempotent
- **GIVEN** admin sends `DELETE /api/admin/demo-showcases/de-bron`
- **WHEN** the showcase is not installed (or was already uninstalled)
- **THEN** the system MUST return HTTP 204 (not 404)

#### Scenario: Uninstall cascades to widgets
- **GIVEN** an installed showcase with 5 widgets
- **WHEN** admin uninstalls the showcase
- **THEN** the dashboard MUST be deleted
- **AND** all 5 widget placements MUST be deleted
- **AND** no orphaned widgets MUST remain

#### Scenario: Non-admin cannot uninstall
- **GIVEN** a non-admin user
- **WHEN** they send `DELETE /api/admin/demo-showcases/de-bron`
- **THEN** the system MUST return HTTP 403

### Requirement: REQ-DEMO-007 Localization support

All v1 bundled showcases are NL-only. Each showcase ZIP contains a single `nl/` locale directory. The install endpoint accepts an optional `?lang=` query parameter for forward compatibility; in v1 this parameter is accepted but always resolves to `nl`. Multi-locale support (EN, DE, FR variants) is a v2 goal. The installed dashboard MUST record its source language in metadata.

#### Scenario: Install always uses NL locale in v1
- **GIVEN** any of the 5 bundled showcases
- **WHEN** admin installs with or without a `?lang=` parameter
- **THEN** the system MUST load and install from the `nl/` locale tree
- **AND** the dashboard metadata MUST record `sourceLanguage: 'nl'`

@e2e exclude Describes an nl/ locale tree the archive format does not have; each showcase declares its language in its manifest instead (see REQ-DEMO-001).

#### Scenario: Language parameter accepted for forward compatibility
- **GIVEN** admin sends `POST /api/admin/demo-showcases/de-linden/install?lang=en`
- **WHEN** no `en/` locale exists in the ZIP
- **THEN** the system MUST fall back to `nl/` (the only available locale)
- **AND** MUST NOT return an error — graceful fallback is required

@e2e exclude An API parameter with no browser surface; the ?lang= value is passed through as the source language and has no test of its own.

#### Scenario: List endpoint includes language code
- **GIVEN** showcase list response
- **WHEN** items are returned
- **THEN** each item MUST include a `language` field (e.g. `'nl'`)
- **AND** the frontend MUST display the language to the admin

@e2e exclude Only partly covered: the case-handler e2e asserts the language field on two entries (case-handler and gemeente-duin), not every item, and nothing checks that the gallery displays it.

### Requirement: REQ-DEMO-008 Read-only showcase source files

@e2e exclude No browser test covers this requirement. The edit rule is pinned by PermissionServiceGroupSharedTest (a member reads, an Editor or a LaunchPad admin edits) and forking by DashboardServiceForkTest; nothing yet asserts the gallery offers only Install and Uninstall.

Bundled showcase archives under `data/demo-showcases/` are read-only source definitions and MUST NOT be edited or deleted through the admin UI, which offers "Install" and "Uninstall" only.

Installing a showcase creates a `group_shared` dashboard in the `default` group with `permissionLevel: view_only` (REQ-DEMO-001). Who may change it follows the rule for every group-shared dashboard (`PermissionService::getEffectivePermissionLevel()`), not the stored level alone:

- Nextcloud admins, LaunchPad admins and users with the Editor role or higher get `full` and MUST be able to edit it: widgets, layout, name.
- Everyone else MUST see it read-only.

Anyone who wants an editable version of their own MUST be able to fork it. The sidebar's "Add dashboard" button forks the dashboard currently shown into a personal copy (REQ-DASH-020, `POST /api/dashboards/{uuid}/fork`), and the copy carries every widget with its `content` and tile fields. Forking is refused while personal dashboards are switched off (REQ-ASET-003) and is bound by the per-user dashboard quota.

**Why this was rewritten.** It used to say "Installed dashboard is fully editable", which read as a contradiction of the `view_only` the showcases install with. Both were half the rule: `view_only` is what the audience gets, and admins and Editors can still edit.

#### Scenario: Showcase source files are not listed in editable templates
- **GIVEN** admin views the template management or dashboard list
- **WHEN** they look for editable templates
- **THEN** showcase source files MUST NOT appear
- **AND** showcase installations (installed dashboards) MUST appear as regular group-shared dashboards

#### Scenario: An installed showcase is read-only for its audience
- **GIVEN** showcase `case-handler` is installed
- **AND** user "alice" holds no admin or Editor role
- **WHEN** she opens it
- **THEN** she MUST be able to see it
- **AND** she MUST NOT be able to change its widgets, layout or name

#### Scenario: Admins and Editors can edit an installed showcase
- **GIVEN** showcase `case-handler` is installed
- **WHEN** a LaunchPad admin, a Nextcloud admin or a user with the Editor role opens it
- **THEN** they MUST be able to edit it like any other group-shared dashboard

#### Scenario: A user makes an editable copy of an installed showcase
- **GIVEN** showcase `case-handler` is installed and personal dashboards are allowed
- **WHEN** a user viewing it presses "Add dashboard" in the sidebar
- **THEN** a personal copy MUST be created that they own and can edit
- **AND** the copy MUST carry every widget with its configuration

#### Scenario: Admin UI prevents editing showcase source
- **GIVEN** the admin UI displaying a showcase card
- **WHEN** admin tries to click or interact with the source template
- **THEN** the UI MUST show only "Install" and "Uninstall" buttons
- **AND** MUST NOT offer "Edit" or "Delete source" options

### Requirement: REQ-DEMO-009 CLI commands for operations

@e2e exclude occ commands have no browser surface. DemoShowcasesInstallCommand and DemoShowcasesListCommand have no tests yet.

The system MUST expose two Symfony console commands for showcase management.

1. `php occ launchpad:demo-showcases:install <showcase-id> [--lang=nl] [--force]` — installs the specified showcase. The `--force` flag bypasses the idempotency guard and reinstalls even if the showcase is already installed (creating a new dashboard). Without `--force`, reinstall returns the existing UUID. Output MUST include the installed dashboard UUID and any skipped widgets.
2. `php occ launchpad:demo-showcases:list` — lists all available showcases with installation status. Output format: table with columns `ID`, `Name`, `Status`, `Language`.

Both commands MUST validate admin role (require Nextcloud admin user credentials or skip if run as web/cron context). Commands MUST be non-interactive and suitable for automation.

#### Scenario: Install via CLI
- **GIVEN** admin runs `php occ launchpad:demo-showcases:install de-bron`
- **WHEN** the command completes
- **THEN** the system MUST output "Installed dashboard {uuid}"
- **AND** the dashboard MUST be created and visible to all users

#### Scenario: Force reinstall via CLI
- **GIVEN** showcase `de-bron` is already installed with UUID `U1`
- **WHEN** admin runs `php occ launchpad:demo-showcases:install de-bron --force`
- **THEN** the command MUST reinstall the showcase, creating a new dashboard
- **AND** the old dashboard `U1` MUST be removed or superseded
- **AND** the command MUST output the new UUID

#### Scenario: Install without --force returns existing UUID
- **GIVEN** showcase `van-der-berg` is already installed with UUID `U1`
- **WHEN** admin runs `php occ launchpad:demo-showcases:install van-der-berg` (no --force)
- **THEN** the command MUST output the existing UUID `U1` without creating a duplicate
- **AND** MUST indicate that the showcase was already installed

#### Scenario: List command shows all showcases
- **GIVEN** 5 showcases available
- **WHEN** admin runs `php occ launchpad:demo-showcases:list`
- **THEN** the output MUST show a table with 5 rows
- **AND** each row MUST include showcase ID, name, and installation status (Installed/Not installed)

#### Scenario: CLI honors the same validation as API
- **GIVEN** admin tries to install a non-existent showcase via CLI
- **WHEN** the command runs
- **THEN** the system MUST output an error "Showcase not found"
- **AND** exit with code 1

### Requirement: REQ-DEMO-010 Demo seed of the boards

LaunchPad SHALL ship a demo seed that reproduces the LaunchPad boards: demo users and groups, an app tile catalogue,
announcements, a shared team folder and one dashboard per board, each with a fixed UUID. `occ launchpad:demo:load`
SHALL write it. Users that exist keep their password; dashboards with the seeded UUID are updated and get the seeded
placements and shares again.

#### Scenario: Running the seed twice

- **GIVEN** an instance where the seed ran once
- **WHEN** an administrator runs `occ launchpad:demo:load` again
- **THEN** no user, group, catalogue entry or dashboard is added
- **AND** every seeded dashboard has the same widgets, positions and shares as after the first run

#### Scenario: Pieter opens LaunchPad

- **GIVEN** the seed ran
- **WHEN** `pieter` opens LaunchPad
- **THEN** his dashboard Vandaag opens first
- **AND** Mijn werkplek, Intranet Zuiddrecht, Team Vergunningen and Managementinformatie are in his dashboard list

#### Scenario: A first visit

- **GIVEN** the seed ran with `--retire-showcases`
- **WHEN** `nieuw` opens LaunchPad
- **THEN** the page says "U heeft nog geen dashboard" and offers to start with the starter widgets

### Requirement: REQ-DEMO-011 Seed widgets wait for their type

A seed widget whose type is not registered on the instance SHALL be placed as its `fallback` entry when it has one and
that type is registered, and SHALL otherwise be skipped and reported. A seed tile SHALL be an `app-tile` when its app is
enabled and the `app-tile` type is registered, and a launcher tile in the tile's colour otherwise.

#### Scenario: The wiki widget is not built yet
@e2e exclude covered by tests/Unit/Service/DemoSeedWidgetsTest.php::testUnregisteredTypeUsesItsFallbackOrIsSkipped (phpunit): without a `wiki` type the entry is not placed and is reported as `wiki (Wiki)`; with the type registered the same entries place it

- **GIVEN** no `wiki` widget type is registered
- **WHEN** the seed runs
- **THEN** Mijn werkplek has no wiki widget and the command lists `wiki (Wiki)` as skipped
- **AND** after the type ships, the next run places it

### Requirement: REQ-DEMO-012 The wizard samples

The setup wizard's step 3 (REQ-WIZ-005) MUST offer three samples, as board `launchpad/LpSetup` draws them: Municipal intranet (`zuiddrecht-intranet`), KCC (a new bundled `zuiddrecht-kcc` showcase) and Management (`zuiddrecht-management`). Every other showcase stays in the Demo data tab only.

#### Scenario: The three samples are flagged and ordered
- **GIVEN** the bundled showcases
- **WHEN** admin calls `GET /api/admin/demo-showcases`
- **THEN** the first three items MUST be `zuiddrecht-intranet`, `zuiddrecht-kcc` and `zuiddrecht-management` with `wizardSample: true`
- **AND** every other item MUST have `wizardSample: false`

#### Scenario: The KCC sample is a showcase like the others
- **GIVEN** the bundled showcases
- **WHEN** admin opens the Demo data tab
- **THEN** the `zuiddrecht-kcc` showcase MUST be listed with its name and description in en and nl
- **AND** it MUST install and uninstall there like every other showcase (REQ-DEMO-001)

#### Scenario: The KCC sample installs
- **GIVEN** the `zuiddrecht-kcc` showcase is not installed
- **WHEN** admin calls `POST /api/admin/demo-showcases/zuiddrecht-kcc/install`
- **THEN** its dashboards MUST be created with the queue, the live waiting time and the knowledge base link widgets the card describes

### Requirement: REQ-DEMO-013 The demo seed installs every language it ships

A demo seed SHALL name its source language in a top-level `language` field (`en` when it has none). Each
`data/demo-seed/<seed>.<lang>.json` the seed ships SHALL be one more language of it. Without `--lang`,
`occ launchpad:demo:load` SHALL write every one of those languages: each widget text that holds a value per language
(`customTitle`, `tileTitle`, `acknowledgementPrompt` and the content paths of `lib/widget-text-paths.json` for the
widget's type, child placements of a container or tabs widget included) SHALL be a `{lang: text}` map of the source
text and each translation of it (widget-texts-per-language REQ-WTL-001), and each seeded dashboard SHALL have exactly
one `oc_launchpad_dash_translations` row per language, with its name and description in that language and the source
language as the primary (dashboard-language-content REQ-DASH-038). A text that has no translation stays a plain
string. A text that holds one value only (the app catalogue, announcements, widget settings outside the declared
paths) SHALL be written in the language the command resolves (the language of the seed's first user, then the server's
default language) when the seed ships it, and in the source language otherwise. With `--lang=<code>` the loader SHALL
install that one language as plain texts with one primary translation row per dashboard.

#### Scenario: An English reader and a Dutch reader of the same seed
@e2e exclude the loader is an occ command with no browser surface; pinned by tests/Unit/Service/DemoSeedServiceTest.php::testEveryShippedLanguageIsWrittenAsMaps and the live run in the change's tasks.md

- **GIVEN** the `zuiddrecht-boards` seed (source `en`) ships `zuiddrecht-boards.nl.json`
- **WHEN** an administrator runs `occ launchpad:demo:load`
- **THEN** the header of Today holds the title `{"en": "Today", "nl": "Vandaag"}`
- **AND** Today has a translation row `en` named Today, marked primary, and a row `nl` named Vandaag
- **AND** a user whose Nextcloud language is English sees Today, and after switching to Dutch sees Vandaag

#### Scenario: A seed written in English
@e2e exclude the loader is an occ command with no browser surface; pinned by tests/Unit/Service/DemoSeedServiceTest.php::testAnEnglishSeedWritesDutchAsTheSecondLanguage

- **GIVEN** a seed with `"language": "en"` that ships `<seed>.nl.json`
- **WHEN** the seed loads without `--lang`
- **THEN** its translation rows are `en` (primary) and `nl`, and its widget texts are maps with `en` first

#### Scenario: One language on request
@e2e exclude an occ option with no browser surface; pinned by tests/Unit/Service/DemoSeedServiceTest.php::testEnglishRunTranslatesInPlace

- **GIVEN** the `zuiddrecht-boards` seed
- **WHEN** an administrator runs `occ launchpad:demo:load --lang=en`
- **THEN** every widget text is a plain English string
- **AND** each dashboard has one translation row, `en`, marked primary

### Requirement: REQ-DEMO-018 The kvk registratie start page opens with a greeting band with figures

The seed `kvk-boards` SHALL open the registratie start page (board kvk/LpStart) with one header widget that greets the user, shows the date above the greeting and carries the user's four figures at the right of the same band.

#### Scenario: Sanne's greeting band
- **GIVEN** the example set `kvk` ran and `occ launchpad:demo:load --seed kvk-boards` ran after it
- **WHEN** `sanne.verhoeven` opens her start page
- **THEN** the first widget greets her by name under the date line, with tiles for "zaken op mijn naam", "termijnen deze week", "over tijd" and "vragen van het KCC" beside the greeting, each showing her own count
- **AND** no separate row of stat widgets follows it

#### Scenario: A figure caption in English
- **GIVEN** the same install loaded without `--lang`
- **WHEN** an English reader opens the page
- **THEN** the figure captions read in English

@e2e exclude covered by DemoSeedScenarioFactsTest::testEveryKvkFigureCaptionHasAnEnglishString (phpunit, the English seed strings)

### Requirement: REQ-DEMO-025 The kvk workload chart names people, not accounts

The workload chart of the kvk demo seed MUST group the cases by `assignee` with `groupBy.users: true`, so each bar
reads the colleague's display name, and MUST count assigned cases only, so unassigned cases add no "—" bar.

#### Scenario: Ruud reads the workload
- **GIVEN** the kvk demo seed is installed
- **WHEN** Ruud Hofstede opens the team lead's start page
- **THEN** the bars read "Yusuf Demir", "Sanne Verhoeven" and "Iris Brouwer", not "yusuf.demir" or "iris.brouwer"

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkWorkloadChartNamesPeopleAndCountsAssignedCasesOnly (phpunit, the seeded chart)

### Requirement: REQ-DEMO-026 The kvk KCC page lists have no pager

The kvk-boards seed's kcc page MUST set `content.pager` to false on its object lists ("Mijn werk" and "Vragen van het
KCC"), so each list shows its first rows without a pager or more line, as board kvk/Dashboard draws them.

#### Scenario: more KCC questions than the list shows
- **GIVEN** the kvk-boards seed is loaded and esmee.vos has 5 open KCC questions
- **WHEN** she opens her start page
- **THEN** "Vragen van het KCC" shows its first rows and no pager

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkStartPageListsHaveNoPager (phpunit, the seeded lists)

### Requirement: REQ-DEMO-027 The team lead's lead time chart refuses quietly

The kvk-boards seed SHALL set `endpointSource.refusedLabel` "Je hebt geen toegang tot deze cijfers." on the teamleider
"Doorlooptijd per zaaktype" chart.

#### Scenario: A reader without the reporting role
- **GIVEN** the kvk-boards seed is loaded and the reader lacks Dossiq's reporting role
- **WHEN** the reader opens "Mijn team"
- **THEN** "Doorlooptijd per zaaktype" shows "Je hebt geen toegang tot deze cijfers." as a muted line
- **AND** no English warning card is drawn

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadLeadTimeChartRefusesQuietly (phpunit, the seeded refused label); the role check itself is the endpoint's refusal, which Dossiq owns.

### Requirement: REQ-DEMO-014 A seed is a file in the data folder

LaunchPad SHALL treat every `data/demo-seed/<id>.json` as a seed with id `<id>`, and a file `<id>.<lang>.json` as a
translation of seed `<id>`, not as a seed. `occ launchpad:demo:load` without `--seed` SHALL load `zuiddrecht-boards`.

#### Scenario: A new seed file is a seed

- **GIVEN** a file `data/demo-seed/kvk-boards.json`
- **WHEN** an administrator runs `occ launchpad:demo:load --seed kvk-boards`
- **THEN** that seed is loaded
- **AND** `kvk-boards.en.json` is offered as its English translation, not as a seed

@e2e exclude covered by DemoSeedServiceTest::testSeedsAreTheFilesOfTheDataFolder (phpunit): kvk-boards is listed as a seed and kvk-boards.en is not

### Requirement: REQ-DEMO-015 A seed may use accounts another installer made

A seed with `"accounts": "existing"` SHALL NOT create, change or reset any user or group. It SHALL check that every user
and group it names exists, and SHALL refuse with a message naming each missing `user:<id>` and `group:<id>`, writing
nothing, when one is missing. When all exist it SHALL write its dashboards, shares and default dashboards as any seed.

#### Scenario: The example set ran first

- **GIVEN** the accounts and groups of the example set `kvk` exist
- **WHEN** an administrator runs `occ launchpad:demo:load --seed kvk-boards`
- **THEN** no user or group is created or changed
- **AND** `kvk-registratie` and `kvk-kcc` each have their group dashboard, and `ruud.hofstede` opens his team start page

#### Scenario: The example set did not run

- **GIVEN** the user `ruud.hofstede` does not exist
- **WHEN** an administrator runs `occ launchpad:demo:load --seed kvk-boards`
- **THEN** the command fails naming `user:ruud.hofstede`
- **AND** no dashboard is written

### Requirement: REQ-DEMO-028 The school example set has a start page per role

The seed `zuiddrecht-college-boards` SHALL write, on the accounts of learniq's example set `vo`, a start page for a
teacher (group `instructors`), a mentor, a pupil and the pupil administration, each the chosen start dashboard of a
person of the set, in Dutch with an English translation, without creating or changing an account.

#### Scenario: A teacher opens launchpad

- **GIVEN** `occ learniq:example-set:load vo` ran and `occ launchpad:demo:load --seed zuiddrecht-college-boards` ran after it
- **WHEN** `vo-docent-03` or `vo-docent-12` opens `/apps/launchpad/`
- **THEN** she sees the instructors' page Mijn werkdag with Vandaag eerst, Mijn werk and Van de school

@e2e exclude covered by `tests/Unit/Service/DemoSeedCollegeTeacherPageTest.php::testTheTeachersLandOnMijnWerkdag` and `::testTheTeacherPageShowsVandaagEerstMijnWerkAndVanDeSchool` (phpunit, the seeded page, its audience and the order of its cards)

#### Scenario: A pupil opens launchpad

- **GIVEN** the same install
- **WHEN** `vo-leerling-121` opens `/apps/launchpad/`
- **THEN** she sees Mijn dag with her hand-ins and tests from learniq and a link to Mijn Zuiddrecht

#### Scenario: The seed runs before the school set

- **GIVEN** learniq's `vo` set did not run
- **WHEN** `occ launchpad:demo:load --seed zuiddrecht-college-boards` runs
- **THEN** it stops and names the missing accounts, and writes nothing

@e2e exclude covered by DemoSeedServiceTest::testASeedOnExistingAccountsRefusesAMissingOne (phpunit): a seed on existing accounts stops, names the missing account and writes no dashboard (shown with kvk-boards, which goes through the same check)

### Requirement: REQ-DEMO-041 The school's Mijn werk is a row of live count tiles

The seed `zuiddrecht-college-boards` SHALL draw "Mijn werk" on the teachers' page and on the mentor's page as board
vaartveld/LpStart does: a section heading without a rule and a row of stat tiles, each with the work's name, the app
under it, a live number with a caption and one note, linking into learniq. The numbers come from learniq's own Today
answers for the signed-in user (`/apps/learniq/api/today/lessons`, `/review`, `/absent`, `/mentor-signals`) or from a
register count, never from a stored figure. A caption reads right for any number (the kit's caption has no plural
form that survives the reader-language map), and the note under the number is a reader text like the label and
caption. The title band keeps only the figures no tile shows.

#### Scenario: The mentor opens launchpad

- **GIVEN** `occ learniq:example-set:load vo` ran and `occ launchpad:demo:load --seed zuiddrecht-college-boards` ran after it
- **WHEN** `vo-docent-01` opens `/apps/launchpad/`
- **THEN** "Mijn werk" shows four tiles: Lessen (vandaag), Nakijken (te beoordelen), Mentorklas 3HV-B (met een signaal)
  and Mentorgesprekken (gepland), each with its note in the reader's language
- **AND** the title band shows no figures

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheCollegeMentorWorkIsARowOfFourCountTiles (phpunit, the seeded tiles and English notes)

#### Scenario: A teacher opens launchpad (school's Mijn werk is a row of live count)

- **GIVEN** the same install
- **WHEN** `vo-docent-03` opens `/apps/launchpad/`
- **THEN** "Mijn werk" shows three tiles: Lessen, Nakijken and Afwezig (vandaag)

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheCollegeTeachersWorkIsARowOfThreeCountTiles (phpunit, the seeded tiles)

### Requirement: REQ-DEMO-042 The school's Vandaag eerst lists one row per topic

The seed `zuiddrecht-college-boards` SHALL draw "Vandaag eerst" on the teachers', the mentor's and the administration's
page with one row per attention source (its title, its reason with the count, its action), as board vaartveld/LpStart
draws "Leesverslag H4b: 19 stukken binnen", not one card per record: the school's records carry no reader-facing name.
A source's title, reason and action label, and the widget's header note, are reader texts (REQ-WTL-008).

#### Scenario: The mentor opens launchpad (school's Vandaag eerst lists one row per topic)
@e2e exclude covered by DemoSeedScenarioFactsTest::testTheCollegeMentorAttentionListHasOneRowPerTopic (phpunit, the mentor's list is plain rows, one source per topic, the marking row carries the title "Nakijken" and the count reason); the count shown for `vo-docent-01` needs the loaded learniq example set

- **GIVEN** `occ learniq:example-set:load vo` ran and `occ launchpad:demo:load --seed zuiddrecht-college-boards` ran after it
- **WHEN** `vo-docent-01` opens `/apps/launchpad/`
- **THEN** "Vandaag eerst" shows "Nakijken" with "14 ingeleverde stukken wachten op nakijken", and no row titled by a uuid

#### Scenario: An English reader

- **GIVEN** the same install and `vo-docent-03` reads in English
- **THEN** the rows read "Mark work" and "handed-in pieces wait to be marked"

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheCollegeMarkingRowReadsInEnglish (phpunit, the English seed strings)

### Requirement: REQ-DEMO-029 Kvk Mijn werk tags draw at the board's weight
The kvk seed's "Mijn werk" object-list placement MUST set `--cn-board-tag-font-weight` to 500 in its
styleConfig.cssVars, so its case-type tags draw at 500 as on board kvk/Dashboard.

#### Scenario: seeded Mijn werk card
- GIVEN the kvk demo seed is installed
- WHEN the "Mijn werk" placement is read
- THEN its styleConfig.cssVars `--cn-board-tag-font-weight` is 500

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkMijnWerkTitleFitsAndItsTagsWeigh500 (phpunit, the seeded placement)

### Requirement: REQ-DEMO-030 Recente bestanden shows the board's three files

The kvk-boards seed SHALL configure the Dashboard's Recente bestanden widget to show at most three items and no
"Show all" link, so the card lists the three files board kvk/Dashboard draws under its "Bestanden" header link.

#### Scenario: Three recent files
- **GIVEN** the kvk-boards seed
- **THEN** the Recente bestanden widget's content has `limit` 3 and `showAll` false

### Requirement: REQ-DEMO-031 The kvk registratie team strip starts its initials after the presence line
The kvk-boards seed SHALL configure "Team registratie Utrecht" with `--cn-widget-single-row-title-grow` 0,
`--cn-widget-single-row-body-offset` -6px, `--cn-widget-single-row-padding` 18px 22px and
`--cn-widget-head-note-font-size` 14px.

#### Scenario: Board spacing
- **GIVEN** the kvk-boards seed
- **THEN** the team strip's style variables hold those four values

### Requirement: REQ-DEMO-032 The kvk team lead's Actie buttons match the board

The kvk teamleider "Termijnen in gevaar" Actie buttons MUST draw #343434 text with a #bebebe border.

#### Scenario: Termijnen in gevaar
- GIVEN the kvk example set's teamleider page
- WHEN a row draws its Actie button ("Herverdelen", "Voorrang geven", "Volgen")
- THEN its label is #343434 and its border #bebebe, as kvk/LpTeamLead

### Requirement: REQ-DEMO-033 The team lead's Behandelaar column shows a plain name
The kvk teamleider "Termijnen in gevaar" Behandelaar column MUST set `widgetProps.picture: false`.

#### Scenario: A case held by Iris Brouwer
- GIVEN an open case at risk assigned to iris.brouwer
- WHEN ruud.hofstede opens the start page
- THEN its Behandelaar cell reads "Iris Brouwer" without an initials badge

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadBehandelaarShowsAPlainName (phpunit, the seeded column)

### Requirement: REQ-DEMO-034 The kvk team lead team card marks presence with a coloured dot
The kvk teamleider "Team vandaag" placement MUST set `statusMarker: "dot"`, `statusIcons: false` and `statusTones` with
"Thuis" as info and "away" as muted.

#### Scenario: Presence look
- GIVEN the kvk example set with Sanne Aanwezig, Petra Thuis and Thomas Verlof
- WHEN Ruud opens the team lead start page
- THEN Aanwezig shows a green dot, Thuis a petrol dot without emoji and Verlof a grey dot

### Requirement: REQ-DEMO-035 The kvk team lead's Team vandaag list draws initials rows
The kvk example set's teamleider page SHALL configure "Team vandaag" with `listAvatar: "initials"` and the board's
row variables, so each row is a 32px initials badge, a 14px name at weight 500 over a 12px role, and the presence,
with 9px above and below.

#### Scenario: Seeded placement
- **GIVEN** the kvk example set is installed
- **WHEN** the teamleider page is read
- **THEN** its "Team vandaag" placement has `content.listAvatar` "initials" and `--cn-people-list-row-padding` "9px 0"

### Requirement: REQ-DEMO-036 The team lead's Termijn column reads as a status line
The kvk teamleider "Termijnen in gevaar" Termijn column MUST set `widgetProps.marker: "dot"` and write an upcoming term
as its date with the month written out.

#### Scenario: A term in two days
- GIVEN an open case whose deadline is 3 December and today is 1 December
- WHEN ruud.hofstede opens the start page
- THEN its Termijn cell reads "3 december" in the warning tone, led by a dot

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadTermijnReadsAsAStatusLine (phpunit, the seeded marker, long date label and warning variant); the date arithmetic itself is the list widget's.

### Requirement: REQ-DEMO-037 The kvk team lead's Termijnen in gevaar rows read as on the board

The kvk teamleider "Termijnen in gevaar" list MUST NOT mark unread rows.

#### Scenario: An unread case in Termijnen in gevaar
- GIVEN the kvk example set's teamleider page and a case unread for the team lead
- WHEN the row draws
- THEN no dot precedes the case title and the Onderneming, KVK-nummer and Behandelaar cells are regular weight, as kvk/LpTeamLead

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadDeadlinesDoNotMarkUnreadRows (phpunit, the seeded list).

### Requirement: REQ-DEMO-038 The kvk registratie team strip speaks the board's words
The kvk-boards seed's "Team registratie Utrecht" placement MUST word its presence line "{total} collega's, {present}
aanwezig" and MUST show "Ruud Hofstede is teamleider · " before the link "weekstart om 09:30 in kamer 3.08".

#### Scenario: Sanne opens her start page
- GIVEN the kvk-boards seed is loaded and 9 of 11 colleagues are present
- WHEN sanne.verhoeven opens her start page
- THEN the team strip reads "11 collega's, 9 aanwezig" and "Ruud Hofstede is teamleider · weekstart om 09:30 in kamer 3.08"

### Requirement: REQ-DEMO-039 Team vandaag lists team registratie in the board's order

The kvk-boards seed SHALL configure Team vandaag to show Sanne Verhoeven, Yusuf Demir, Iris Brouwer, Petra Kwakman,
Lotte de Graaf, Noor El Idrissi and Thomas Akkerman, in that order, each with their organisation line and status.

#### Scenario: Seven in order
- **GIVEN** the kvk-boards seed
- **THEN** Team vandaag's `order` names those seven uids in that order and its `limit` is seven
- **AND** its `showFields` are organisation and status

### Requirement: The kvk team lead's header counts the late among this week's deadlines

The kvk demo seed's team lead header SHALL count, as "deadlines this week", every open case due up to today + 7
including those already past, and SHALL name the late ones as part of them ("{n} daarvan zijn al over tijd").

#### Scenario: Two of six deadlines are late
- GIVEN the kvk seed and the kvk example set, with six open cases due up to today + 7, two of them before today
- WHEN Ruud Hofstede opens his team page
- THEN the header says "6 termijnen lopen deze week af, 2 daarvan zijn al over tijd"

@e2e exclude covered by DemoSeedServiceTest::testTheKvkTeamSummaryCountsTheLateAmongThisWeeksDeadlines (phpunit: the seeded header counts every case due up to today + 7, including the late ones, and names the late ones with "{n} daarvan is / zijn"; the rendered sentence needs a running stack)

### Requirement: The KvK team lead page shows the board's copy
The kvk example set's teamleider page SHALL show the figure notes, header note and footnote of board kvk/LpTeamLead.

#### Scenario: Figure notes
- GIVEN the kvk example set is installed
- WHEN ruud.hofstede opens the team lead start page
- THEN the figures read "+3 sinds vrijdag", "norm 5, vorige maand 3,9", "2 al over tijd", "klok staat stil" and "3 inschrijvingen" under their numbers

@e2e exclude covered by DemoSeedServiceTest::testTheKvkTeamLeadFiguresCarryTheBoardsNotes (phpunit)

#### Scenario: Doorlooptijd notes
- GIVEN the same page
- THEN Doorlooptijd per zaaktype shows "werkdagen, afgesloten in november" beside its title and the board's footnote below

### Requirement: The kvk registratie team strip draws the board's nine badges

The kvk-boards seed SHALL configure "Team registratie Utrecht" to draw 38px initials badges for Sanne Verhoeven,
Yusuf Demir, Iris Brouwer, Marco Hendriks, Petra Kwakman, Thomas Akkerman, Noor El Idrissi, Lotte de Graaf and Ruud
Hofstede, in that order.

#### Scenario: Nine badges in order at 38px
- **GIVEN** the kvk-boards seed
- **THEN** the team strip's `order` names those nine uids in that order and its `limit` is nine
- **AND** its `--cn-people-avatars-size` is 38px

### Requirement: The kvk registratie balie figure counts the viewer's own appointments
The kvk-boards seed's `registratie` title widget MUST count only today's balie appointments assigned to the viewer,
in the "afspraak balie" figure and in the summary count `appointments`; the team page keeps counting the office.

#### Scenario: Sanne has one of the office's nine appointments
@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkBalieFigureCountsTheReadersOwnAppointmentsAndTheTeamPageAll and ::testTheKvkRegistratieBandCountsTheBalieAppointmentsFirst (phpunit, the figure filters on `@me`, the sentence starts "Je hebt vandaag", the team page figure has no assignee filter); the counted numbers need a stack with the booked appointments
- GIVEN the kvk example set books nine balie appointments today, one assigned to sanne.verhoeven
- WHEN sanne.verhoeven opens her start page
- THEN the second figure reads "1 afspraak balie"
- AND the sentence starts "Je hebt vandaag 1 afspraak aan de balie,"
- AND the team page still reads "9 afspraken balie vandaag"

### Requirement: The kvk Dashboard's sentence counts the reader's desk appointments today

The kvk demo seed's Dashboard header SHALL say how many cases are on the reader's name, how many desk appointments the
reader has today, and how many of the reader's deadlines fall this week.

#### Scenario: Sanne has one desk appointment
- GIVEN the kvk seed and example sets, with one confirmed desk appointment for Sanne Verhoeven today at 11:00
- WHEN Sanne opens the Dashboard
- THEN its sentence reads "Vandaag staan er 7 zaken op jouw naam, 1 afspraak aan de balie en 2 termijnen lopen deze week af."

### Requirement: The kvk Dashboard writes mail and file rows as the board
The kvk-boards seed SHALL give the KCC Dashboard's Mail placement `itemTitle` `["{title}: {subtitle}", "{title}"]` and
`itemMeta` `"{since|relative:time-today}"`, and its Recente bestanden placement `itemMeta` `"{since|ago}"`.

#### Scenario: Mail on one line
- **GIVEN** the kvk-boards seed
- **THEN** the Mail placement's title template reads "{title}: {subtitle}" and its meta template the sent time

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkMailIsOneLine (phpunit, the seeded placement)

### Requirement: The kvk registratie Werkinstructies descriptions use a normal line height
The kvk-boards seed SHALL set the registratie "Werkinstructies" placement's
`--cn-links-widget-text-card-description-line-height` to `normal`.

#### Scenario: Compact descriptions
- **GIVEN** the kvk-boards seed
- **THEN** the Werkinstructies placement's description line-height variable reads `normal`

### Requirement: The kvk registratie "Snel naar" heading uses the kvk petrol token
The kvk-boards seed SHALL set the "Snel naar" section heading's `--cn-widget-section-heading-color` to
`var(--kvk-basis-color-accent-1-color-default, var(--color-primary-element))`.

#### Scenario: Petrol heading
- **GIVEN** the kvk-boards seed
- **THEN** the "Snel naar" heading's colour variable reads the kvk accent-1 token first

### Requirement: The kvk team lead figure shows the processing time to one decimal

The kvk board seed's figure "werkdagen doorlooptijd" SHALL read `summary.avgDaysDecimal` of Dossiq's processing-time
metrics.

#### Scenario: the team lead page
@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadFigureShowsProcessingTimeToOneDecimal (phpunit: the seeded figure reads dossiq's lead time to one decimal; the value 3,4 is dossiq's metric over the example set)
- GIVEN the kvk demo with its example set installed
- WHEN Ruud opens the team lead page
- THEN the figure "werkdagen doorlooptijd" reads 3,4

### Requirement: The kvk Dashboard's Mijn werk title takes the spare width
The kvk-boards seed SHALL give the KCC Dashboard's Mijn werk placement `fitWidth: true`.

#### Scenario: Title beside the pill
- **GIVEN** the kvk-boards seed
- **THEN** the Mijn werk placement's content has `fitWidth` true, so its title column grows and the pill keeps one line

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkMijnWerkTitleFitsAndItsTagsWeigh500 (phpunit, the seeded placement)

### Requirement: The kvk team lead's band figures carry the board's second lines

The kvk-boards seed SHALL give the teamleider band figures the notes "+3 sinds vrijdag", "norm 5, vorige maand 3,9",
"2 al over tijd", "klok staat stil" and "3 inschrijvingen", in that order, each with an English text in
kvk-boards.en.json.

#### Scenario: Notes as on the board
- **GIVEN** the kvk-boards seed
- **THEN** the band figures' notes are those five texts in that order
- **AND** each note is a key of kvk-boards.en.json's strings

@e2e exclude covered by DemoSeedServiceTest::testTheKvkTeamLeadFiguresCarryTheBoardsNotes (phpunit)

### Requirement: The kvk Dashboard marks a case waiting on the company grey
The kvk story's Dashboard "Mijn werk" placement SHALL configure `rowMark.mutedWhen` on `pauseWaitingOn` not empty.

#### Scenario: A paused case
- **GIVEN** a case of the user with `pauseWaitingOn` "initiator" and a deadline within 7 days
- **WHEN** the kvk Dashboard renders Mijn werk
- **THEN** that row draws the muted bar, not the warning bar

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkKccMarksACaseWaitingOnTheCompanyGrey (phpunit, the seeded rowMark)

### Requirement: A demo seed marks the current tour seen for its whole cast
`launchpad:demo:load` SHALL mark the getting-started tour as seen for every user the seed lists and every member of every group the seed declares, except a first-run user, at the newer of the seed's `walkthroughSeenVersion` and `src/manifest.json`'s `walkthrough.version` (the manifest's alone when the seed names none). It SHALL NOT lower a version a user already has.

#### Scenario: A seed written for an older tour
- **GIVEN** the manifest's tour is version 3, the zuiddrecht-boards seed says 2, and marleen.postma is in its group medewerkers without being listed
- **WHEN** the seed is loaded
- **THEN** marleen.postma and every listed user have seen tour 3, and the first-run user has seen none

#### Scenario: A user who saw a newer tour
- **GIVEN** a user who has seen tour 4
- **WHEN** a seed for tour 3 is loaded
- **THEN** the user keeps tour 4
- @e2e exclude {no screen: a stored version above the manifest's shows the same closed tour as an equal one, so a browser cannot tell kept from lowered; asserted by DemoSeedTourSeenTest::testANewerVersionIsNeverLowered}

### Requirement: REQ-DEMO-016 A seed on existing accounts may choose their start dashboard

A seed with `"accounts": "existing"` SHALL write a dashboard's `defaultFor` users' chosen start dashboard, as any seed
does, without creating or changing those accounts. Each `defaultFor` user SHALL be listed under the seed's `users`.

#### Scenario: A registratiemedewerker opens launchpad

- **GIVEN** the example set `kvk` ran and `occ launchpad:demo:load --seed kvk-boards` ran after it
- **WHEN** `sanne.verhoeven` opens `/apps/launchpad/`
- **THEN** she sees the group dashboard of `kvk-registratie` (board kvk/LpStart), not the default template or Vandaag

#### Scenario: A KCC colleague lands on the KCC Dashboard

- **GIVEN** the same install
- **WHEN** `esmee.vos` opens `/apps/launchpad/`
- **THEN** she sees the KCC Dashboard (board kvk/Dashboard) that the seed shares with the group `kvk-kcc`, not the registratie page or the default template

### Requirement: The kvk Dashboard agenda colours appointments by kind
The kvk seed SHALL colour the `kcc` Agenda bars by the event's place: "balie" magenta, "telefonisch" orange, others the
default.

#### Scenario: a counter appointment
@e2e exclude covered by DemoSeedAgendaMarkFactsTest::testACounterAppointmentTakesTheCounterMark (phpunit: the seeded mark rule and colour token; the hex is the kvk house style's token, resolved on the live page)
- GIVEN Sanne has an appointment at "balie 2" today
- WHEN the kvk Dashboard renders
- THEN its Agenda bar is #aa418c

#### Scenario: a call back
@e2e exclude covered by DemoSeedAgendaMarkFactsTest::testACallBackTakesThePhoneMark (phpunit: the seeded mark rule and colour token; the hex is the kvk house style's token, resolved on the live page)
- GIVEN Sanne has an appointment with place "telefonisch"
- THEN its Agenda bar is #f56600

### Requirement: REQ-DEMO-017 The kvk seed's KCC page carries the widgets of its board

The `kcc` dashboard of the seed `kvk-boards` SHALL show, in this order, the reader's open cases, the reader's open
contact questions, the agenda, news, mail and recent files, three to a row.

#### Scenario: A KCC colleague opens launchpad

- **GIVEN** the example set `kvk` ran and `occ launchpad:demo:load --seed kvk-boards` ran after it
- **WHEN** `esmee.vos` opens `/apps/launchpad/`
- **THEN** the first row shows "Mijn werk" (Dossiq cases), "Vragen van het KCC" (Pipelinq tickets) and "Agenda"
- **AND** the second row shows "Nieuws van KVK", "Mail" and "Recente bestanden"

@e2e exclude covered by `tests/Unit/Service/DemoSeedKccPageTest.php::testTheKccPageHasTwoRowsOfThreeCards` (phpunit, the seeded rows and the registers of the first two cards)

### Requirement: REQ-DEMO-020 The kvk seed's KCC page greets on the page ground

The `kcc` dashboard of the seed `kvk-boards` SHALL open with a header widget that greets the reader with today's date
above the greeting, drawn on the page ground without a card or a page title.

#### Scenario: A KCC colleague opens launchpad (kvk seed's KCC page greets on the page ground)

- **GIVEN** the example set `kvk` ran and `occ launchpad:demo:load --seed kvk-boards` ran after it
- **WHEN** `esmee.vos` opens `/apps/launchpad/`
- **THEN** the page opens with today's date and "Goedemorgen, Esmée" (by time of day) as the heading, without a card
- **AND** the row "Mijn werk", "Vragen van het KCC", "Agenda" starts directly under it

@e2e exclude covered by `tests/Unit/Service/DemoSeedKccPageTest.php::testTheKccPageGreetsWithTheDateAndTheCardsStartUnderIt` (phpunit, the seeded header and the row under it); the time-of-day wording of the greeting is the title widget's own behaviour

### Requirement: The kvk Dashboard row bars follow the board
The kvk seed SHALL colour the row bars of the `kcc` dashboard's "Mijn werk" and "Vragen van het KCC" cards through
placement variables only.

#### Scenario: an overdue case on Mijn werk
- GIVEN Sanne has a case whose deadline has passed
- WHEN the kvk Dashboard renders
- THEN its Mijn werk bar is the kvk negative colour (#bc3f38)

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkKccRowBarsFollowTheBoard (phpunit, the seeded row-mark tokens)

#### Scenario: an urgent KCC question
- GIVEN Sanne has a ticket whose SLA deadline has passed
- WHEN the kvk Dashboard renders
- THEN its Vragen van het KCC bar is the kvk warning colour (#f56600)

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkKccRowBarsFollowTheBoard (phpunit, the seeded row-mark tokens)

### Requirement: The kvk KCC page is reachable for the registratie colleague its board shows
The kvk-boards seed's kcc page (board kvk/Dashboard) MUST be a page of esmee.vos shared with group kvk-kcc (add_only) and
with sanne.verhoeven (view_only), and MUST stay the start page of esmee.vos and bas.wolters.

#### Scenario: Sanne opens the KCC page
- GIVEN the kvk-boards seed is loaded
- WHEN sanne.verhoeven opens /apps/launchpad/demo-kcc
- THEN the KCC page renders with her own cases and tickets
- AND her start page is still "Vandaag"

### Requirement: The kvk KCC page lists draw the board's stacked rows
The kvk-boards seed's `kcc` page (board kvk/Dashboard) MUST draw "Mijn werk" and "Vragen van het KCC" with
`rowTitle: "plain"` and one column whose secondary line is the row's meta line, and MUST NOT draw a due column; the
row mark carries the due state.

#### Scenario: a KCC question taken by phone this morning
- GIVEN the kvk-boards seed is loaded and a ticket assigned to sanne.verhoeven came in by phone today at 09:14
- WHEN she opens the KCC page
- THEN its row shows the title in the main text colour without an underline and under it "telefoon · 09:14" followed
  by the handover note, and no deadline column

@e2e exclude covered in part by DemoSeedScenarioFactsTest::testTheKvkKccQuestionRowReadsChannelTimeAndHandoverNote (phpunit, the seeded list): the list draws plain rows with one column whose second line is `{channel} · {occurredAt|soon} · {handoverNote}`, phone reads "telefoon", and no due column is seeded; the colour, the missing underline and the 09:14 rendering are the list widget's

#### Scenario: a case without a deadline
@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkMyWorkRowTemplateDropsAnEmptyDeadlineWithItsSeparator (phpunit: the seeded row template puts the deadline last, behind its separator) and nextcloud-vue's CnDataTableSecondaryEmptyField.spec.js (an empty field drops out of the line with its separator)
- GIVEN a case assigned to sanne.verhoeven has no deadline
- WHEN she opens the KCC page
- THEN its row in "Mijn werk" reads its identifier alone, without a trailing separator

### Requirement: The kvk KCC page lists draw no Add button
The kvk-boards seed's kcc page (board kvk/Dashboard) MUST set `content.allowCreate: false` on Mijn werk and Vragen van
het KCC.

#### Scenario: Sanne opens the KCC page (kvk KCC page lists draw no Add button)
- GIVEN the kvk-boards seed is loaded
- WHEN sanne.verhoeven opens the KCC page
- THEN neither list shows an Add button

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkKccListsDrawNoAddButton (phpunit, the seeded lists)

### Requirement: The kvk KCC page lists draw no column header
The kvk-boards seed's kcc page (board kvk/Dashboard) MUST set `content.hideHeader: true` on its object lists, so the
rows start under the card title as the board draws them; the column names stay available to screen readers.

#### Scenario: a KCC colleague opens the page
- GIVEN the kvk-boards seed is loaded
- WHEN esmee.vos opens her start page
- THEN "Mijn werk" and "Vragen van het KCC" show no visible column header row

### Requirement: The kvk KCC Mail and Recente bestanden cards draw marked rows

The kvk `kcc` page's Mail and Recente bestanden placements SHALL set `content.itemLayout: "marked"` and a mark colour,
so each row is a bar, a title and a meta line without avatars or thumbnails (board kvk/Dashboard).

#### Scenario: Recente bestanden on the KCC page
- **GIVEN** the kvk example set seeded
- **THEN** the Recente bestanden placement has `itemLayout` `marked` and `--cn-nc-widget-item-mark-color` in its cssVars

### Requirement: The kvk KCC page lists the seeded announcements as its news
The kvk-boards seed's kcc page (board kvk/Dashboard) MUST place "Nieuws van KVK" as the `announcements` widget with
`display: "compact"` and a limit equal to the number of seeded announcements, so the card lists them as rows of title
and "category · day".

#### Scenario: Sanne opens the KCC dashboard
- GIVEN the kvk-boards seed is loaded
- WHEN sanne.verhoeven opens the dashboard "Dashboard"
- THEN "Nieuws van KVK" lists three rows: Handelsregister, IT and Facilitair items, newest first
- AND the card does not read "Nog geen nieuws"

### Requirement: The kvk KCC page cards carry no overflow menu
The kvk-boards seed's kcc page (board kvk/Dashboard) MUST set `content.showActions: false` on every card, so a card
header holds only its title, icon and header link, as the board draws it.

#### Scenario: a KCC colleague opens the page (kvk KCC page cards carry no overflow menu)
- GIVEN the kvk-boards seed is loaded
- WHEN esmee.vos opens her start page
- THEN no card shows the overflow (three dots) menu outside edit mode

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkKccCardsCarryNoOverflowMenu (phpunit, the seeded placement)

### Requirement: REQ-DEMO-021 The kvk registratie page keeps its board's column proportions

The `registratie` dashboard of the seed `kvk-boards` SHALL lay out its first row in the proportions 6:5:5 and its news
row in 2:1, on a grid whose column count holds both exactly, and SHALL draw its team strip as a plain card.

#### Scenario: A registratie colleague opens launchpad at 1440px

- **GIVEN** the example set `kvk` ran and `occ launchpad:demo:load --seed kvk-boards` ran after it
- **WHEN** `sanne.verhoeven` opens `/apps/launchpad/` in a 1440px window
- **THEN** "Vandaag eerst" is 1.2 times as wide as "Mijn werkvoorraad" and "Agenda"
- **AND** "Nieuws van KVK" is twice as wide as "Werkinstructies"
- **AND** the "Team registratie Utrecht" card has a 1px top line and 8px corners

@e2e exclude covered by DemoSeedKvkRegistrationPageTest::testTheStartPageColumnsKeepTheBoardsProportions and ::testTheTeamStripHasAHairlineTopAndRoundedCorners (phpunit, the seeded column spans and card style); the rendered pixel widths at 1440px follow from the spans and are not measured.

### Requirement: REQ-DEMO-022 The kvk registratie page shows news and instructions on the page ground

The `registratie` dashboard of the seed `kvk-boards` SHALL show "Nieuws van KVK" as a heading on the page ground over
one card per announcement, and "Werkinstructies" as a heading on the page ground over one link row per instruction,
each with its header link.

#### Scenario: A registratie colleague reads the news
- **GIVEN** the example set `kvk` ran and `occ launchpad:demo:load --seed kvk-boards` ran after it
- **WHEN** `sanne.verhoeven` opens `/apps/launchpad/`
- **THEN** "Nieuws van KVK" heads three news cards side by side, with "Alle berichten" on its right
- **AND** "Werkinstructies" heads four instruction rows, with "Alle instructies" on its right

### Requirement: A demo seed dashboard can switch its conversation off
A demo seed dashboard MAY carry `conversationEnabled` as a boolean; loading the seed MUST store it as the dashboard's
conversation switch (0 or 1). A dashboard without the key MUST keep its stored switch.

#### Scenario: the kvk registratie page shows no discussion
- GIVEN the kvk-boards seed is loaded
- WHEN sanne.verhoeven opens the registratie page
- THEN no discussion section is drawn above the greeting band, as board kvk/LpStart
- AND the KCC page keeps its stored switch

### Requirement: REQ-DEMO-017 The kvk registratie start page shows the sections of its board

The seed `kvk-boards` SHALL give the registratie start page (board kvk/LpStart) the board's shortcut row, news and work
instructions as configuration of existing widgets, and SHALL seed the news as announcements for the group
`kvk-registratie`.

#### Scenario: A registratiemedewerker reads the news

- **GIVEN** the example set `kvk` ran and `occ launchpad:demo:load --seed kvk-boards` ran after it
- **WHEN** `sanne.verhoeven` opens her start page
- **THEN** "Nieuws van KVK" lists "Nieuwe werkinstructie UBO-opgave vanaf 1 december", "Storing Mijn KVK verholpen" and
  "Balie Utrecht op zaterdag 5 december open", newest first

#### Scenario: The shortcut row

- **GIVEN** the same install
- **WHEN** `sanne.verhoeven` opens her start page
- **THEN** "Snel naar" shows eight shortcuts in one row, from "Werkvoorraad" to "Verlof en rooster", each with an icon above its label

### Requirement: The kvk KCC Mijn werk rows name the case type, the company and the action

The kvk `kcc` page's Mijn werk placement SHALL extend each case with its case type, read its title as
"case type, company" and end each row in a badge naming the action (board kvk/Dashboard).

#### Scenario: An inschrijving case on the KCC page
- **GIVEN** the kvk example set seeded and a case of type "Inschrijving eenmanszaak" for "Bakkerij De Gouden Korst"
- **THEN** its Mijn werk row reads "Inschrijving eenmanszaak, Bakkerij De Gouden Korst" with the badge "Inschrijven"

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkKccMijnWerkRowsNameCaseTypeCompanyAndAction (phpunit, the seeded columns)

#### Scenario: An uitschrijving case
- **GIVEN** a case of type `kvk-uitschrijving-onderneming`
- **THEN** its badge reads "Uitschrijven"

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkKccMijnWerkRowsNameCaseTypeCompanyAndAction (phpunit, the seeded badge values)

### Requirement: The kvk registratie Agenda shows start times
The kvk-boards seed's registratie page MUST set the Agenda's `agendaLayout` to `start`, MUST NOT give Vandaag eerst a
second heading in its content, and MUST hide the team strip's overflow menu.

#### Scenario: a meeting at half past nine
- GIVEN the kvk-boards seed is loaded and sanne.verhoeven has a meeting today at 09:30
- WHEN she opens her start page
- THEN the Agenda row starts with "09:30" in the time column, without an end time

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkRegistratieAgendaShowsStartTimes (phpunit, the seeded agenda)

### Requirement: The kvk registratie start page counts the balie appointments of today
The kvk-boards seed's `registratie` title widget (board kvk/LpStart) MUST show the figures "zaken op mijn naam",
"afspraak balie", "termijnen deze week" and "vragen van het KCC" in that order, the balie figure counting today's
Pipelinq appointment bookings, and its summary MUST name the balie appointments first.

#### Scenario: Sanne opens her start page (kvk registratie start page counts the balie appointments of)
@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkRegistratieBandCountsTheBalieAppointmentsFirst and ::testTheKvkBalieFigureCountsTheReadersOwnAppointmentsAndTheTeamPageAll (phpunit, the figure order, the balie figure's own-appointment filter and the sentence start); the number one needs the booked appointment on a stack
- GIVEN the kvk-boards seed is loaded and one balie appointment is booked today
- WHEN sanne.verhoeven opens her start page
- THEN the second figure reads "1 afspraak balie"
- AND the sentence starts "Je hebt vandaag 1 afspraak aan de balie,"

### Requirement: The kvk registratie greeting sits at the board's inset
The kvk-boards seed's `registratie` title placement (board kvk/LpStart) MUST set `content.inlineInset` to 16.

#### Scenario: Sanne opens her start page (kvk registratie greeting sits at the board's inset)
@e2e exclude covered by DemoSeedServiceTest::testTheKvkRegistratieWorkQueueRowsCarryAMark (phpunit, which among its other checks asserts the registratie title's `inlineInset` of 16); the 16px on screen needs a stack
- GIVEN the kvk-boards seed is loaded
- WHEN sanne.verhoeven opens her start page
- THEN the greeting and the figures under it start 16px inside the band, as on the board

### Requirement: The kvk registratie start page sits on the KVK grey ground
The kvk-boards seed's `registratie` dashboard (board kvk/LpStart) MUST set `themeBackgroundColor` to `#efefef`.

#### Scenario: Sanne opens her start page (kvk registratie start page sits on the KVK grey)
- GIVEN the kvk-boards seed is loaded
- WHEN sanne.verhoeven opens her start page
- THEN the page below the band is KVK grey (rgb 239), as on the KCC dashboard

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkRegistratiePageSitsOnKvkGrey (phpunit, the seeded page)

### Requirement: The kvk registratie work queue rows carry a due mark
The kvk-boards seed's registratie page (board kvk/LpStart) MUST set `content.rowMark` on "Mijn werkvoorraad" to
`deadline` with its due column's variant rules, and MUST hide the column header and the overflow menu.

#### Scenario: an overdue case
- GIVEN the kvk-boards seed is loaded and a case assigned to sanne.verhoeven is past its deadline
- WHEN she opens her start page
- THEN its row in "Mijn werkvoorraad" starts with a bar in the error colour and the list shows no column header

@e2e exclude covered by DemoSeedServiceTest::testTheKvkRegistratieWorkQueueRowsCarryAMark (phpunit)

### Requirement: The kvk registratie work list draws the board's plain rows
The kvk-boards seed's `registratie` page (board kvk/LpStart) MUST draw "Mijn werkvoorraad" with `rowTitle: "plain"`,
one column whose secondary line is the row's meta line, at most four rows, no pager and no create button.

#### Scenario: Sanne opens her start page (kvk registratie work list draws the board's plain rows)
- GIVEN the kvk-boards seed is loaded and sanne.verhoeven has open cases with a deadline
- WHEN she opens her start page
- THEN "Mijn werkvoorraad" shows at most four rows, each with a dark title and under it "<identifier> · termijn <date>"
- AND the list shows no due column, no pager and no "Toevoegen" button

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkWorkListDrawsPlainRows (phpunit, the seeded placement)

### Requirement: The team lead's agenda is a ruled list

The kvk-boards seed SHALL set `agendaLayout: list` and `colorByCalendar: false` on the Agenda card of the teamleider
dashboard, as board kvk/LpTeamLead draws it.

#### Scenario: The team lead views today's agenda

- **GIVEN** the kvk-boards seed is loaded and ruud.hofstede has two events today
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** the Agenda card shows each event as a time, a title and a second line, with a rule between the rows
- **AND** no day header and no coloured chip background show

### Requirement: The team lead's agenda uses the start page agenda rows

The kvk-boards seed SHALL give the teamleider "Agenda" card `agendaLayout: 'start'` and a 14px `--cn-widget-header-gap`.

#### Scenario: The team lead views Mijn team in the kvk set

- **GIVEN** the kvk-boards seed is loaded and the kvk token set is active
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** the Agenda card draws its rows like the registratie start page's Agenda
- **AND** its first row starts about 25px under the title

### Requirement: The team lead's greeting band wraps its figures under the text

The kvk-boards seed SHALL configure the teamleider title widget with `figuresWrap: true` and gridHeight 4, and caption
the lead-time figure "werkdagen doorlooptijd".

#### Scenario: The team lead views Mijn team in the kvk set (team lead's greeting band wraps its figures under the)
@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadBandWrapsItsFigures and ::testTheKvkTeamLeadFigureShowsProcessingTimeToOneDecimal (phpunit, the seed's `figuresWrap`, gridHeight 4 and the "werkdagen doorlooptijd" caption); the wrapped row on screen needs a stack

- **GIVEN** the kvk-boards seed is loaded and the kvk token set is active
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** the band shows the greeting text with the figure cards on a row under it
- **AND** the lead-time figure is captioned "werkdagen doorlooptijd"
- **AND** the registratie and KCC pages are unchanged

### Requirement: REQ-DEMO-016 The kvk team lead start page follows board LpTeamLead

The seed `kvk-boards` SHALL give the team lead's start page the rows of board kvk/LpTeamLead: greeting, a row of
figures, the two bar lists side by side, "Termijnen in gevaar" across the full width, and "Team vandaag", "Agenda" and
"Nieuws van KVK" side by side in the last row. It SHALL do so as seed data only, leaving the shipped `teamleider`
template and every other seed unchanged.

#### Scenario: Ruud opens his start page

- **GIVEN** the example set `kvk` and the seed `kvk-boards` are installed
- **WHEN** `ruud.hofstede` opens Launchpad
- **THEN** "Termijnen in gevaar" spans the full width with the column "Onderneming" and the link "Open in Dossiq"
- **AND** "Team vandaag", "Agenda" and "Nieuws van KVK" share the last row, a third each

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadPageFollowsTheBoardsLayout (phpunit, the seeded layout)

#### Scenario: Other stories keep their pages

- **GIVEN** the seed `zuiddrecht-boards`
- **WHEN** it is loaded after this change
- **THEN** its dashboards are the same as before

### Requirement: The team lead cards carry the board's per-card line, corners and title size

The kvk-boards seed SHALL give the teamleider dashboard's placements the per-card style of board kvk/LpTeamLead
through `styleConfig.cssVars`: a negative (red) top line on "Termijnen in gevaar"; a 1px border-colour top line,
8px corners and an 18px title on "Team vandaag" and "Agenda"; an 18px title on "Nieuws van KVK".

#### Scenario: The team lead opens Mijn team under the kvk set

- **GIVEN** the kvk-boards seed is loaded and the kvk token set is active
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** "Termijnen in gevaar" has a red top line
- **AND** "Team vandaag" and "Agenda" have a hairline top, 8px corners and an 18px title
- **AND** "Werkvoorraad per medewerker" keeps the 4px orange line

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadCardsCarryTheBoardsLineCornersAndTitleSize (phpunit, the seeded cssVars: the red line colour, the hairline, 8px corners and 18px titles, and no accent or corner property on Werkvoorraad, which leaves its own line alone); the drawn line needs a stack

#### Scenario: Another set ignores the properties

- **GIVEN** the zuiddrecht token set is active
- **WHEN** the same dashboard renders
- **THEN** its cards look as they did before, since no zuiddrecht rule reads `--cn-widget-accent-*`

@e2e exclude covered by DemoSeedScenarioFactsTest::testNoZuiddrechtSeedReadsTheWidgetAccentProperties (phpunit, the seeds carry no `--cn-widget-accent-*`).

### Requirement: The team lead's cards open their body at the board's distance under the title

The kvk-boards seed SHALL set `--cn-widget-header-gap` on the teamleider cards: 19px on "Werkvoorraad per medewerker"
and "Doorlooptijd per zaaktype", 12px on "Termijnen in gevaar", 9px on "Team vandaag" (its title row carries the
presence count).

#### Scenario: The team lead views Mijn team in the kvk set (team lead's cards open their body at the board's)
@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadCardsOpenAtTheBoardsDistance (phpunit, the seeded `--cn-widget-header-gap` of 19px, 12px and 9px on the four cards); the rendered distance in pixels needs a stack

- **GIVEN** the kvk-boards seed is loaded and the kvk token set is active
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** the first person row of "Team vandaag" starts about 22px under its title row
- **AND** cards on other pages keep the 8px header gap

### Requirement: REQ-DEMO-019 The kvk team lead start page opens with a greeting band with figures

The seed `kvk-boards` SHALL open the team lead start page (board kvk/LpTeamLead) with one header widget that greets the user, shows the date above the greeting and carries the team's figures at the right of the same band.

#### Scenario: Ruud's greeting band
- **GIVEN** the example set `kvk` ran and `occ launchpad:demo:load --seed kvk-boards` ran after it
- **WHEN** `ruud.hofstede` opens his start page
- **THEN** the first widget greets him by name under the date line, with tiles for "open zaken", "dagen doorlooptijd", "termijnen deze week" and "over tijd" beside the greeting
- **AND** no separate row of stat widgets follows it

#### Scenario: A figure caption in English (kvk team lead start page opens with a greeting)
- **GIVEN** the same install loaded without `--lang`
- **WHEN** an English reader opens the page
- **THEN** the figure captions read in English

@e2e exclude covered by DemoSeedScenarioFactsTest::testEveryKvkFigureCaptionHasAnEnglishString (phpunit, the English seed strings)

### Requirement: The kvk lead time per case type counts the cases closed in the past month
The kvk team lead's "Doorlooptijd per zaaktype" widget MUST read dossiq's metrics with `breakdownClosedWithin=1m`.

#### Scenario: a case closed long ago does not set a bar
@e2e exclude covered by DemoSeedServiceTest::testTheKvkLeadTimeCountsTheCasesClosedInThePastMonth (phpunit: the widget asks dossiq for `breakdownClosedWithin=1m`; which cases fall inside that month is dossiq's own metric)
- GIVEN the kvk example set, where HR-2025-0211 closed 516 days ago after 182 days
- WHEN ruud.hofstede opens Mijn team
- THEN "Doorlooptijd per zaaktype" has no bar for Deponering jaarrekening

### Requirement: The team lead's news stands on the page ground as article cards

The kvk-boards seed SHALL place "Nieuws van KVK" on the teamleider dashboard as the announcements widget on the page
ground, showing two announcements as stacked cards with an 18px heading and an "Alle berichten" link.

#### Scenario: The team lead reads the news

- **GIVEN** the kvk-boards seed is loaded
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** "Nieuws van KVK" has no card frame of its own
- **AND** shows two announcement cards stacked under its heading

### Requirement: The team lead's deadlines list is read-only

The kvk-boards seed SHALL set `allowCreate: false` on the teamleider "Termijnen in gevaar" object-list placement.

#### Scenario: The team lead views Mijn team in the kvk set (team lead's deadlines list is read-only)

- **GIVEN** the kvk-boards seed is loaded
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** "Termijnen in gevaar" shows its rows and the "Open in Dossiq" link
- **AND** no "Toevoegen" button is drawn under the table

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadDeadlinesAreReadOnly (phpunit, the seeded placement)

### Requirement: The team lead's cards carry no overflow menu

The kvk-boards seed SHALL set `showActions: false` on every card of the teamleider dashboard, so no card draws the
widget overflow menu outside edit mode, as board kvk/LpTeamLead draws them.

#### Scenario: The team lead views Mijn team

- **GIVEN** the kvk-boards seed is loaded
- **WHEN** ruud.hofstede opens "Mijn team" outside edit mode
- **THEN** no card shows the "…" menu
- **AND** each card title sits at the top padding of its card

### Requirement: The team lead's page opens with the greeting band of its board

The kvk-boards seed SHALL open the teamleider dashboard with the title widget: the date, the greeting as the heading,
a sentence counting the team's open cases, the deadlines of this week and the overdue cases, and the four figures.
Card links on that dashboard SHALL sit in the card header.

#### Scenario: The team lead opens Mijn team

- **GIVEN** the kvk-boards seed is loaded
- **WHEN** ruud.hofstede opens "Mijn team" in the morning
- **THEN** the page opens with "Goedemorgen, Ruud" as its heading and a sentence starting "Het team heeft"
- **AND** "Werkvoorraad per medewerker" shows "Herverdelen in Dossiq" in its header

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadPageOpensOnTheGreetingBand (phpunit, the seeded band and header link)

### Requirement: The kvk registratie Werkinstructies are compact cards with dark titles
The kvk-boards seed's registratie "Werkinstructies" placement MUST set the text-card line height to `normal` and the
label colour to the main text colour.

#### Scenario: Sanne opens her start page (kvk registratie Werkinstructies are compact cards with dark titles)
- GIVEN the kvk-boards seed is loaded
- WHEN sanne.verhoeven opens her start page
- THEN all four Werkinstructies cards show in full, with dark titles

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkWerkinstructiesAreCompactWithDarkTitles (phpunit, the seeded placement)

### Requirement: kvk KCC second-row cards open their body at the board's distance
The kvk `kcc` page's Nieuws van KVK, Mail and Recente bestanden placements MUST set `--cn-widget-header-gap` to 9px,
11px and 11px, so their first marked row sits 30.8px under the card title as on board kvk/Dashboard.

#### Scenario: seeded kcc page
- GIVEN the kvk demo seed is installed
- WHEN the kcc page's placements 5 to 7 are read
- THEN their styleConfig.cssVars `--cn-widget-header-gap` are 9px, 11px and 11px

@e2e exclude covered by DemoSeedServiceTest::testTheKvkKccPageFollowsItsBoard (phpunit)

### Requirement: A demo seed dashboard can set its background colour
A demo seed dashboard MAY carry `themeBackgroundColor` as a `#rrggbb` (or `#rgb`) colour; loading the seed MUST store it
as the dashboard's look background. A dashboard without the key MUST keep its stored background.

#### Scenario: the kvk KCC page draws its grey ground
- GIVEN the kvk-boards seed is loaded
- WHEN sanne.verhoeven opens the KCC page
- THEN the page region is #efefef, as board kvk/Dashboard
- AND the "Vandaag" page follows the theme

### Requirement: The kvk KCC page list rows carry a due mark
The kvk-boards seed's kcc page (board kvk/Dashboard) MUST set `content.rowMark` on its object lists to the date field
their due column reads, with that column's variant rules.

#### Scenario: an overdue KCC question
- GIVEN the kvk-boards seed is loaded and a ticket assigned to esmee.vos is past its callback time
- WHEN she opens her start page
- THEN its row in "Vragen van het KCC" starts with a bar in the error colour

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkKccListRowsCarryADueMark (phpunit, the seeded rowMark)

### Requirement: REQ-DEMO-024 The La Frankendesk Today page opens on a greeting band with figures

The seed `frankendesk-boards` SHALL open dashboard `today` with one full-width `title` placement: the
greeting as the heading, the date line, a summary with live counts and figures for the cases in the
user's name and the deadlines this week, as board frankendesk-LpToday draws it.

#### Scenario: Inês opens her Today page
@e2e exclude covered by DemoSeedScenarioFactsTest::testTheFrankendeskTodayOpensOnAGreetingBandWithFigures (phpunit, the first placement is one full-width title widget with greeting, date and two figures and every other widget sits below it); the page as rendered needs a stack

- **GIVEN** `occ launchpad:demo:load --seed=frankendesk-boards` ran
- **WHEN** `ines` opens `/apps/launchpad/`
- **THEN** the first row is one full-width title widget with the greeting, the date and two figures
- **AND** no weather or clock widget sits beside it

#### Scenario: The figures sit under the sentence
@e2e exclude covered by DemoSeedIntegrityTest::testFrankendeskTodayBandFollowsTheBoard (phpunit, the seeded `figuresBelow`, 158px figure width, hidden controls and the band's inset and offset); the pixel position at 1440px needs a stack

- **GIVEN** the same seed
- **WHEN** `ines` opens `/apps/launchpad/` at 1440px
- **THEN** the figure tiles sit under the summary sentence, each 158px wide, and the band shows no More button
- **AND** the greeting starts at the board's left edge and height (x 112, y about 124)

### Requirement: REQ-DEMO-023 The zuiddrecht role users start on their role pages

The seed `zuiddrecht-boards` SHALL make each role dashboard the chosen start dashboard of the user its board is drawn
for: Team Vergunningen for `marieke`, Management information for `hanneke`, the Zuiddrecht intranet for `communicatie`.

#### Scenario: The team lead opens launchpad

- **GIVEN** `occ launchpad:demo:load` ran with the seed `zuiddrecht-boards`
- **WHEN** `marieke` opens `/apps/launchpad/`
- **THEN** she sees Team Vergunningen (board LpDepartment), not the organisation's Vandaag page

#### Scenario: The director and the communications team open launchpad

- **GIVEN** the same install
- **WHEN** `hanneke` opens `/apps/launchpad/`
- **THEN** she sees Management information (board LpManagement)
- **AND WHEN** `communicatie` opens `/apps/launchpad/`
- **THEN** they see the Zuiddrecht intranet (board LpIntranet)

### Requirement: REQ-DEMO-040 A demo seed filters only on tokens the page resolves

Every `@`-token in a shipped demo seed's widget filters SHALL be one
nextcloud-vue's filter-token resolver knows (`@me`, `@myGroups`, `@myTeam`,
`@now`, `@today`, `@today±Nd`, the period starts and ends, `@currentFiscalYear`,
`@objectId`, and the `@range.`, `@object.`, `@workspace.`, `@config.`,
`@context.` and `@resolved.` paths), so no tile filters on a literal token
string.

#### Scenario: The Zuiddrecht deadlines tile

- **GIVEN** pieter has open dossiq cases with a deadline in the next seven days
- **WHEN** he opens his "Today" board
- **THEN** the "due this week" tile counts those cases

### Requirement: The ministry team lead's header holds its figures below the summary

The voorbeeldzaken-boards seed SHALL give the team lead's title widget the rows its board draws: the date line,
the greeting, the summary sentence and the figure tiles below the summary, inside the widget's cell. A figure
value or chart fill coloured by a token set SHALL fall back to a Nextcloud colour meant for text or elements,
never to the light error background.

#### Scenario: Hans opens Mijn team with live counts

- **GIVEN** the voorbeeldzaken-boards seed and the voorbeeldzaken example set are loaded
- **WHEN** hans.koster opens "Mijn team"
- **THEN** the date line, the greeting, the summary sentence and the figure tiles sit inside the title widget's cell
- **AND** the figure tiles sit below the summary sentence

@e2e exclude covered by DemoSeedVoorbeeldzakenTeamLeadTest::testTheTitleHoldsItsFiguresBelowTheSummary and ::testTheSummaryAndFiguresCountLive (phpunit, the seeded title widget); that the live counts draw with a real register is not proven here.

#### Scenario: No token set is applied
@e2e exclude covered by DemoSeedVoorbeeldzakenTeamLeadTest::testTheAtRiskFigureFallsBackToTheErrorTextColour (phpunit, the at-risk figure's colour chain ends on Nextcloud's error text colour for Wouter and Hans); how the colour renders on the tile needs a stack

- **GIVEN** the rijkshuisstijl token set is not applied
- **WHEN** a user opens Wouter's Vandaag or Hans's Mijn team
- **THEN** the "at risk" figure values are drawn in Nextcloud's error text colour, readable on the white tile

### Requirement: The zuiddrecht seed's maintenance notice is for the intranet's readers
The zuiddrecht seed's maintenance notice ("Case system maintenance on Saturday, 08:00 to 12:00") MUST target the
`communicatie` group only, so it shows above the intranet that group runs (board LpIntranet1440) and not above the
Today, start, department or management pages, whose boards draw no notice.

#### Scenario: Pieter opens Today after loading the demo
@e2e exclude Unit: phpunit tests/Unit/Service/DemoSeedIntegrityTest.php (the notice targets communicatie)
- GIVEN an administrator ran `occ launchpad:demo:load`
- WHEN Pieter (vergunningen, medewerkers, bedrijfsvoering) opens Today
- THEN no maintenance notice shows above the page
- AND Team Communicatie still sees it above the intranet

### Requirement: The stored demo texts can name another organisation
`occ launchpad:demo:rename <from> <to>` MUST replace every case-sensitive occurrence of `<from>` with `<to>` in the
stored dashboard names and descriptions, dashboard translations, widget titles, tile titles, widget text
translations and contents, and announcement titles, texts and text translations. It MUST NOT change identifiers,
links, users or groups. It MUST refuse an empty name, a name over 64 characters, two equal names, and a name with
quotes, backslashes or angle brackets, and then change nothing.

#### Scenario: A demo in another organisation's house style
@e2e exclude Unit: phpunit tests/Unit/Service/DemoSeedRenameTest.php (replaces the name in every text column and nowhere else)
- GIVEN a loaded demo whose intranet menu reads "Work at Zuiddrecht"
- WHEN an administrator runs `occ launchpad:demo:rename Zuiddrecht Baarn`
- THEN the menu reads "Work at Baarn" and the command reports the rows it changed per column

#### Scenario: A name that would break a stored text
@e2e exclude Unit: phpunit tests/Unit/Service/DemoSeedRenameTest.php (refuses a name that would break a stored text)
- GIVEN a loaded demo
- WHEN the command is given `Ba"arn` as the new name
- THEN it fails with a message and no text changes

### Requirement: a seed file can carry its change date as an offset

The demo seed's `files` entry MAY carry `modified`, a map from file name to a time relative to now as PHP strtotime reads it. Each seed run MUST set the change time of every named file that has a readable entry, new or existing, and MUST leave the others alone.

#### Scenario: the Team files of the department dashboard
- GIVEN `modified: { "Besluit kapvergunning Molenweg 4.docx": "today 10:12", "Planning Havenpark Q4.xlsx": "-10 days 09:20" }`
- WHEN the seed runs on 5 October 2026
- THEN the first file changed on 5 October at 10:12 and the last on 25 September at 09:20

#### Scenario: no entry
@e2e exclude covered by tests/Unit/Service/DemoSeedFilesTest.php::testModifiedEntriesDateTheFiles (phpunit): Agenda.md, without a `modified` entry, is never touched while Plan.md and Notulen.md are dated
- GIVEN a file without a `modified` entry
- THEN its change time is not touched

### Requirement: A demo seed can place the brand tiles
A tile of a seed's tile catalogue with `brand` set to `Conduction`, `Sendent` or `Nextcloud` MUST be placed as that
brand's tile of the default widget bundle: the brand's white logo on the brand's own colour, white text, linking to
the tile's `url`, icon only when the entry says `iconOnly`. Such a tile MUST NOT be added to the app catalogue. A tile
with an unknown brand MUST be placed as an ordinary launcher tile.

#### Scenario: The start page's brand tiles from a seed
@e2e exclude Unit: phpunit tests/Unit/Service/DemoSeedWidgetsTest.php (brand tile is the bundle's brand tile)
- GIVEN a seed tile `nextcloud` with `brand: Nextcloud` and `url: https://nextcloud.com`
- WHEN a dashboard entry places it two columns wide with `iconOnly`
- THEN the placement is a tile with the Nextcloud logo on #0082C9, icon only, linking to https://nextcloud.com

### Requirement: The zuiddrecht seed's Today follows board LpToday
The zuiddrecht seed's "Today" dashboard MUST open with the title across the grid, then one row of three rows high with
the welcome banner (four columns), the Conduction, Sendent and Nextcloud tiles (two columns each, icon only) and the
weather (two columns). It MUST NOT place counter cards in the title row or an apps bar at the foot of the page.

#### Scenario: Loading the demo
@e2e exclude Unit: phpunit tests/Unit/Service/DemoSeedBoardWidgetsTest.php (the start page holds the whole working day)
- GIVEN an instance without demo data
- WHEN an administrator runs `occ launchpad:demo:load`
- THEN Pieter's "Today" shows the banner, the three brand tiles and the weather in its first row and no "My apps" heading

#### Scenario: The title row draws the house style's emblem and Sendent wears the work-text colour
@e2e exclude Unit: vitest TitleWidget.emblem.spec.js, phpunit TitlePlacementServiceTest (ground greeting keeps its emblem), DemoSeedWidgetsTest (brand tile wears the seed's colour token)
- GIVEN the zuiddrecht seed's Today, whose ground header sets `emblem: true`, and its Sendent tile with `colour: work-text`
- WHEN Pieter opens it in a house style that defines an emblem
- THEN the title row shows that emblem 52px high before "Vandaag", at its own width, and the Sendent tile sits on --sc-work-text

### Requirement: A seed user can carry profile fields
A seed user MAY carry `profile` with `role`, `organisation` and `headline`, each a text or a map of texts by
language. `demo:load` MUST write each given field to the user's Nextcloud profile, in the run's language when the map
has it, else in English, else the map's first text, and MUST keep the field's visibility. A user without `profile`
MUST keep their profile unchanged.

#### Scenario: A new colleague shows role and team
- GIVEN the zuiddrecht seed gives Yasmina `profile.role` "Permits adviser" and `profile.organisation` "Permits team"
- WHEN `occ launchpad:demo:load` runs without `--lang`
- THEN Yasmina's profile role is "Permits adviser" and her organisation "Permits team"
- AND the New colleagues card lists her with that role and team

#### Scenario: A Dutch run takes the Dutch text
- GIVEN a profile role `{"en": "Permits adviser", "nl": "Adviseur vergunningen"}`
- WHEN `occ launchpad:demo:load --lang=nl` runs
- THEN the profile role is "Adviseur vergunningen"

#### Scenario: A re-run writes nothing new
@e2e exclude covered by tests/Unit/Service/DemoSeedAccountsTest.php::testAUsersProfileFieldsAreWrittenToTheAccount (phpunit): the second ensureUsers() with the same seed and language leaves updateAccount at one call
- GIVEN the profile already holds the seeded values
- WHEN the seed loads again
- THEN the account is not updated

### Requirement: A seed dashboard can carry its own CSS
A seed dashboard MAY set `customCss`. Loading the seed MUST store it cleaned and scoped to that dashboard's region
exactly as the look editor stores it (REQ-THM-003), MUST store nothing when nothing survives the cleaning, and MUST
leave the stored CSS alone when the key is absent.

#### Scenario: The CSS is scoped to the dashboard
- GIVEN a seed dashboard with uuid U and `customCss` `.grid-stack { max-width: 1216px; margin-inline: auto; }`
- WHEN the seed is loaded
- THEN the dashboard's stored CSS is that rule under `.launchpad-dashboard[data-dashboard-uuid="U"]`

#### Scenario: A dashboard without the key keeps none
- GIVEN a seed dashboard without `customCss`
- WHEN the seed is loaded for the first time
- THEN its stored CSS is empty

### Requirement: The zuiddrecht seed has a Start dashboard for board LpStart
The zuiddrecht seed MUST give Pieter a dashboard "Start" (not his default) laid out as board LpStart in a centred
1216 px grid: the title with greeting and date, Today first in one column, the section "My work", Calendar today beside
Continue where you were, From the organisation and the section "All apps" with the app links.

#### Scenario: Pieter opens the Start dashboard
- GIVEN the zuiddrecht seed is loaded
- WHEN Pieter opens `/apps/launchpad/dashboards/8a3e5c10-1f2b-4c3d-9e4f-00000000000a`
- THEN the Start dashboard is shown in a 1216 px column, and `/apps/launchpad/` still opens Today

### Requirement: A demo seed can delegate the announcements setting
A seed MAY carry `delegations` with `announcements`, a list of group ids. `demo:load` MUST delegate Launchpad's
announcements setting to each listed group that exists and does not hold it yet, through Nextcloud's admin
delegation (as an administrator would in Administration privileges), so that group's members see the managers'
confirmed count and Manage on an announcement card. A re-run MUST NOT add a delegation twice. No endpoint is widened.
The zuiddrecht seed delegates it to group `communicatie`, as board LpIntranet draws the communications persona.

#### Scenario: The communications persona manages announcements on the intranet
@e2e exclude Unit: phpunit tests/Unit/Service/AnnouncementDelegationTest.php, DemoSeedPublishingTest, DemoSeedIntegrityTest
- GIVEN the zuiddrecht seed is loaded
- WHEN user communicatie opens the Zuiddrecht intranet
- THEN the Woo announcement card shows "N of M colleagues confirmed" and Manage, and `/settings/admin/launchpad` opens
- AND user pieter, who is not delegated, still gets 403 on the receipt counts

### Requirement: REQ-DEMO-043 An example set loads a demo seed through the seed hook

LaunchPad SHALL load a demo seed through one route, `DemoSeedHook`, which `occ launchpad:demo:load` and an OpenRegister example set both call. `apply(seed, options)` SHALL load the seed, give `options.password` to the users the seed creates (existing users keep theirs, unless `options.followPassword` is true: then every existing user the seed names whose password differs gets it too), write the LaunchPad preferences in `options.preferences`, mark the setup done, and return the UUIDs of the boards it created, or nothing when it created none. `revert(seed, record)` SHALL delete those boards with their children and placements and SHALL skip a board that is already gone.

#### Scenario: the Zuiddrecht set brings the boards

- **GIVEN** OpenRegister and LaunchPad are enabled and LaunchPad's `zuiddrecht` fragment names the seed hook with seed `zuiddrecht-boards`
- **WHEN** an administrator installs example set `zuiddrecht` with a run password
- **THEN** pieter's start page shows the Zuiddrecht boards, hanneke does not see the closed maintenance notice, and the users the seed created log in with the run password
- @e2e exclude {needs OpenRegister's example-set runner and cron; covered by DemoSeedHookTest and OpenRegister's ExampleSetSeedHookTest}

#### Scenario: a changed demo password reaches the seed's existing users

- **GIVEN** the set was installed with password A, so hanneke, communicatie, beheer and nieuw (made by the seed) log in with A
- **WHEN** the set runs again with password B and LaunchPad's fragment sets `followPassword`
- **THEN** they log in with B; users the seed does not name keep their password
- @e2e exclude {needs OpenRegister's example-set runner and cron; covered by DemoSeedPasswordsTest; proven on a fresh Nextcloud 35.0.4 on 23 Dec 2026}

#### Scenario: removing the set removes the boards it created

- **GIVEN** the set was installed and created board `u-1`
- **WHEN** the set is removed
- **THEN** board `u-1` and its placements are deleted, and boards the seed only updated stay
- @e2e exclude {covered by DemoSeedHookTest}
